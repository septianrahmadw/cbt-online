<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\Module;
use App\Models\ModuleTopic;
use App\Models\Question;
use App\Services\QuestionImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class QuestionImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_import_questions_from_csv(): void
    {
        $exam = Exam::create([
            'title' => 'Ujian Tryout',
            'subject_name' => 'Matematika',
            'duration_minutes' => 60,
            'exam_date' => now()->subHour(),
            'exam_end_date' => now()->addDay(),
            'is_active' => true,
            'randomize_questions' => false,
            'passing_grade' => 70,
        ]);

        $module = Module::create([
            'name' => 'Penalaran Matematika',
            'code' => 'penalaran-matematika',
            'color' => 'blue',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $topic = ModuleTopic::create([
            'module_id' => $module->id,
            'name' => 'Aljabar',
            'code' => 'aljabar',
            'is_active' => true,
        ]);

        $csvContent = implode("\n", [
            'question_text,passage,type,image,option_a,option_b,option_c,option_d,option_e,correct,explanation,difficulty,module_code,topic_code',
            '"Berapa 2+3?","(opsional bacaan)","single","","4","5","6","7","8","B","2+3=5","mudah","PENALARAN-MATEMATIKA","ALJABAR"',
            '"Pilih bilangan prima","","multiple","","2","3","4","6","","A,B","2 dan 3 prima","sedang","penalaran-matematika","aljabar"',
        ]);

        $file = UploadedFile::fake()->createWithContent('soal.csv', $csvContent);

        $service = new QuestionImportService;
        $result = $service->import($file, $exam->id);

        $this->assertSame(2, $result['imported']);
        $this->assertSame(0, $result['failed']);
        $this->assertSame([], $result['errors']);

        $this->assertDatabaseHas('questions', [
            'exam_id' => $exam->id,
            'question_text' => 'Berapa 2+3?',
            'type' => 'single',
            'difficulty' => 'mudah',
            'module_id' => $module->id,
            'module_topic_id' => $topic->id,
            'passage' => '(opsional bacaan)',
            'explanation' => '2+3=5',
        ]);

        $this->assertDatabaseHas('questions', [
            'exam_id' => $exam->id,
            'question_text' => 'Pilih bilangan prima',
            'type' => 'multiple',
            'difficulty' => 'sedang',
            'module_topic_id' => $topic->id,
        ]);

        $q1 = Question::where('question_text', 'Berapa 2+3?')->first();
        $this->assertCount(5, $q1->options);
        $this->assertTrue($q1->options->firstWhere('label', 'B')->is_correct);
        $this->assertFalse($q1->options->firstWhere('label', 'A')->is_correct);

        $q2 = Question::where('question_text', 'Pilih bilangan prima')->first();
        $this->assertCount(4, $q2->options);
        $this->assertTrue($q2->options->firstWhere('label', 'A')->is_correct);
        $this->assertTrue($q2->options->firstWhere('label', 'B')->is_correct);
        $this->assertFalse($q2->options->firstWhere('label', 'C')->is_correct);
    }

    public function test_can_import_questions_from_xlsx(): void
    {
        $module = Module::create([
            'name' => 'Bahasa',
            'code' => 'bahasa',
            'color' => 'blue',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $topic = ModuleTopic::create([
            'module_id' => $module->id,
            'name' => 'Tata Bahasa',
            'code' => 'tata-bahasa',
            'is_active' => true,
        ]);

        $path = tempnam(sys_get_temp_dir(), 'question-import-');
        $zip = new \ZipArchive;
        $this->assertSame(true, $zip->open($path, \ZipArchive::OVERWRITE));

        $sharedStrings = [
            'question_text',
            'option_a',
            'option_b',
            'correct',
            'module_code',
            'topic_code',
            'Question dari Excel',
            'Pilihan A',
            'Pilihan B',
            'A',
            'bahasa',
            'tata-bahasa',
        ];
        $sharedXml = '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        foreach ($sharedStrings as $value) {
            $sharedXml .= '<si><t>'.htmlspecialchars($value, ENT_XML1).'</t></si>';
        }
        $sharedXml .= '</sst>';

        $worksheetRows = [
            ['A1' => 0, 'B1' => 1, 'C1' => 2, 'D1' => 3, 'E1' => 4, 'F1' => 5],
            ['A2' => 6, 'B2' => 7, 'C2' => 8, 'D2' => 9, 'E2' => 10, 'F2' => 11],
        ];
        $sheetXml = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        foreach ($worksheetRows as $rowNumber => $cells) {
            $sheetXml .= '<row r="'.($rowNumber + 1).'">';
            foreach ($cells as $reference => $value) {
                $sheetXml .= '<c r="'.$reference.'" t="s"><v>'.$value.'</v></c>';
            }
            $sheetXml .= '</row>';
        }
        $sheetXml .= '</sheetData></worksheet>';

        $zip->addFromString('xl/sharedStrings.xml', $sharedXml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        try {
            $file = new UploadedFile(
                $path,
                'soal.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true,
            );

            $result = (new QuestionImportService)->import($file);

            $this->assertSame(1, $result['imported']);
            $this->assertSame(0, $result['failed']);
            $this->assertDatabaseHas('questions', [
                'question_text' => 'Question dari Excel',
                'module_id' => $module->id,
                'module_topic_id' => $topic->id,
            ]);
        } finally {
            unlink($path);
        }
    }

    public function test_import_skips_unknown_topics_and_invalid_answer_keys(): void
    {
        $module = Module::create([
            'name' => 'Jaringan',
            'code' => 'jaringan',
            'color' => 'blue',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $topic = ModuleTopic::create([
            'module_id' => $module->id,
            'name' => 'Jaringan Dasar',
            'code' => 'jaringan-dasar',
            'is_active' => true,
        ]);

        $csvContent = implode("\n", [
            'question_text,option_a,option_b,correct,module_code,topic_code',
            'Question valid,A,B,A,jaringan,jaringan-dasar',
            'Question topik salah,A,B,A,jaringan,tidak-ada',
            'Question kunci salah,A,B,C,jaringan,jaringan-dasar',
        ]);
        $file = UploadedFile::fake()->createWithContent('soal.csv', $csvContent);

        $result = (new QuestionImportService)->import($file);

        $this->assertSame(1, $result['imported']);
        $this->assertSame(2, $result['failed']);
        $this->assertStringContainsString('Kode topik', implode(' ', $result['errors']));
        $this->assertStringContainsString('Kunci jawaban', implode(' ', $result['errors']));
        $this->assertDatabaseHas('questions', [
            'question_text' => 'Question valid',
            'module_topic_id' => $topic->id,
        ]);
        $this->assertDatabaseMissing('questions', ['question_text' => 'Question topik salah']);
        $this->assertDatabaseMissing('questions', ['question_text' => 'Question kunci salah']);
    }

    public function test_import_reports_unsupported_legacy_xls_files(): void
    {
        $file = UploadedFile::fake()->createWithContent('soal.xls', 'not a supported workbook');

        $result = (new QuestionImportService)->import($file);

        $this->assertSame(0, $result['imported']);
        $this->assertSame(0, $result['failed']);
        $this->assertStringContainsString('.xls belum didukung', $result['errors'][0]);
    }
}
