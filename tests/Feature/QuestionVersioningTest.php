<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\Module;
use App\Models\ModuleTopic;
use App\Models\Question;
use App\Models\User;
use App\QuestionReviewStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuestionVersioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_updating_question_three_times_stores_consecutive_versions(): void
    {
        $admin = User::factory()->create();
        [$module, $topic] = $this->moduleTopic();
        $exam = $this->createExam();
        $question = $this->createQuestion($exam);

        foreach (['Edit pertama.', 'Edit kedua.', 'Edit ketiga.'] as $questionText) {
            $this->actingAs($admin)
                ->post("/admin/questions/{$question->id}", $this->payload($exam, [
                    'question_text' => $questionText,
                ]))
                ->assertRedirect(route('admin.questions.index', ['exam_id' => $exam->id, 'module_id' => $module->id, 'topic_id' => $topic->id]));
        }

        $fresh = $question->fresh();

        $this->assertSame(
            [1, 2, 3],
            $fresh->versions()->orderBy('version_number')->pluck('version_number')->all()
        );
        $this->assertSame(3, $fresh->current_version);
        $this->assertSame('Edit ketiga.', $fresh->question_text);
    }

    public function test_removing_image_after_question_has_multiple_versions_succeeds(): void
    {
        $admin = User::factory()->create();
        [$module, $topic] = $this->moduleTopic();
        $exam = $this->createExam();
        $question = $this->createQuestion($exam, [
            'question_text' => '',
            'image_url' => 'https://example.test/question-media/soal.jpg',
        ]);

        foreach (['Edit pertama.', 'Edit kedua.'] as $questionText) {
            $this->actingAs($admin)
                ->post("/admin/questions/{$question->id}", $this->payload($exam, [
                    'question_text' => $questionText,
                ]))
                ->assertRedirect(route('admin.questions.index', ['exam_id' => $exam->id, 'module_id' => $module->id, 'topic_id' => $topic->id]));
        }

        $this->actingAs($admin)
            ->post("/admin/questions/{$question->id}", $this->payload($exam, [
                'question_text' => 'Teks soal pengganti gambar.',
                'image_remove' => '1',
            ]))
            ->assertRedirect(route('admin.questions.index', ['exam_id' => $exam->id, 'module_id' => $module->id, 'topic_id' => $topic->id]));

        $fresh = $question->fresh();

        $this->assertNull($fresh->image_url);
        $this->assertSame('Teks soal pengganti gambar.', $fresh->question_text);
        $this->assertSame(3, $fresh->current_version);
        $this->assertSame(3, $fresh->versions()->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(Exam $exam, array $overrides = []): array
    {
        [$module, $topic] = $this->moduleTopic();

        return [
            'exam_id' => $exam->id,
            'module_id' => $module->id,
            'module_topic_id' => $topic->id,
            'question_number' => 1,
            'type' => 'single',
            'difficulty' => '',
            'passage' => '',
            'question_text' => '',
            'score_weight' => 1,
            'explanation' => '',
            'is_active' => 1,
            'options' => [
                ['label' => 'A', 'text' => 'Pilihan A', 'is_correct' => 1, 'correct' => 1],
                ['label' => 'B', 'text' => 'Pilihan B', 'is_correct' => 0, 'correct' => 0],
            ],
            'correct' => 'A',
            ...$overrides,
        ];
    }

    private ?Module $module = null;

    private ?ModuleTopic $topic = null;

    /**
     * @return array{0: Module, 1: ModuleTopic}
     */
    private function moduleTopic(): array
    {
        $this->module ??= Module::firstOrCreate(
            ['code' => 'umum'],
            ['name' => 'Umum', 'color' => 'slate', 'sort_order' => 0, 'is_active' => true],
        );
        $this->topic ??= $this->module->topics()->firstOrCreate(
            ['code' => 'umum'],
            ['name' => 'Umum', 'sort_order' => 0, 'is_active' => true],
        );

        return [$this->module, $this->topic];
    }

    private function createExam(): Exam
    {
        return Exam::create([
            'title' => 'Ujian Versioning',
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
    private function createQuestion(Exam $exam, array $attributes = []): Question
    {
        return Question::create([
            'exam_id' => $exam->id,
            'question_number' => 1,
            'question_text' => 'Soal awal.',
            'score_weight' => 1,
            'is_active' => true,
            'review_status' => QuestionReviewStatus::Approved,
            ...$attributes,
        ]);
    }
}
