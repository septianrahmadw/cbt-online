<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\Module;
use App\Models\ModuleTopic;
use App\Models\ParticipantCategory;
use App\Models\Question;
use App\Models\User;
use App\UserRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ExamController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Exam::class);

        $exams = Exam::visibleTo($request->user())
            ->with([
                'participantCategories' => fn ($query) => $query->orderBy('name')->get(['participant_categories.id', 'name', 'code']),
                'assignedUsers:id,name,role',
            ])
            ->withCount(['sessions', 'results', 'participantCategories'])
            ->latest()
            ->paginate(10);

        return Inertia::render('Admin/Exams', [
            'exams' => $exams,
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Exam::class);

        return Inertia::render('Admin/Exams/Form', [
            'exam' => null,
            'categories' => $this->categoryOptions(),
            ...$this->staffOptions(),
            'modules' => $this->moduleTopicOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Exam::class);

        $data = $this->validated($request);
        $exam = Exam::create([
            ...$data['exam'],
            'created_by' => $request->user()->id,
        ]);
        $exam->participantCategories()->sync($data['category_ids']);
        $this->syncAssignments($exam, $data, $request);
        $this->syncTopicSelections($exam, $data['topic_selections']);

        return redirect()
            ->route('admin.exams.index')
            ->with('success', 'Ujian berhasil dibuat.');
    }

    public function edit(Exam $exam): Response
    {
        $this->authorize('update', $exam);

        $exam->load(['participantCategories:id,name,code', 'assignedUsers:id,name,role', 'topicSelections.topic:id,name,module_id']);

        return Inertia::render('Admin/Exams/Form', [
            'exam' => [
                'id' => $exam->id,
                'title' => $exam->title,
                'subject_name' => $exam->subject_name,
                'duration_minutes' => $exam->duration_minutes,
                'exam_date' => $exam->exam_date?->format('Y-m-d\TH:i'),
                'exam_end_date' => $exam->exam_end_date?->format('Y-m-d\TH:i'),
                'is_active' => $exam->is_active,
                'violations_enabled' => $exam->violations_enabled,
                'violation_limit' => $exam->violation_limit,
                'randomize_questions' => $exam->randomize_questions,
                'passing_grade' => $exam->passing_grade,
                'results_visible' => $exam->results_visible,
                'category_ids' => $exam->participantCategories->pluck('id')->values(),
                'dosen_ids' => $exam->assignedUsers
                    ->where('role', UserRole::Dosen)
                    ->pluck('id')
                    ->values(),
                'pengawas_ids' => $exam->assignedUsers
                    ->where('role', UserRole::Pengawas)
                    ->pluck('id')
                    ->values(),
                'topic_selections' => $exam->topicSelections->map(fn ($s) => [
                    'module_topic_id' => $s->module_topic_id,
                    'module_id' => $s->topic?->module_id,
                    'question_count' => $s->question_count,
                    'easy_count' => $s->easy_count,
                    'medium_count' => $s->medium_count,
                    'hard_count' => $s->hard_count,
                ])->values(),
            ],
            'categories' => $this->categoryOptions(),
            ...$this->staffOptions(),
            'modules' => $this->moduleTopicOptions(),
        ]);
    }

    public function update(Request $request, Exam $exam): RedirectResponse
    {
        $this->authorize('update', $exam);

        $data = $this->validated($request);
        $exam->update($data['exam']);
        $exam->participantCategories()->sync($data['category_ids']);
        $this->syncAssignments($exam, $data, $request);
        $this->syncTopicSelections($exam, $data['topic_selections']);

        return redirect()
            ->route('admin.exams.index')
            ->with('success', 'Ujian diperbarui.');
    }

    public function destroy(Exam $exam): RedirectResponse
    {
        $this->authorize('delete', $exam);

        $exam->delete();

        return back()->with('success', 'Ujian dihapus.');
    }

    /**
     * @return array{exam: array<string, mixed>, category_ids: array<int>, dosen_ids: array<int>, pengawas_ids: array<int>, topic_selections: array<int, array<string,int>>}
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'subject_name' => ['required', 'string', 'max:150'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:600'],
            'exam_date' => ['required', 'date'],
            'exam_end_date' => ['required', 'date', 'after_or_equal:exam_date'],
            'violation_setting' => ['nullable', 'in:global,enabled,disabled'],
            'violation_limit' => ['nullable', 'integer', 'min:1', 'max:10'],
            'is_active' => ['boolean'],
            'randomize_questions' => ['boolean'],
            'passing_grade' => ['required', 'integer', 'min:0', 'max:100'],
            'results_visible' => ['boolean'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', 'exists:participant_categories,id'],
            'dosen_ids' => ['nullable', 'array'],
            'dosen_ids.*' => [
                'integer',
                Rule::exists('users', 'id')->where('role', UserRole::Dosen->value),
            ],
            'pengawas_ids' => ['nullable', 'array'],
            'pengawas_ids.*' => [
                'integer',
                Rule::exists('users', 'id')->where('role', UserRole::Pengawas->value),
            ],
            'topic_selections' => ['nullable', 'array'],
            'topic_selections.*.module_topic_id' => ['required', 'integer', 'distinct', 'exists:module_topics,id'],
            'topic_selections.*.question_count' => ['required', 'integer', 'min:1', 'max:500'],
            'topic_selections.*.easy_count' => ['nullable', 'integer', 'min:0', 'max:500'],
            'topic_selections.*.medium_count' => ['nullable', 'integer', 'min:0', 'max:500'],
            'topic_selections.*.hard_count' => ['nullable', 'integer', 'min:0', 'max:500'],
        ]);

        $violationSetting = $data['violation_setting'] ?? 'global';
        $violationsEnabled = match ($violationSetting) {
            'enabled' => true,
            'disabled' => false,
            default => null,
        };
        $violationLimit = $violationSetting === 'global' ? null : ($data['violation_limit'] ?? null);

        $exam = [
            'title' => $data['title'],
            'subject_name' => $data['subject_name'],
            'duration_minutes' => $data['duration_minutes'],
            'exam_date' => $data['exam_date'],
            'exam_end_date' => $data['exam_end_date'],
            'is_active' => (bool) ($data['is_active'] ?? false),
            'violations_enabled' => $violationsEnabled,
            'violation_limit' => $violationLimit,
            'randomize_questions' => (bool) ($data['randomize_questions'] ?? false),
            'passing_grade' => $data['passing_grade'],
            'results_visible' => (bool) ($data['results_visible'] ?? false),
        ];

        $topicSelections = [];
        $selectionRows = array_values($data['topic_selections'] ?? []);
        $questionCountsByTopic = ModuleTopic::query()
            ->whereKey(array_map(
                fn (array $row): int => (int) $row['module_topic_id'],
                $selectionRows,
            ))
            ->withCount($this->topicQuestionCountConstraints())
            ->get()
            ->keyBy('id');
        $selectionErrors = [];

        foreach ($selectionRows as $i => $row) {
            $easy = (int) ($row['easy_count'] ?? 0);
            $medium = (int) ($row['medium_count'] ?? 0);
            $hard = (int) ($row['hard_count'] ?? 0);
            $total = (int) $row['question_count'];
            $sum = $easy + $medium + $hard;
            $questionCounts = $questionCountsByTopic->get((int) $row['module_topic_id']);

            if ($questionCounts) {
                if ($total > $questionCounts->available_question_count) {
                    $selectionErrors["topic_selections.{$i}.question_count"] =
                        "Jumlah soal melebihi stok approved dan aktif ({$questionCounts->available_question_count} soal tersedia).";
                }

                foreach ([
                    'easy_count' => ['available_easy_count', 'mudah'],
                    'medium_count' => ['available_medium_count', 'sedang'],
                    'hard_count' => ['available_hard_count', 'sulit'],
                ] as $field => [$availableField, $difficultyLabel]) {
                    if (($row[$field] ?? 0) > $questionCounts->{$availableField}) {
                        $selectionErrors["topic_selections.{$i}.{$field}"] =
                            "Jumlah soal {$difficultyLabel} melebihi stok yang tersedia ({$questionCounts->{$availableField}} soal).";
                    }
                }
            }

            if ($sum > 0 && $sum !== $total) {
                $selectionErrors["topic_selections.{$i}"] =
                    'Jumlah mudah+sedang+sulit harus sama dengan jumlah soal topik, atau biarkan rincian kesulitan 0 semua untuk pengambilan acak.';
            }

            $topicSelections[] = [
                'module_topic_id' => (int) $row['module_topic_id'],
                'question_count' => $total,
                'easy_count' => $easy,
                'medium_count' => $medium,
                'hard_count' => $hard,
                'sort_order' => $i,
            ];
        }

        if ($selectionErrors !== []) {
            throw ValidationException::withMessages($selectionErrors);
        }

        return [
            'exam' => $exam,
            'category_ids' => $data['category_ids'] ?? [],
            'dosen_ids' => $data['dosen_ids'] ?? [],
            'pengawas_ids' => $data['pengawas_ids'] ?? [],
            'topic_selections' => $topicSelections,
        ];
    }

    /**
     * @param  array{dosen_ids: array<int>, pengawas_ids: array<int>}  $data
     */
    private function syncAssignments(Exam $exam, array $data, Request $request): void
    {
        $staffIds = array_values(array_unique([
            ...$data['dosen_ids'],
            ...$data['pengawas_ids'],
        ]));

        $exam->assignedUsers()->syncWithPivotValues($staffIds, [
            'assigned_by' => $request->user()->id,
        ]);
    }

    /**
     * @return array<int, array{id: int, name: string, code: string, participants_count: int}>
     */
    private function categoryOptions(): array
    {
        return ParticipantCategory::query()
            ->where('is_active', true)
            ->select(['id', 'name', 'code'])
            ->withCount('participants')
            ->orderBy('name')
            ->get()
            ->map(fn (ParticipantCategory $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'code' => $category->code,
                'participants_count' => $category->participants_count,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{dosens: array<int, array{id: int, name: string}>, pengawas: array<int, array{id: int, name: string}>}
     */
    private function staffOptions(): array
    {
        $staff = User::whereIn('role', [UserRole::Dosen->value, UserRole::Pengawas->value])
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'role']);

        return [
            'dosens' => $staff
                ->where('role', UserRole::Dosen)
                ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])
                ->values()
                ->all(),
            'pengawas' => $staff
                ->where('role', UserRole::Pengawas)
                ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<int, array<string,mixed>>
     */
    private function moduleTopicOptions(): array
    {
        return Module::with(['topics' => fn ($query) => $query
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->withCount($this->topicQuestionCountConstraints())])
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn ($m) => [
                'id' => $m->id,
                'name' => $m->name,
                'code' => $m->code,
                'topics' => $m->topics->map(fn ($t) => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'code' => $t->code,
                    'question_counts' => [
                        'total' => $t->available_question_count,
                        'mudah' => $t->available_easy_count,
                        'sedang' => $t->available_medium_count,
                        'sulit' => $t->available_hard_count,
                    ],
                ])->values(),
            ])->values()->all();
    }

    /**
     * @return array<string, \Closure>
     */
    private function topicQuestionCountConstraints(): array
    {
        return [
            'questions as available_question_count' => fn ($query) => $query->approved(),
            'questions as available_easy_count' => fn ($query) => $query->approved()->where('difficulty', 'mudah'),
            'questions as available_medium_count' => fn ($query) => $query->approved()->where('difficulty', 'sedang'),
            'questions as available_hard_count' => fn ($query) => $query->approved()->where('difficulty', 'sulit'),
        ];
    }

    /**
     * @param  array<int, array<string,int>>  $selections
     */
    private function syncTopicSelections(Exam $exam, array $selections): void
    {
        $previousTopicIds = $exam->topicSelections()->pluck('module_topic_id');
        $selectedTopicIds = collect($selections)->pluck('module_topic_id')->all();
        $removedTopicIds = $previousTopicIds->diff($selectedTopicIds)->values()->all();

        if ($removedTopicIds !== []) {
            Question::query()
                ->where('exam_id', $exam->id)
                ->whereIn('module_topic_id', $removedTopicIds)
                ->update(['exam_id' => null]);
        }

        $exam->topicSelections()->delete();
        foreach ($selections as $row) {
            $exam->topicSelections()->create($row);
        }

        if ($selectedTopicIds !== []) {
            $previousExamIds = Question::query()
                ->approved()
                ->whereIn('module_topic_id', $selectedTopicIds)
                ->whereNotNull('exam_id')
                ->where('exam_id', '!=', $exam->id)
                ->distinct()
                ->pluck('exam_id');

            Question::query()
                ->approved()
                ->whereIn('module_topic_id', $selectedTopicIds)
                ->update(['exam_id' => $exam->id]);

            Exam::query()
                ->whereKey($previousExamIds)
                ->get()
                ->each(fn (Exam $previousExam) => $previousExam->syncTotalQuestions());
        }

        $exam->syncTotalQuestions(approvedOnly: true);
    }
}
