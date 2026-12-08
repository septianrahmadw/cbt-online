<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\ExamSession;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminResultResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_reset_participant_exam_attempt(): void
    {
        $admin = User::factory()->create();
        $exam = $this->createExam('Ujian Reset');
        $participant = Participant::create([
            'exam_number' => 'RS-001',
            'full_name' => 'Peserta Reset',
            'is_active' => true,
        ]);

        $session = ExamSession::create([
            'exam_id' => $exam->id,
            'participant_id' => $participant->id,
            'start_time' => now(),
            'remaining_seconds' => 3600,
            'is_completed' => true,
            'violations_count' => 0,
            'status' => 'submitted',
        ]);

        ExamResult::create([
            'exam_id' => $exam->id,
            'participant_id' => $participant->id,
            'session_id' => $session->id,
            'total_correct' => 5,
            'total_wrong' => 1,
            'total_empty' => 0,
            'final_score' => 80,
            'passing_status' => 'lulus',
            'completed_at' => now(),
        ]);

        $this->actingAs($admin)
            ->post('/admin/reset', [
                'exam_id' => $exam->id,
                'participant_id' => $participant->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('exam_sessions', ['id' => $session->id]);
        $this->assertDatabaseMissing('exam_results', ['session_id' => $session->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'exam.reset',
            'target_type' => 'participant',
            'target_id' => $participant->id,
        ]);
    }

    public function test_non_admin_cannot_reset_participant_exam_attempt(): void
    {
        foreach ([User::factory()->dosen()->create(), User::factory()->pengawas()->create()] as $user) {
            $exam = $this->createExam('Ujian Reset '.$user->id);
            $participant = Participant::create([
                'exam_number' => 'RS-'.$user->id,
                'full_name' => 'Peserta Reset '.$user->id,
                'is_active' => true,
            ]);

            $this->actingAs($user)
                ->post('/admin/reset', [
                    'exam_id' => $exam->id,
                    'participant_id' => $participant->id,
                ])
                ->assertForbidden();
        }
    }

    private function createExam(string $title): Exam
    {
        return Exam::create([
            'title' => $title,
            'subject_name' => 'Matematika',
            'duration_minutes' => 60,
            'exam_date' => now()->subHour(),
            'exam_end_date' => now()->addDay(),
            'is_active' => true,
            'randomize_questions' => false,
            'passing_grade' => 70,
        ]);
    }
}
