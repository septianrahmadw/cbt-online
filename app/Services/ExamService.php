<?php

namespace App\Services;

use App\Events\ExamSessionStarted;
use App\Events\ExamSessionSubmitted;
use App\Events\ExamSessionViolation;
use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\ExamSession;
use App\Models\ExamSessionQuestion;
use App\Models\Participant;
use App\Models\Question;
use App\Models\User;
use App\Models\ViolationLog;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use RuntimeException;

class ExamService
{
    public function __construct(
        protected NotificationService $notificationService
    ) {}

    public function start(Exam $exam, Participant $participant, Request $request): ExamSession
    {
        $windowState = $exam->windowState();

        if ($windowState === 'unscheduled') {
            throw new RuntimeException('Ujian belum dijadwalkan. Hubungi admin.');
        }

        if ($windowState === 'not_open') {
            throw new RuntimeException('Ujian belum dibuka. Ujian mulai pada '.$exam->exam_date?->translatedFormat('d M Y H:i').' WIB.');
        }

        if ($windowState === 'closed') {
            throw new RuntimeException('Ujian sudah ditutup sejak '.$exam->exam_end_date?->translatedFormat('d M Y H:i').' WIB.');
        }

        if (ExamResult::where('exam_id', $exam->id)->where('participant_id', $participant->id)->exists()) {
            throw new RuntimeException('Anda sudah mengikuti ujian ini. Hubungi admin untuk mengulang.');
        }

        $session = DB::transaction(function () use ($exam, $participant, $request) {
            $existing = ExamSession::where('exam_id', $exam->id)
                ->where('participant_id', $participant->id)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing;
            }

            $questions = $this->pickQuestionsForSession($exam);

            $session = ExamSession::create([
                'exam_id' => $exam->id,
                'participant_id' => $participant->id,
                'start_time' => now(),
                'remaining_seconds' => $exam->duration_minutes * 60,
                'is_completed' => false,
                'violations_count' => 0,
                'status' => 'active',
                'ip_address' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            ]);

            $ordered = $exam->randomize_questions ? $questions->shuffle() : $questions->values();

            foreach ($ordered->values() as $index => $question) {
                ExamSessionQuestion::create([
                    'session_id' => $session->id,
                    'question_id' => $question->id,
                    'display_order' => $index + 1,
                ]);
            }

            AuditLog::record('exam.start', 'participant', $participant->id, 'exam_session', $session->id, [
                'exam_id' => $exam->id,
            ]);

            return $session;
        });

        $session = $session->load(['exam', 'participant', 'sessionQuestions.question.options', 'answers']);

        // Broadcast event untuk real-time monitoring
        Event::dispatch(new ExamSessionStarted($session));

        return $session;
    }

    public function submit(ExamSession $session, bool $forced = false): ExamResult
    {
        return DB::transaction(function () use ($session, $forced) {
            $session = ExamSession::whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($session->is_completed) {
                return $session->result()->firstOrFail();
            }

            $session->load(['exam', 'sessionQuestions.question.options', 'answers']);
            $answers = $session->answers->keyBy('question_id');

            $totalWeight = 0.0;
            $correctWeight = 0.0;
            $correct = 0;
            $wrong = 0;
            $empty = 0;

            foreach ($session->sessionQuestions as $sessionQuestion) {
                $question = $sessionQuestion->question;

                if (! $question) {
                    continue;
                }

                $totalWeight += (float) $question->score_weight;
                $answer = $answers->get($question->id);
                $correctOptionId = $question->options->firstWhere('is_correct', true)?->id;

                if (! $answer || ! $answer->selected_option_id) {
                    $empty++;

                    continue;
                }

                if ((int) $answer->selected_option_id === (int) $correctOptionId) {
                    $correct++;
                    $correctWeight += (float) $question->score_weight;
                } else {
                    $wrong++;
                }
            }

            $score = $totalWeight > 0 ? round(($correctWeight / $totalWeight) * 100, 2) : 0.0;
            $passingStatus = $score >= $session->exam->passing_grade ? 'lulus' : 'belum_lulus';

            $session->update([
                'status' => $forced ? 'forced_submit' : 'submitted',
                'is_completed' => true,
                'end_time' => now(),
                'remaining_seconds' => 0,
            ]);

            $result = ExamResult::updateOrCreate(
                ['session_id' => $session->id],
                [
                    'exam_id' => $session->exam_id,
                    'participant_id' => $session->participant_id,
                    'total_correct' => $correct,
                    'total_wrong' => $wrong,
                    'total_empty' => $empty,
                    'final_score' => $score,
                    'passing_status' => $passingStatus,
                    'completed_at' => now(),
                ]
            );

            AuditLog::record(
                $forced ? 'exam.forced_submit' : 'exam.submit',
                'participant',
                $session->participant_id,
                'exam_session',
                $session->id,
                ['score' => $score, 'status' => $passingStatus]
            );

            // Kirim notifikasi hasil ujian ke peserta hanya jika hasil sudah diumumkan
            $session->loadMissing('participant');

            if ($session->exam->results_visible) {
                $this->notificationService->notifyExamResultPublished($result, $session->exam, $session->participant);
            }

            // Broadcast event untuk real-time monitoring
            Event::dispatch(new ExamSessionSubmitted($session, $result, $forced));

            return $result;
        });
    }

    /**
     * @return array{violations: int, forced: bool}
     */
    public function recordViolation(ExamSession $session, string $type, int $durationSeconds = 0, array $metadata = []): array
    {
        $allowed = ['blur', 'fullscreen_exit', 'tab_switch', 'shortcut'];

        if (! in_array($type, $allowed, true)) {
            $type = 'blur';
        }

        return DB::transaction(function () use ($session, $type, $durationSeconds, $metadata) {
            $session = ExamSession::whereKey($session->id)->lockForUpdate()->first();

            if (! $session || ! $session->isActive()) {
                return ['violations' => $session?->violations_count ?? 0, 'forced' => false];
            }

            $session->loadMissing('exam');
            $violationSettings = $session->exam->effectiveViolationSettings();

            $violation = ViolationLog::create([
                'session_id' => $session->id,
                'type' => $type,
                'duration_seconds' => max(0, $durationSeconds),
                'metadata' => $metadata,
                'occurred_at' => now(),
            ]);

            $session->increment('violations_count');
            $session->refresh();

            // Broadcast event untuk real-time monitoring (pelanggaran)
            Event::dispatch(new ExamSessionViolation($session, $violation, false));

            $forced = false;

            if ($violationSettings['enabled'] && $session->violations_count >= $violationSettings['limit']) {
                $result = $this->submit($session, true);
                $forced = true;

                // Kirim notifikasi ujian dihentikan paksa karena pelanggaran
                $session->loadMissing(['participant', 'exam']);
                $this->notificationService->notifyExamSessionStopped(
                    $session,
                    $session->exam,
                    $session->participant,
                    User::find(1) ?? User::first(), // System user fallback
                    true
                );

                // Broadcast event forced submit karena pelanggaran
                Event::dispatch(new ExamSessionViolation($session, $violation, true));
            }

            return ['violations' => $session->violations_count, 'forced' => $forced];
        });
    }

    /**
     * Pick questions for a session based on exam topic selections.
     *
     * @return Collection<int, Question>
     */
    private function pickQuestionsForSession(Exam $exam)
    {
        $exam->loadMissing('topicSelections.topic');

        if ($exam->topicSelections->isEmpty()) {
            // Backward compatibility for legacy exams that still own questions directly.
            $questions = $exam->questions()->approved()->get();

            if ($questions->isEmpty()) {
                throw new RuntimeException('Soal untuk ujian ini belum tersedia.');
            }

            return $questions;
        }

        $selected = collect();

        foreach ($exam->topicSelections as $selection) {
            $topic = $selection->topic;
            $topicLabel = $topic?->name ?? 'Topik';

            $approved = Question::query()
                ->approved()
                ->where('module_topic_id', $selection->module_topic_id)
                ->get();

            $picks = collect();
            $hasDifficultyQuota = ($selection->easy_count + $selection->medium_count + $selection->hard_count) > 0;

            if ($hasDifficultyQuota) {
                foreach (['mudah' => $selection->easy_count, 'sedang' => $selection->medium_count, 'sulit' => $selection->hard_count] as $difficulty => $needed) {
                    if ($needed <= 0) {
                        continue;
                    }

                    $pool = $approved->where('difficulty', $difficulty)->shuffle()->values();
                    if ($pool->count() < $needed) {
                        throw new RuntimeException("Stok soal {$difficulty} untuk topik {$topicLabel} kurang ({$pool->count()}/{$needed}).");
                    }

                    $picks = $picks->merge($pool->take($needed));
                }

                $remaining = max(0, $selection->question_count - $picks->count());
                if ($remaining > 0) {
                    $rest = $approved->whereNotIn('id', $picks->pluck('id'))->shuffle()->take($remaining);
                    if ($rest->count() < $remaining) {
                        throw new RuntimeException("Stok soal untuk topik {$topicLabel} kurang.");
                    }
                    $picks = $picks->merge($rest);
                }
            } else {
                $pool = $approved->shuffle()->values();
                if ($pool->count() < $selection->question_count) {
                    throw new RuntimeException("Stok soal approved untuk topik {$topicLabel} kurang ({$pool->count()}/{$selection->question_count}).");
                }
                $picks = $pool->take($selection->question_count);
            }

            $selected = $selected->merge($picks);
        }

        $selected = $selected->unique('id')->values();

        if ($selected->isEmpty()) {
            throw new RuntimeException('Komposisi soal ujian belum menghasilkan soal. Periksa topik dan stok soal.');
        }

        return $selected;
    }
}
