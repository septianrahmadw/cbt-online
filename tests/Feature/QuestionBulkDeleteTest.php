<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\Module;
use App\Models\Question;
use App\Models\User;
use App\QuestionReviewStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuestionBulkDeleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_delete_selected_questions(): void
    {
        $admin = User::factory()->create();
        $exam = $this->createExam();
        $first = $this->createQuestion($exam, 1);
        $second = $this->createQuestion($exam, 2);
        $third = $this->createQuestion($exam, 3);
        $exam->update(['total_questions' => 3]);

        $this->actingAs($admin)
            ->delete('/admin/questions/bulk', [
                'exam_id' => $exam->id,
                'mode' => 'selected',
                'ids' => [$first->id, $second->id],
            ])
            ->assertRedirect();

        $this->assertDatabaseMissing('questions', ['id' => $first->id]);
        $this->assertDatabaseMissing('questions', ['id' => $second->id]);
        $this->assertDatabaseHas('questions', ['id' => $third->id]);
        $this->assertSame(1, $exam->fresh()->total_questions);
    }

    public function test_admin_can_delete_all_questions_in_exam(): void
    {
        $admin = User::factory()->create();
        $exam = $this->createExam();
        $this->createQuestion($exam, 1);
        $this->createQuestion($exam, 2);
        $exam->update(['total_questions' => 2]);

        $this->actingAs($admin)
            ->delete('/admin/questions/bulk', [
                'exam_id' => $exam->id,
                'mode' => 'all',
                'module_id' => '',
            ])
            ->assertRedirect();

        $this->assertSame(0, Question::where('exam_id', $exam->id)->count());
        $this->assertSame(0, $exam->fresh()->total_questions);
    }

    public function test_delete_all_respects_module_filter(): void
    {
        $admin = User::factory()->create();
        $exam = $this->createExam();
        $module = Module::create([
            'name' => 'Modul Hitung',
            'code' => 'modul-hitung',
            'color' => 'blue',
            'is_active' => true,
        ]);

        $inModule = $this->createQuestion($exam, 1, ['module_id' => $module->id]);
        $withoutModule = $this->createQuestion($exam, 2);

        $this->actingAs($admin)
            ->delete('/admin/questions/bulk', [
                'exam_id' => $exam->id,
                'mode' => 'all',
                'module_id' => (string) $module->id,
            ])
            ->assertRedirect();

        $this->assertDatabaseMissing('questions', ['id' => $inModule->id]);
        $this->assertDatabaseHas('questions', ['id' => $withoutModule->id]);
    }

    public function test_dosen_can_only_delete_own_editable_questions(): void
    {
        $admin = User::factory()->create();
        $dosen = User::factory()->dosen()->create();
        $exam = $this->createExam();
        $exam->assignedUsers()->attach($dosen->id, ['assigned_by' => $admin->id]);

        $draftOwned = $this->createQuestion($exam, 1, [
            'created_by' => $dosen->id,
            'review_status' => QuestionReviewStatus::Draft,
        ]);
        $approvedOwned = $this->createQuestion($exam, 2, [
            'created_by' => $dosen->id,
            'review_status' => QuestionReviewStatus::Approved,
        ]);
        $draftOther = $this->createQuestion($exam, 3, [
            'created_by' => $admin->id,
            'review_status' => QuestionReviewStatus::Draft,
        ]);

        $this->actingAs($dosen)
            ->delete('/admin/questions/bulk', [
                'exam_id' => $exam->id,
                'mode' => 'all',
                'module_id' => '',
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Berhasil menghapus 1 soal. 2 soal dilewati karena tidak diizinkan.');

        $this->assertDatabaseMissing('questions', ['id' => $draftOwned->id]);
        $this->assertDatabaseHas('questions', ['id' => $approvedOwned->id]);
        $this->assertDatabaseHas('questions', ['id' => $draftOther->id]);
    }

    public function test_dosen_cannot_bulk_delete_questions_from_unassigned_exam(): void
    {
        $dosen = User::factory()->dosen()->create();
        $exam = $this->createExam();
        $question = $this->createQuestion($exam, 1, ['created_by' => $dosen->id]);

        $this->actingAs($dosen)
            ->delete('/admin/questions/bulk', [
                'exam_id' => $exam->id,
                'mode' => 'all',
                'module_id' => '',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('questions', ['id' => $question->id]);
    }

    public function test_bulk_delete_requires_valid_selection(): void
    {
        $admin = User::factory()->create();
        $exam = $this->createExam();

        $this->actingAs($admin)
            ->delete('/admin/questions/bulk', [
                'exam_id' => $exam->id,
                'mode' => 'selected',
                'ids' => [],
            ])
            ->assertSessionHasErrors('ids');
    }

    private function createExam(): Exam
    {
        return Exam::create([
            'title' => 'Ujian Bulk Delete',
            'subject_name' => 'Matematika',
            'duration_minutes' => 60,
            'exam_date' => now()->subHour(),
            'exam_end_date' => now()->addDay(),
            'is_active' => true,
            'randomize_questions' => false,
            'passing_grade' => 70,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createQuestion(Exam $exam, int $number, array $attributes = []): Question
    {
        return Question::create([
            'exam_id' => $exam->id,
            'question_number' => $number,
            'question_text' => "Soal nomor {$number}",
            'score_weight' => 1,
            'is_active' => true,
            'review_status' => QuestionReviewStatus::Approved,
            ...$attributes,
        ]);
    }
}
