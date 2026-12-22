<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\Module;
use App\Models\ModuleTopic;
use App\Models\Participant;
use App\Models\Question;
use App\Models\QuestionOption;
use App\QuestionReviewStatus;
use App\Services\ExamService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use RuntimeException;
use Tests\TestCase;

class ExamTopicCompositionTest extends TestCase
{
    use RefreshDatabase;

    public function test_exam_start_picks_questions_from_selected_topics_with_difficulty_quota(): void
    {
        $exam = $this->createExam();
        $topic = $this->createTopic();
        $otherTopic = $this->createTopic('routing');

        $easy = $this->createQuestion($topic, 'mudah');
        $medium = $this->createQuestion($topic, 'sedang');
        $hard = $this->createQuestion($topic, 'sulit');
        $otherTopicQuestion = $this->createQuestion($otherTopic, 'mudah');

        $exam->topicSelections()->create([
            'module_topic_id' => $topic->id,
            'question_count' => 2,
            'easy_count' => 1,
            'medium_count' => 1,
            'hard_count' => 0,
        ]);

        $participant = $this->createParticipant();

        $session = app(ExamService::class)->start($exam, $participant, Request::create('/exam/start', 'POST'));

        $pickedIds = $session->sessionQuestions->pluck('question_id');

        $this->assertCount(2, $pickedIds);
        $this->assertTrue($pickedIds->contains($easy->id));
        $this->assertTrue($pickedIds->contains($medium->id));
        $this->assertFalse($pickedIds->contains($hard->id));
        $this->assertFalse($pickedIds->contains($otherTopicQuestion->id));
    }

    public function test_exam_start_fails_when_selected_topic_stock_is_insufficient(): void
    {
        $exam = $this->createExam();
        $topic = $this->createTopic();

        $this->createQuestion($topic, 'mudah');

        $exam->topicSelections()->create([
            'module_topic_id' => $topic->id,
            'question_count' => 3,
        ]);

        $this->expectException(RuntimeException::class);

        app(ExamService::class)->start($exam, $this->createParticipant(), Request::create('/exam/start', 'POST'));
    }

    private function createExam(): Exam
    {
        return Exam::create([
            'title' => 'Ujian Topik',
            'subject_name' => 'Jaringan',
            'duration_minutes' => 60,
            'exam_date' => now()->subHour(),
            'exam_end_date' => now()->addDay(),
            'is_active' => true,
            'randomize_questions' => false,
            'passing_grade' => 70,
        ]);
    }

    private function createTopic(string $code = 'subnetting'): ModuleTopic
    {
        $module = Module::firstOrCreate(
            ['code' => 'jaringan'],
            ['name' => 'Jaringan', 'color' => 'blue', 'sort_order' => 0, 'is_active' => true],
        );

        return $module->topics()->firstOrCreate(
            ['code' => $code],
            ['name' => ucfirst($code), 'sort_order' => 0, 'is_active' => true],
        );
    }

    private function createQuestion(ModuleTopic $topic, ?string $difficulty = null): Question
    {
        $number = (int) $topic->questions()->max('question_number') + 1;

        $question = Question::create([
            'module_id' => $topic->module_id,
            'module_topic_id' => $topic->id,
            'question_number' => $number,
            'question_text' => "Soal {$number}",
            'difficulty' => $difficulty,
            'score_weight' => 1,
            'is_active' => true,
            'review_status' => QuestionReviewStatus::Approved,
        ]);

        QuestionOption::create([
            'question_id' => $question->id,
            'label' => 'A',
            'option_text' => 'Jawaban',
            'is_correct' => true,
        ]);

        return $question;
    }

    private function createParticipant(): Participant
    {
        return Participant::create([
            'exam_number' => '2026999',
            'full_name' => 'Peserta Topik',
            'is_active' => true,
        ]);
    }
}
