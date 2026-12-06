<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\Participant;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\User;
use App\Notifications\ExamResultPublished;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExamResultVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private Exam $exam;

    private Participant $participant;

    private Question $question;

    private QuestionOption $correctOption;

    protected function setUp(): void
    {
        parent::setUp();

        $this->exam = Exam::create([
            'title' => 'Ujian Matematika',
            'subject_name' => 'Matematika',
            'duration_minutes' => 60,
            'exam_date' => now()->subHour(),
            'exam_end_date' => now()->addHours(2),
            'is_active' => true,
            'randomize_questions' => false,
            'passing_grade' => 70,
        ]);

        $this->participant = Participant::create([
            'exam_number' => '2026001',
            'full_name' => 'Budi Santoso',
            'class_name' => 'XII IPA 1',
            'is_active' => true,
        ]);

        $this->question = Question::create([
            'exam_id' => $this->exam->id,
            'question_number' => 1,
            'question_text' => 'Berapakah 1 + 1?',
            'score_weight' => 1,
        ]);

        $this->correctOption = QuestionOption::create([
            'question_id' => $this->question->id,
            'label' => 'A',
            'option_text' => '2',
            'is_correct' => true,
        ]);

        QuestionOption::create([
            'question_id' => $this->question->id,
            'label' => 'B',
            'option_text' => '3',
            'is_correct' => false,
        ]);
    }

    public function test_result_page_shows_score_and_passing_grade_when_visible(): void
    {
        $this->completeExam();

        $this->get('/exam/result')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Exam/Result')
                ->where('visible', true)
                ->where('result.final_score', 100)
                ->where('result.passing_status', 'lulus')
                ->where('exam.passing_grade', 70)
            );
    }

    public function test_result_page_hides_score_and_passing_grade_when_not_visible(): void
    {
        $this->exam->update(['results_visible' => false]);

        $this->completeExam();

        $this->get('/exam/result')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Exam/Result')
                ->where('visible', false)
                ->where('result', null)
                ->missing('exam.passing_grade')
            );
    }

    public function test_result_notification_is_sent_when_visible(): void
    {
        Notification::fake();

        $this->completeExam();

        Notification::assertSentTo($this->participant, ExamResultPublished::class);
    }

    public function test_result_notification_is_not_sent_when_hidden(): void
    {
        Notification::fake();

        $this->exam->update(['results_visible' => false]);

        $this->completeExam();

        Notification::assertNothingSent();
    }

    public function test_admin_can_toggle_results_visibility(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->post('/admin/results/visibility', [
                'exam_id' => $this->exam->id,
                'results_visible' => false,
            ])
            ->assertRedirect();

        $this->assertFalse($this->exam->fresh()->results_visible);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'exam.results_visibility',
            'target_type' => 'exam',
            'target_id' => $this->exam->id,
        ]);
    }

    public function test_non_admin_cannot_toggle_results_visibility(): void
    {
        foreach ([User::factory()->dosen()->create(), User::factory()->pengawas()->create()] as $user) {
            $this->actingAs($user)
                ->post('/admin/results/visibility', [
                    'exam_id' => $this->exam->id,
                    'results_visible' => false,
                ])
                ->assertForbidden();
        }

        $this->assertTrue($this->exam->fresh()->results_visible);
    }

    private function completeExam(): void
    {
        $this->post('/exam/login', [
            'exam_number' => $this->participant->exam_number,
            'full_name' => $this->participant->full_name,
        ])->assertRedirect('/exam/confirm');

        $this->post('/exam/start', ['exam_id' => $this->exam->id])
            ->assertRedirect('/exam/workspace');

        $this->postJson('/exam/answer', [
            'question_id' => $this->question->id,
            'selected_option_id' => $this->correctOption->id,
            'is_doubtful' => false,
        ])->assertOk()->assertJson(['saved' => true]);

        $this->postJson('/exam/submit')
            ->assertOk()
            ->assertJson(['submitted' => true]);
    }
}
