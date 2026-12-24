<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\InstitutionSetting;
use App\Models\Module;
use App\Models\ModuleTopic;
use App\Models\Participant;
use App\Models\ParticipantCategory;
use App\Models\Question;
use App\Models\User;
use App\Services\QuestionImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_pages_render_for_authenticated_user(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/admin')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/Dashboard'));
        $this->get('/admin/participants')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/Participants'));
        $this->get('/admin/participant-categories')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/ParticipantCategories/Index'));
        $this->get('/admin/participant-categories/create')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/ParticipantCategories/Form'));
        $this->get('/admin/exams')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/Exams'));
        $this->get('/admin/exams/create')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/Exams/Form'));
        $this->get('/admin/modules')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/Modules/Index'));
        $this->get('/admin/questions')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/Questions'));
        $this->get('/admin/results')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/Results'));
        $this->get('/admin/settings')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Admin/Settings'));
    }

    public function test_guests_are_redirected_to_admin_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_admin_can_create_an_exam_and_a_question(): void
    {
        $this->actingAs(User::factory()->create());

        $this->from('/admin/exams')->post('/admin/exams', [
            'title' => 'Ujian Contoh',
            'subject_name' => 'Matematika',
            'duration_minutes' => 45,
            'exam_date' => now()->subHour()->format('Y-m-d\TH:i'),
            'exam_end_date' => now()->addDay()->format('Y-m-d\TH:i'),
            'is_active' => true,
            'randomize_questions' => false,
            'passing_grade' => 70,
        ])->assertRedirect('/admin/exams');

        $exam = Exam::where('title', 'Ujian Contoh')->firstOrFail();
        $module = Module::create([
            'name' => 'Matematika Dasar',
            'code' => 'matematika-dasar',
            'color' => 'blue',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $topic = $module->topics()->create([
            'name' => 'Aritmatika',
            'code' => 'aritmatika',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $this->post('/admin/questions', [
            'exam_id' => $exam->id,
            'module_id' => $module->id,
            'module_topic_id' => $topic->id,
            'question_number' => 1,
            'question_text' => 'Berapakah $2 + 2$?',
            'score_weight' => 1,
            'correct' => 'A',
            'options' => [
                'A' => ['text' => '4'],
                'B' => ['text' => '5'],
            ],
        ])->assertRedirect('/admin/questions?exam_id='.$exam->id.'&module_id='.$module->id.'&topic_id='.$topic->id);

        $this->assertDatabaseHas('questions', [
            'exam_id' => $exam->id,
            'module_id' => $module->id,
            'module_topic_id' => $topic->id,
            'question_number' => 1,
        ]);
        $this->assertDatabaseHas('question_options', [
            'label' => 'A',
            'is_correct' => true,
        ]);
    }

    public function test_exam_saved_with_selected_category_is_listed_for_participants_in_that_category(): void
    {
        $admin = User::factory()->create();
        $category = ParticipantCategory::create([
            'name' => 'Teknik Informatika',
            'code' => 'ti-ujian',
            'is_active' => true,
        ]);
        $participant = Participant::create([
            'exam_number' => '2026998',
            'full_name' => 'Peserta Informatika',
            'category_id' => $category->id,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get('/admin/exams/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Exams/Form')
                ->where('categories.0.id', $category->id)
                ->where('categories.0.participants_count', 1)
            );

        $this->actingAs($admin)
            ->post('/admin/exams', [
                'title' => 'Ujian Khusus Informatika',
                'subject_name' => 'Pemrograman',
                'duration_minutes' => 60,
                'exam_date' => now()->subHour()->format('Y-m-d\TH:i'),
                'exam_end_date' => now()->addDay()->format('Y-m-d\TH:i'),
                'is_active' => true,
                'randomize_questions' => false,
                'passing_grade' => 70,
                'category_ids' => [$category->id],
            ])
            ->assertRedirect('/admin/exams');

        $exam = Exam::where('title', 'Ujian Khusus Informatika')->firstOrFail();

        $this->assertDatabaseHas('exam_participant_category', [
            'exam_id' => $exam->id,
            'participant_category_id' => $category->id,
        ]);

        $this->get("/admin/exams/{$exam->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Exams/Form')
                ->where('categories.0.id', $category->id)
                ->where('categories.0.participants_count', 1)
            );

        $this->post('/exam/login', [
            'exam_number' => $participant->exam_number,
            'full_name' => $participant->full_name,
        ])->assertRedirect('/exam/confirm');

        $this->get('/exam/confirm')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Exam/Confirm')
                ->where('exams.0.id', $exam->id)
                ->where('participant.category_name', $category->name)
            );
    }

    public function test_admin_can_manage_module_topics(): void
    {
        $this->actingAs(User::factory()->create());

        $module = Module::create([
            'name' => 'Jaringan',
            'code' => 'jaringan',
            'color' => 'blue',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->post("/admin/modules/{$module->id}/topics", [
            'name' => 'Subnetting',
            'code' => 'subnetting',
            'description' => 'Materi subnetting',
            'sort_order' => 0,
            'is_active' => true,
        ])->assertRedirect("/admin/modules/{$module->id}");

        $topic = ModuleTopic::where('module_id', $module->id)->where('code', 'subnetting')->firstOrFail();

        $this->put("/admin/modules/{$module->id}/topics/{$topic->id}", [
            'name' => 'Subnetting Dasar',
            'code' => 'subnetting',
            'description' => 'Materi subnetting dasar',
            'sort_order' => 1,
            'is_active' => false,
        ])->assertRedirect("/admin/modules/{$module->id}");

        $this->assertDatabaseHas('module_topics', [
            'id' => $topic->id,
            'name' => 'Subnetting Dasar',
            'is_active' => false,
        ]);

        $this->delete("/admin/modules/{$module->id}/topics/{$topic->id}")
            ->assertRedirect("/admin/modules/{$module->id}");

        $this->assertDatabaseMissing('module_topics', ['id' => $topic->id]);
    }

    public function test_admin_can_compose_exam_from_topics(): void
    {
        $this->actingAs(User::factory()->create());

        $module = Module::create([
            'name' => 'Jaringan',
            'code' => 'jaringan',
            'color' => 'blue',
            'sort_order' => 0,
            'is_active' => true,
        ]);
        $topic = $module->topics()->create([
            'name' => 'Subnetting',
            'code' => 'subnetting',
            'sort_order' => 0,
            'is_active' => true,
        ]);
        $otherTopic = $module->topics()->create([
            'name' => 'Routing',
            'code' => 'routing',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $previousExam = Exam::create([
            'title' => 'Ujian Lama',
            'subject_name' => 'Jaringan',
            'duration_minutes' => 60,
            'exam_date' => now()->subHour(),
            'exam_end_date' => now()->addDay(),
            'is_active' => true,
            'randomize_questions' => false,
            'passing_grade' => 70,
            'total_questions' => 1,
        ]);

        foreach ([
            [$topic, 'mudah'],
            [$topic, 'sedang'],
            [$topic, 'sulit'],
            [$otherTopic, 'mudah'],
        ] as $index => [$questionTopic, $difficulty]) {
            Question::create([
                'exam_id' => $index === 0 ? $previousExam->id : null,
                'module_id' => $module->id,
                'module_topic_id' => $questionTopic->id,
                'question_number' => $index + 1,
                'question_text' => "Stok {$difficulty} {$index}",
                'difficulty' => $difficulty,
            ]);
        }

        $payload = [
            'title' => 'Ujian Jaringan',
            'subject_name' => 'Jaringan',
            'duration_minutes' => 60,
            'exam_date' => now()->subHour()->format('Y-m-d\TH:i'),
            'exam_end_date' => now()->addDay()->format('Y-m-d\TH:i'),
            'is_active' => true,
            'randomize_questions' => false,
            'passing_grade' => 70,
            'topic_selections' => [
                ['module_topic_id' => $topic->id, 'question_count' => 2, 'easy_count' => 1, 'medium_count' => 1, 'hard_count' => 0],
            ],
        ];

        $this->post('/admin/exams', $payload)->assertRedirect('/admin/exams');

        $exam = Exam::where('title', 'Ujian Jaringan')->firstOrFail();

        $this->assertDatabaseHas('exam_topic_selections', [
            'exam_id' => $exam->id,
            'module_topic_id' => $topic->id,
            'question_count' => 2,
            'easy_count' => 1,
            'medium_count' => 1,
        ]);
        $this->assertSame(2, $exam->fresh()->total_questions);
        $this->assertSame(3, Question::where('module_topic_id', $topic->id)->where('exam_id', $exam->id)->count());
        $this->assertSame(0, $previousExam->fresh()->total_questions);

        $this->get('/admin/questions?exam_id='.$exam->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Questions')
                ->has('questions', 3)
                ->where('questions.0.exam_id', $exam->id)
            );

        $this->get('/admin/exams')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Exams')
                ->where('exams.data', fn ($exams) => collect($exams)->contains(
                    fn ($listedExam) => $listedExam['id'] === $exam->id && $listedExam['total_questions'] === 2,
                ))
            );

        $this->get("/admin/exams/{$exam->id}/edit")
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Exams/Form')
                ->where('exam.topic_selections.0.module_topic_id', $topic->id)
                ->where('exam.topic_selections.0.question_count', 2)
                ->where('modules.0.id', $module->id)
                ->where('modules.0.topics.0.question_counts.total', 3)
                ->where('modules.0.topics.0.question_counts.mudah', 1)
                ->where('modules.0.topics.0.question_counts.sedang', 1)
                ->where('modules.0.topics.0.question_counts.sulit', 1)
            );

        $this->post('/admin/questions', [
            'exam_id' => $exam->id,
            'module_id' => $module->id,
            'module_topic_id' => $topic->id,
            'question_number' => 4,
            'question_text' => 'Soal tambahan',
            'score_weight' => 1,
            'correct' => 'A',
            'options' => [
                'A' => ['text' => 'Benar'],
                'B' => ['text' => 'Salah'],
            ],
        ])->assertRedirect('/admin/questions?exam_id='.$exam->id.'&module_id='.$module->id.'&topic_id='.$topic->id);

        $this->assertSame(2, $exam->fresh()->total_questions);

        $payload['topic_selections'] = [
            ['module_topic_id' => $otherTopic->id, 'question_count' => 1, 'easy_count' => 0, 'medium_count' => 0, 'hard_count' => 0],
        ];

        $this->put("/admin/exams/{$exam->id}", $payload)->assertRedirect('/admin/exams');

        $this->assertSame(1, $exam->topicSelections()->count());
        $this->assertDatabaseHas('exam_topic_selections', [
            'exam_id' => $exam->id,
            'module_topic_id' => $otherTopic->id,
            'question_count' => 1,
            'hard_count' => 0,
        ]);
        $this->assertDatabaseMissing('exam_topic_selections', [
            'exam_id' => $exam->id,
            'module_topic_id' => $topic->id,
        ]);
        $this->assertSame(0, Question::where('module_topic_id', $topic->id)->where('exam_id', $exam->id)->count());
        $this->assertSame(1, Question::where('module_topic_id', $otherTopic->id)->where('exam_id', $exam->id)->count());
        $this->assertSame(1, $exam->fresh()->total_questions);

        $this->get("/admin/exams/{$exam->id}/edit")
            ->assertInertia(fn (Assert $page) => $page
                ->where('exam.topic_selections.0.module_topic_id', $otherTopic->id)
                ->where('exam.topic_selections.0.question_count', 1)
            );

        $payload['topic_selections'] = [];
        $this->put("/admin/exams/{$exam->id}", $payload)->assertRedirect('/admin/exams');

        $this->assertSame(0, $exam->fresh()->total_questions);
        $this->assertSame(0, $exam->topicSelections()->count());
        $this->assertSame(0, Question::where('module_topic_id', $otherTopic->id)->where('exam_id', $exam->id)->count());
    }

    public function test_exam_composition_rejects_totals_and_difficulty_quotas_above_real_topic_stock(): void
    {
        $this->actingAs(User::factory()->create());

        $module = Module::create([
            'name' => 'Jaringan',
            'code' => 'jaringan',
            'color' => 'blue',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $topic = $module->topics()->create([
            'name' => 'Subnetting',
            'code' => 'subnetting',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        foreach (['mudah', 'sedang'] as $index => $difficulty) {
            Question::create([
                'module_id' => $module->id,
                'module_topic_id' => $topic->id,
                'question_number' => $index + 1,
                'question_text' => "Stok {$difficulty}",
                'difficulty' => $difficulty,
            ]);
        }

        $response = $this->from('/admin/exams/create')->post('/admin/exams', [
            'title' => 'Ujian Stok',
            'subject_name' => 'Jaringan',
            'duration_minutes' => 60,
            'exam_date' => now()->subHour()->format('Y-m-d\TH:i'),
            'exam_end_date' => now()->addDay()->format('Y-m-d\TH:i'),
            'is_active' => true,
            'randomize_questions' => false,
            'passing_grade' => 70,
            'topic_selections' => [
                ['module_topic_id' => $topic->id, 'question_count' => 3, 'easy_count' => 2, 'medium_count' => 1, 'hard_count' => 0],
            ],
        ]);

        $response->assertRedirectBackWithErrors([
            'topic_selections.0.question_count' => 'Jumlah soal melebihi stok approved dan aktif (2 soal tersedia).',
            'topic_selections.0.easy_count' => 'Jumlah soal mudah melebihi stok yang tersedia (1 soal).',
        ]);
        $this->assertDatabaseMissing('exams', ['title' => 'Ujian Stok']);
        $this->assertDatabaseCount('exam_topic_selections', 0);
    }

    public function test_admin_can_download_question_template(): void
    {
        $this->actingAs(User::factory()->create());

        $response = $this->get('/admin/questions/template');

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('template-soal.csv', (string) $response->headers->get('Content-Disposition'));

        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringStartsWith(
            'question_text;passage;type;image;option_a;option_b;option_c;option_d;option_e;option_a_image;option_b_image;option_c_image;option_d_image;option_e_image;correct;explanation;difficulty;module_code;topic_code',
            substr($content, 3),
        );
    }

    public function test_downloaded_question_template_can_be_imported(): void
    {
        $this->actingAs(User::factory()->create());

        $exam = Exam::create([
            'title' => 'Ujian Template',
            'subject_name' => 'Umum',
            'duration_minutes' => 60,
            'exam_date' => now()->subHour(),
            'exam_end_date' => now()->addDay(),
            'is_active' => true,
            'randomize_questions' => false,
            'passing_grade' => 70,
        ]);
        $umum = Module::where('code', 'umum')->firstOrFail();
        $matematika = Module::create([
            'name' => 'Penalaran Matematika',
            'code' => 'penalaran-matematika',
            'color' => 'green',
            'sort_order' => 2,
            'is_active' => true,
        ]);
        $matematikaTopic = ModuleTopic::create([
            'module_id' => $matematika->id,
            'name' => 'Umum',
            'code' => 'umum',
            'is_active' => true,
        ]);

        $templateContent = $this->get('/admin/questions/template')->streamedContent();
        $file = UploadedFile::fake()->createWithContent('template-soal.csv', $templateContent);

        $result = (new QuestionImportService)->import($file, $exam->id);

        $this->assertSame(2, $result['imported']);
        $this->assertSame(0, $result['failed']);
        $this->assertSame([], $result['errors']);

        $firstQuestion = Question::where('question_text', 'Berapa hasil dari 2 + 3?')->firstOrFail();
        $this->assertSame($umum->id, $firstQuestion->module_id);
        $this->assertSame($umum->topics()->where('code', 'umum')->value('id'), $firstQuestion->module_topic_id);
        $this->assertSame('Penjelasan: 2 + 3 = 5.', $firstQuestion->explanation);
        $this->assertTrue($firstQuestion->options->firstWhere('label', 'B')->is_correct);
        $this->assertFalse($firstQuestion->options->firstWhere('label', 'A')->is_correct);

        $secondQuestion = Question::where('question_text', 'Manakah dari berikut yang merupakan bilangan prima?')->firstOrFail();
        $this->assertSame($matematika->id, $secondQuestion->module_id);
        $this->assertSame($matematikaTopic->id, $secondQuestion->module_topic_id);
        $this->assertSame('multiple', $secondQuestion->type);
        $this->assertTrue($secondQuestion->options->firstWhere('label', 'A')->is_correct);
        $this->assertTrue($secondQuestion->options->firstWhere('label', 'B')->is_correct);
        $this->assertFalse($secondQuestion->options->firstWhere('label', 'C')->is_correct);
    }

    public function test_admin_can_download_participant_template(): void
    {
        $this->actingAs(User::factory()->create());

        $response = $this->get('/admin/participants/template');

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('template-peserta.csv', (string) $response->headers->get('Content-Disposition'));

        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringStartsWith(
            'exam_number;full_name;nisn;class_name;category_code',
            substr($content, 3),
        );
    }

    public function test_downloaded_participant_template_can_be_imported(): void
    {
        $this->actingAs(User::factory()->create());

        $category = ParticipantCategory::create([
            'name' => 'Umum',
            'code' => 'umum',
            'description' => 'Peserta umum',
            'is_active' => true,
        ]);

        $templateContent = $this->get('/admin/participants/template')->streamedContent();
        $file = UploadedFile::fake()->createWithContent('template-peserta.csv', $templateContent);

        $this->from('/admin/participants')
            ->post('/admin/participants/import', ['file' => $file])
            ->assertRedirect('/admin/participants')
            ->assertSessionHas('success', 'Import selesai: 1 baru, 0 diperbarui, 0 baris gagal.');

        $participant = Participant::where('exam_number', '2026001')->firstOrFail();

        $this->assertSame('Contoh Peserta', $participant->full_name);
        $this->assertSame('1234567890', $participant->nisn);
        $this->assertSame('XII IPA 1', $participant->class_name);
        $this->assertSame($category->id, $participant->category_id);
    }

    public function test_admin_can_filter_questions_by_module(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $exam = Exam::create([
            'title' => 'UTBK Sesi 1',
            'subject_name' => 'TPS',
            'duration_minutes' => 60,
            'exam_date' => now()->subHour(),
            'exam_end_date' => now()->addDay(),
            'is_active' => true,
            'randomize_questions' => false,
            'passing_grade' => 60,
        ]);

        $module1 = Module::create([
            'name' => 'Penalaran Matematika',
            'code' => 'penalaran-matematika',
            'color' => 'blue',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $module2 = Module::create([
            'name' => 'Bahasa Indonesia',
            'code' => 'bahasa-indonesia',
            'color' => 'green',
            'sort_order' => 2,
            'is_active' => true,
        ]);

        Question::create([
            'exam_id' => $exam->id,
            'module_id' => $module1->id,
            'question_number' => 1,
            'question_text' => 'Soal 1 Matematika',
            'score_weight' => 1,
        ]);

        Question::create([
            'exam_id' => $exam->id,
            'module_id' => $module2->id,
            'question_number' => 2,
            'question_text' => 'Soal 2 Bahasa',
            'score_weight' => 1,
        ]);

        $this->get('/admin/questions?exam_id='.$exam->id.'&module_id='.$module1->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Questions')
                ->has('questions', 1)
                ->where('questions.0.module.code', 'penalaran-matematika')
            );
    }

    public function test_admin_module_show_renders_statistics(): void
    {
        $this->actingAs(User::factory()->create());

        $module = Module::create([
            'name' => 'Umum',
            'code' => 'umum-test',
            'color' => 'brand',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $exam = Exam::create([
            'title' => 'Ujian Stats',
            'subject_name' => 'Umum',
            'duration_minutes' => 30,
            'exam_date' => now()->subHour(),
            'exam_end_date' => now()->addDay(),
            'is_active' => true,
            'randomize_questions' => false,
            'passing_grade' => 60,
        ]);

        Question::create([
            'exam_id' => $exam->id,
            'module_id' => $module->id,
            'question_number' => 1,
            'type' => 'single',
            'difficulty' => 'mudah',
            'question_text' => 'Soal Mudah',
            'score_weight' => 1,
        ]);

        Question::create([
            'exam_id' => $exam->id,
            'module_id' => $module->id,
            'question_number' => 2,
            'type' => 'multiple',
            'difficulty' => 'sulit',
            'question_text' => 'Soal Sulit',
            'score_weight' => 1,
        ]);

        $this->get('/admin/modules/'.$module->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Modules/Show')
                ->where('module.questions_count', 2)
                ->where('module.easy_count', 1)
                ->where('module.hard_count', 1)
                ->where('module.single_count', 1)
                ->where('module.multiple_count', 1)
            );
    }

    public function test_admin_can_import_questions_via_endpoint(): void
    {
        $this->actingAs(User::factory()->create());

        $exam = Exam::create([
            'title' => 'Ujian Endpoint Import',
            'subject_name' => 'Campuran',
            'duration_minutes' => 45,
            'exam_date' => now()->subHour(),
            'exam_end_date' => now()->addDay(),
            'is_active' => true,
            'randomize_questions' => false,
            'passing_grade' => 60,
        ]);

        $csv = implode("\n", [
            'question_text,passage,type,option_a,option_b,correct,explanation,difficulty',
            '"Ibu kota Indonesia saat ini?","","single","Jakarta","Bandung","A","Ibu kota adalah Jakarta","mudah"',
        ]);

        $file = UploadedFile::fake()->createWithContent('test_soal.csv', $csv);

        $response = $this->post('/admin/questions/import', [
            'exam_id' => $exam->id,
            'file' => $file,
        ]);

        $response->assertRedirect('/admin/questions?exam_id='.$exam->id);
        $this->assertDatabaseHas('questions', [
            'exam_id' => $exam->id,
            'question_text' => 'Ibu kota Indonesia saat ini?',
            'difficulty' => 'mudah',
        ]);
    }

    public function test_admin_gets_validation_error_for_unsupported_xls_upload(): void
    {
        $this->actingAs(User::factory()->create());

        $file = UploadedFile::fake()->createWithContent('soal.xls', 'legacy workbook');

        $response = $this->post('/admin/questions/import', ['file' => $file]);

        $response->assertRedirectBackWithErrors([
            'file' => 'Format file harus CSV, XLSX, atau XLSM. File XLS lama belum didukung.',
        ]);
        $this->assertDatabaseCount('questions', 0);
    }

    public function test_admin_cannot_import_with_a_default_topic_from_another_module(): void
    {
        $this->actingAs(User::factory()->create());

        $module = Module::where('code', 'umum')->firstOrFail();
        $otherModule = Module::create([
            'name' => 'Jaringan',
            'code' => 'jaringan',
            'color' => 'blue',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $otherTopic = ModuleTopic::create([
            'module_id' => $otherModule->id,
            'name' => 'Jaringan Dasar',
            'code' => 'jaringan-dasar',
            'is_active' => true,
        ]);
        $file = UploadedFile::fake()->createWithContent(
            'soal.csv',
            'question_text,option_a,option_b,correct'."\n".'Soal,A,B,A',
        );

        $response = $this->from('/admin/questions')->post('/admin/questions/import', [
            'module_id' => $module->id,
            'module_topic_id' => $otherTopic->id,
            'file' => $file,
        ]);

        $response->assertRedirectBackWithErrors([
            'module_topic_id' => 'Topik default harus berasal dari modul yang dipilih.',
        ]);
        $this->assertDatabaseCount('questions', 0);
    }

    public function test_admin_can_update_violation_settings(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post('/admin/settings', [
            'school_name' => 'SMK Contoh',
            'academic_year' => '2026/2027',
            'exam_event_name' => 'Ujian 2026',
            'passing_grade_default' => 75,
            'violations_enabled' => false,
            'violation_limit' => 5,
        ])->assertRedirect();

        $settings = InstitutionSetting::current();

        $this->assertFalse($settings->violations_enabled);
        $this->assertSame(5, $settings->violation_limit);
    }

    public function test_admin_exam_requires_schedule_window(): void
    {
        $this->actingAs(User::factory()->create());

        $this->from('/admin/exams/create')->post('/admin/exams', [
            'title' => 'Ujian Tanpa Jadwal',
            'subject_name' => 'Matematika',
            'duration_minutes' => 45,
            'is_active' => true,
            'passing_grade' => 70,
        ])->assertSessionHasErrors(['exam_date', 'exam_end_date']);
    }

    public function test_admin_exam_end_date_must_not_precede_start(): void
    {
        $this->actingAs(User::factory()->create());

        $this->from('/admin/exams/create')->post('/admin/exams', [
            'title' => 'Ujian Jadwal Terbalik',
            'subject_name' => 'Matematika',
            'duration_minutes' => 45,
            'exam_date' => now()->addDay()->format('Y-m-d\TH:i'),
            'exam_end_date' => now()->subDay()->format('Y-m-d\TH:i'),
            'is_active' => true,
            'passing_grade' => 70,
        ])->assertSessionHasErrors('exam_end_date');
    }

    public function test_exam_assignment_rejects_staff_with_wrong_role(): void
    {
        $pengawas = User::factory()->pengawas()->create();

        $this->actingAs(User::factory()->create());

        $this->from('/admin/exams/create')->post('/admin/exams', [
            'title' => 'Ujian Assignment Salah',
            'subject_name' => 'Matematika',
            'duration_minutes' => 45,
            'exam_date' => now()->subHour()->format('Y-m-d\TH:i'),
            'exam_end_date' => now()->addDay()->format('Y-m-d\TH:i'),
            'is_active' => true,
            'passing_grade' => 70,
            'dosen_ids' => [$pengawas->id],
        ])->assertSessionHasErrors('dosen_ids.0');

        $this->assertDatabaseCount('exams', 0);
    }
}
