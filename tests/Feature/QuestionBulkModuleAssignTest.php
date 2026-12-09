<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\Module;
use App\Models\Question;
use App\Models\User;
use App\QuestionReviewStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuestionBulkModuleAssignTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_assign_selected_questions_to_module(): void
    {
        $admin = User::factory()->create();
        $exam = $this->createExam();
        $module = $this->createModule('Modul Hitung', 'modul-hitung');

        $first = $this->createQuestion($exam, 1);
        $second = $this->createQuestion($exam, 2);
        $third = $this->createQuestion($exam, 3);

        $this->actingAs($admin)
            ->patch('/admin/questions/bulk-module', [
                'exam_id' => $exam->id,
                'ids' => [$first->id, $second->id],
                'module_id' => (string) $module->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame($module->id, $first->fresh()->module_id);
        $this->assertSame($module->id, $second->fresh()->module_id);
        $this->assertNull($third->fresh()->module_id);
    }

    public function test_admin_can_move_selected_questions_to_no_module(): void
    {
        $admin = User::factory()->create();
        $exam = $this->createExam();
        $module = $this->createModule('Modul Hitung', 'modul-hitung');

        $question = $this->createQuestion($exam, 1, ['module_id' => $module->id]);

        $this->actingAs($admin)
            ->patch('/admin/questions/bulk-module', [
                'exam_id' => $exam->id,
                'ids' => [$question->id],
                'module_id' => 'none',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNull($question->fresh()->module_id);
    }

    public function test_dosen_can_only_move_own_editable_questions(): void
    {
        $admin = User::factory()->create();
        $dosen = User::factory()->dosen()->create();
        $exam = $this->createExam();
        $exam->assignedUsers()->attach($dosen->id, ['assigned_by' => $admin->id]);
        $module = $this->createModule('Modul Hitung', 'modul-hitung');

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
            ->patch('/admin/questions/bulk-module', [
                'exam_id' => $exam->id,
                'ids' => [$draftOwned->id, $approvedOwned->id, $draftOther->id],
                'module_id' => (string) $module->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Berhasil memindahkan 1 soal ke Modul Hitung. 2 soal dilewati karena tidak diizinkan.');

        $this->assertSame($module->id, $draftOwned->fresh()->module_id);
        $this->assertNull($approvedOwned->fresh()->module_id);
        $this->assertNull($draftOther->fresh()->module_id);
    }

    public function test_dosen_cannot_assign_questions_from_unassigned_exam(): void
    {
        $dosen = User::factory()->dosen()->create();
        $exam = $this->createExam();
        $module = $this->createModule('Modul Hitung', 'modul-hitung');
        $question = $this->createQuestion($exam, 1, ['created_by' => $dosen->id]);

        $this->actingAs($dosen)
            ->patch('/admin/questions/bulk-module', [
                'exam_id' => $exam->id,
                'ids' => [$question->id],
                'module_id' => (string) $module->id,
            ])
            ->assertForbidden();

        $this->assertNull($question->fresh()->module_id);
    }

    public function test_bulk_assign_requires_valid_module_and_selection(): void
    {
        $admin = User::factory()->create();
        $exam = $this->createExam();
        $question = $this->createQuestion($exam, 1);

        $this->actingAs($admin)
            ->patch('/admin/questions/bulk-module', [
                'exam_id' => $exam->id,
                'ids' => [$question->id],
                'module_id' => '999999',
            ])
            ->assertSessionHasErrors('module_id');

        $this->actingAs($admin)
            ->patch('/admin/questions/bulk-module', [
                'exam_id' => $exam->id,
                'ids' => [],
                'module_id' => '',
            ])
            ->assertSessionHasErrors('ids');
    }

    private function createExam(): Exam
    {
        return Exam::create([
            'title' => 'Ujian Bulk Module',
            'subject_name' => 'Matematika',
            'duration_minutes' => 60,
            'exam_date' => now()->subHour(),
            'exam_end_date' => now()->addDay(),
            'is_active' => true,
            'randomize_questions' => false,
            'passing_grade' => 70,
        ]);
    }

    private function createModule(string $name, string $code): Module
    {
        return Module::create([
            'name' => $name,
            'code' => $code,
            'color' => 'blue',
            'is_active' => true,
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
