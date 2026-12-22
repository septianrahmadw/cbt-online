<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\Module;
use App\Models\ModuleTopic;
use App\Models\Question;
use App\Models\QuestionOption;
use App\QuestionReviewStatus;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use ZipArchive;

class QuestionImportService
{
    /**
     * @return array{imported: int, failed: int, errors: array<string>}
     */
    public function import(
        UploadedFile $file,
        ?int $examId = null,
        ?int $defaultModuleId = null,
        ?int $defaultTopicId = null,
        ?int $createdBy = null,
        QuestionReviewStatus $reviewStatus = QuestionReviewStatus::Approved,
    ): array {
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, ['csv', 'xlsx', 'xlsm'], true)) {
            return [
                'imported' => 0,
                'failed' => 0,
                'errors' => ["Format file .{$extension} belum didukung. Gunakan .csv, .xlsx, atau .xlsm."],
            ];
        }

        $exam = $examId ? Exam::find($examId) : null;
        $rows = $this->parseFile($file);

        if (empty($rows)) {
            return [
                'imported' => 0,
                'failed' => 0,
                'errors' => ['File tidak memiliki baris data yang valid atau kosong.'],
            ];
        }

        $modulesByCode = [];
        $moduleIds = [];
        foreach (Module::query()->get(['id', 'code']) as $module) {
            $modulesByCode[mb_strtolower(trim($module->code))] = $module->id;
            $moduleIds[$module->id] = true;
        }

        $topicsByModuleAndCode = [];
        $topicModuleIds = [];
        foreach (ModuleTopic::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'module_id', 'code']) as $topic) {
            $topicsByModuleAndCode[$topic->module_id][mb_strtolower(trim($topic->code))] = $topic->id;
            $topicModuleIds[$topic->id] = $topic->module_id;
        }

        $imported = 0;
        $failed = 0;
        $errors = [];
        $recordFailure = static function (string $message) use (&$failed, &$errors): void {
            $failed++;
            if (count($errors) < 20) {
                $errors[] = $message;
            }
        };

        DB::transaction(function () use (
            $rows,
            $exam,
            $defaultModuleId,
            $defaultTopicId,
            $modulesByCode,
            $moduleIds,
            $topicsByModuleAndCode,
            $topicModuleIds,
            $createdBy,
            $reviewStatus,
            &$imported,
            $recordFailure,
        ) {
            $nextNumberByTopic = [];
            $nextLegacyNumber = $exam
                ? ((int) Question::where('exam_id', $exam->id)->max('question_number') + 1)
                : ((int) Question::max('question_number') + 1);

            foreach ($rows as $index => $row) {
                $rowNumber = $index + 2; // header is row 1
                $questionText = trim((string) ($row['question_text'] ?? $row['soal'] ?? $row['pertanyaan'] ?? ''));

                if ($questionText === '') {
                    $recordFailure("Baris {$rowNumber}: Teks soal kosong.");

                    continue;
                }

                $passage = trim((string) ($row['passage'] ?? $row['bacaan'] ?? $row['lembar_bacaan'] ?? ''));
                $explanation = trim((string) ($row['explanation'] ?? $row['pembahasan'] ?? ''));
                $imageUrl = trim((string) ($row['image'] ?? $row['gambar'] ?? ''));
                $rawType = strtolower(trim((string) ($row['type'] ?? $row['jenis'] ?? $row['tipe'] ?? 'single')));
                $rawDifficulty = strtolower(trim((string) ($row['difficulty'] ?? $row['kesukaran'] ?? $row['tingkat_kesukaran'] ?? '')));
                $rawModule = trim((string) ($row['module_code'] ?? $row['module'] ?? $row['modul'] ?? ''));
                $rawTopic = trim((string) ($row['topic_code'] ?? $row['topic'] ?? $row['topik'] ?? ''));
                $rawScore = trim((string) ($row['score_weight'] ?? $row['bobot'] ?? '1'));
                $rawCorrect = strtoupper(trim((string) ($row['correct'] ?? $row['kunci'] ?? $row['jawaban'] ?? '')));

                $moduleId = $defaultModuleId;
                if ($rawModule !== '') {
                    $moduleCode = mb_strtolower($rawModule);
                    if (isset($modulesByCode[$moduleCode])) {
                        $moduleId = $modulesByCode[$moduleCode];
                    } elseif (ctype_digit($rawModule) && isset($moduleIds[(int) $rawModule])) {
                        $moduleId = (int) $rawModule;
                    } else {
                        $recordFailure("Baris {$rowNumber}: Kode modul '{$rawModule}' tidak ditemukan.");

                        continue;
                    }
                }

                $topicId = null;
                if ($rawTopic !== '') {
                    if (! $moduleId) {
                        $recordFailure("Baris {$rowNumber}: Modul harus ditentukan untuk kode topik '{$rawTopic}'.");

                        continue;
                    }

                    $topicId = $topicsByModuleAndCode[$moduleId][mb_strtolower($rawTopic)] ?? null;
                    if (! $topicId) {
                        $recordFailure("Baris {$rowNumber}: Kode topik '{$rawTopic}' tidak ditemukan pada modul yang dipilih.");

                        continue;
                    }
                } elseif ($defaultTopicId && isset($topicModuleIds[$defaultTopicId]) && (! $moduleId || $topicModuleIds[$defaultTopicId] === $moduleId)) {
                    $topicId = $defaultTopicId;
                    $moduleId ??= $topicModuleIds[$defaultTopicId];
                } elseif ($moduleId) {
                    $moduleTopics = array_values($topicsByModuleAndCode[$moduleId] ?? []);
                    if (count($moduleTopics) === 1) {
                        $topicId = $moduleTopics[0];
                    } else {
                        $recordFailure(count($moduleTopics) === 0
                            ? "Baris {$rowNumber}: Modul belum memiliki topik. Buat topik terlebih dahulu atau pilih modul dan topik default."
                            : "Baris {$rowNumber}: Topik belum ditentukan. Isi kolom topic_code atau pilih topik default.");

                        continue;
                    }
                }

                $correctLabels = array_values(array_unique(array_filter(
                    array_map('trim', preg_split('/[,;\s]+/', $rawCorrect) ?: []),
                    fn (string $label): bool => $label !== '',
                )));
                $options = [];
                foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $label) {
                    $lower = strtolower($label);
                    $optText = trim((string) (
                        $row["option_{$lower}"]
                        ?? $row["opsi_{$lower}"]
                        ?? $row["pilihan_{$lower}"]
                        ?? $row[$lower]
                        ?? ''
                    ));
                    $optImage = trim((string) (
                        $row["option_{$lower}_image"]
                        ?? $row["opsi_{$lower}_image"]
                        ?? $row["gambar_{$lower}"]
                        ?? ''
                    ));

                    if ($optText !== '' || $optImage !== '') {
                        $options[$label] = [
                            'option_text' => $optText !== '' ? $optText : null,
                            'image_url' => $optImage !== '' ? $optImage : null,
                        ];
                    }
                }

                if (count($options) < 2) {
                    $recordFailure("Baris {$rowNumber}: Soal '{$questionText}' harus memiliki minimal dua pilihan jawaban.");

                    continue;
                }

                if ($correctLabels === [] || array_diff($correctLabels, array_keys($options)) !== []) {
                    $recordFailure("Baris {$rowNumber}: Kunci jawaban '{$rawCorrect}' kosong atau tidak sesuai dengan pilihan jawaban.");

                    continue;
                }

                $type = ($rawType === 'multiple' || count($correctLabels) > 1) ? 'multiple' : 'single';
                $difficulty = match ($rawDifficulty) {
                    'mudah', 'easy' => 'mudah',
                    'sedang', 'medium' => 'sedang',
                    'sulit', 'hard' => 'sulit',
                    default => null,
                };

                $scoreWeight = is_numeric($rawScore) && (float) $rawScore > 0 ? (float) $rawScore : 1.0;
                if ($topicId) {
                    $nextNumberByTopic[$topicId] = ($nextNumberByTopic[$topicId] ?? ((int) Question::where('module_topic_id', $topicId)->max('question_number') + 1));
                    $questionNumber = $nextNumberByTopic[$topicId]++;
                } else {
                    $questionNumber = $nextLegacyNumber++;
                }

                $question = Question::create([
                    'exam_id' => $exam?->id,
                    'module_id' => $moduleId,
                    'module_topic_id' => $topicId,
                    'question_number' => $questionNumber,
                    'passage' => $passage !== '' ? $passage : null,
                    'type' => $type,
                    'difficulty' => $difficulty,
                    'question_text' => $questionText,
                    'image_url' => $imageUrl !== '' ? $imageUrl : null,
                    'explanation' => $explanation !== '' ? $explanation : null,
                    'score_weight' => $scoreWeight,
                    'is_active' => true,
                    'review_status' => $reviewStatus,
                    'reviewed_by' => $reviewStatus === QuestionReviewStatus::Approved ? $createdBy : null,
                    'reviewed_at' => $reviewStatus === QuestionReviewStatus::Approved ? now() : null,
                    'created_by' => $createdBy,
                ]);

                foreach ($options as $label => $option) {
                    QuestionOption::create([
                        'question_id' => $question->id,
                        'label' => $label,
                        'option_text' => $option['option_text'],
                        'image_url' => $option['image_url'],
                        'is_correct' => in_array($label, $correctLabels, true),
                    ]);
                }

                $imported++;
            }

            if ($exam) {
                $exam->update([
                    'total_questions' => Question::where('exam_id', $exam->id)->count(),
                ]);
            }
        });

        if ($failed > count($errors)) {
            $errors[] = 'Dan '.($failed - count($errors)).' baris gagal lainnya.';
        }

        return [
            'imported' => $imported,
            'failed' => $failed,
            'errors' => $errors,
        ];
    }

    /**
     * @return array<int, array<string, string>>
     */
    public function parseFile(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        $extension = strtolower($file->getClientOriginalExtension());

        if (in_array($extension, ['xlsx', 'xlsm'], true) || $this->isZip($path)) {
            return $this->parseXlsx($path);
        }

        return $this->parseCsv($path);
    }

    private function isZip(string $path): bool
    {
        $handle = @fopen($path, 'r');
        if (! $handle) {
            return false;
        }
        $header = fread($handle, 4);
        fclose($handle);

        return $header === "PK\x03\x04";
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function parseCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        if (! $handle) {
            return [];
        }

        // Detect delimiter
        $firstLine = fgets($handle);
        if ($firstLine === false) {
            fclose($handle);

            return [];
        }

        $delimiter = strpos($firstLine, ';') !== false && substr_count($firstLine, ';') > substr_count($firstLine, ',')
            ? ';'
            : ',';

        rewind($handle);

        // Strip UTF-8 BOM if present
        $bom = fread($handle, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        $header = fgetcsv($handle, 0, $delimiter);
        if (! $header) {
            fclose($handle);

            return [];
        }

        $header = array_map(fn ($col) => strtolower(trim((string) $col)), $header);
        $rows = [];

        while (($data = fgetcsv($handle, 0, $delimiter)) !== false) {
            if (empty(array_filter($data, fn ($v) => trim((string) $v) !== ''))) {
                continue;
            }

            $row = [];
            foreach ($header as $idx => $key) {
                if ($key !== '') {
                    $row[$key] = isset($data[$idx]) ? trim((string) $data[$idx]) : '';
                }
            }
            $rows[] = $row;
        }

        fclose($handle);

        return $rows;
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function parseXlsx(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return [];
        }

        $sharedStrings = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXml !== false) {
            $xml = @simplexml_load_string($sharedXml);
            if ($xml && isset($xml->si)) {
                foreach ($xml->si as $si) {
                    if (isset($si->t)) {
                        $sharedStrings[] = (string) $si->t;
                    } elseif (isset($si->r)) {
                        $text = '';
                        foreach ($si->r as $r) {
                            $text .= (string) $r->t;
                        }
                        $sharedStrings[] = $text;
                    } else {
                        $sharedStrings[] = '';
                    }
                }
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        if ($sheetXml === false) {
            $zip->close();

            return [];
        }

        $xml = @simplexml_load_string($sheetXml);
        $zip->close();

        if (! $xml || ! isset($xml->sheetData->row)) {
            return [];
        }

        $rawRows = [];
        foreach ($xml->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $c) {
                $ref = (string) ($c['r'] ?? $c['ref'] ?? '');
                $colIndex = $this->columnRefToIndex($ref);
                $type = (string) ($c['t'] ?? '');
                $val = (string) $c->v;

                if ($type === 's') {
                    $val = $sharedStrings[(int) $val] ?? '';
                } elseif ($type === 'inlineStr' && isset($c->is->t)) {
                    $val = (string) $c->is->t;
                }

                $cells[$colIndex] = trim($val);
            }
            $rawRows[] = $cells;
        }

        if (empty($rawRows)) {
            return [];
        }

        $headerRow = array_shift($rawRows);
        $headerMap = [];
        foreach ($headerRow as $colIdx => $colName) {
            $key = strtolower(trim((string) $colName));
            if ($key !== '') {
                $headerMap[$colIdx] = $key;
            }
        }

        $rows = [];
        foreach ($rawRows as $cells) {
            if (empty(array_filter($cells, fn ($v) => $v !== ''))) {
                continue;
            }

            $row = [];
            foreach ($headerMap as $colIdx => $key) {
                $row[$key] = $cells[$colIdx] ?? '';
            }
            $rows[] = $row;
        }

        return $rows;
    }

    private function columnRefToIndex(string $ref): int
    {
        $letters = preg_replace('/[^A-Z]/', '', strtoupper($ref)) ?: 'A';
        $index = 0;
        for ($i = 0; $i < strlen($letters); $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return $index - 1;
    }
}
