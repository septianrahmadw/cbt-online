<?php

namespace App\Http\Controllers\Exam;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\ExamSession;
use App\Models\Participant;
use App\Notifications\ExamResultPublished;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ResultController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $sessionId = $request->session()->get('exam_session_id');

        if (! $sessionId) {
            return redirect()->route('exam.login');
        }

        $result = ExamResult::with(['exam', 'participant'])
            ->where('session_id', $sessionId)
            ->first();

        if (! $result) {
            return redirect()->route('exam.workspace');
        }

        return $this->renderResult($result, ExamSession::whereKey($sessionId)->value('status'));
    }

    public function showForParticipant(Request $request, Exam $exam): Response|RedirectResponse
    {
        $participantId = $request->session()->get('exam_lookup_participant_id');
        $participant = $participantId
            ? Participant::query()->where('is_active', true)->find($participantId)
            : null;

        if (! $participant) {
            return redirect()->route('exam.login');
        }

        $result = ExamResult::query()
            ->with(['exam', 'participant'])
            ->where('exam_id', $exam->id)
            ->where('participant_id', $participant->id)
            ->firstOrFail();

        if ($result->exam->results_visible) {
            $participant->unreadNotifications()
                ->where('type', ExamResultPublished::class)
                ->where('data->result_id', $result->id)
                ->update(['read_at' => now()]);
        }

        return $this->renderResult($result, $result->session()->value('status'));
    }

    private function renderResult(ExamResult $result, ?string $sessionStatus): Response
    {
        $result->loadMissing(['exam', 'participant']);
        $visible = (bool) $result->exam->results_visible;

        return Inertia::render('Exam/Result', [
            'visible' => $visible,
            'result' => $visible ? [
                'final_score' => (float) $result->final_score,
                'passing_status' => $result->passing_status,
                'total_correct' => $result->total_correct,
                'total_wrong' => $result->total_wrong,
                'total_empty' => $result->total_empty,
                'completed_at' => $result->completed_at?->toIso8601String(),
            ] : null,
            'exam' => $visible
                ? $result->exam->only(['id', 'title', 'subject_name', 'passing_grade'])
                : $result->exam->only(['id', 'title', 'subject_name']),
            'participant' => $result->participant->only(['id', 'exam_number', 'full_name', 'class_name']),
            'sessionStatus' => $sessionStatus,
        ]);
    }
}
