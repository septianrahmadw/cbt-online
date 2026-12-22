<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Module;
use App\Models\ModuleTopic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ModuleTopicController extends Controller
{
    public function create(Module $module): Response
    {
        return Inertia::render('Admin/Modules/TopicForm', [
            'module' => $this->modulePayload($module),
            'topic' => null,
            'nextSortOrder' => (int) $module->topics()->max('sort_order') + 1,
        ]);
    }

    public function store(Request $request, Module $module): RedirectResponse
    {
        $data = $this->validated($request, $module);
        $module->topics()->create($data);

        return redirect()
            ->route('admin.modules.show', $module)
            ->with('success', 'Topik berhasil ditambahkan.');
    }

    public function edit(Module $module, ModuleTopic $topic): Response
    {
        abort_unless($topic->module_id === $module->id, 404);

        return Inertia::render('Admin/Modules/TopicForm', [
            'module' => $this->modulePayload($module),
            'topic' => [
                'id' => $topic->id,
                'name' => $topic->name,
                'code' => $topic->code,
                'description' => $topic->description,
                'sort_order' => $topic->sort_order,
                'is_active' => $topic->is_active,
            ],
            'nextSortOrder' => null,
        ]);
    }

    public function update(Request $request, Module $module, ModuleTopic $topic): RedirectResponse
    {
        abort_unless($topic->module_id === $module->id, 404);

        $topic->update($this->validated($request, $module, $topic));

        return redirect()
            ->route('admin.modules.show', $module)
            ->with('success', 'Topik diperbarui.');
    }

    public function destroy(Module $module, ModuleTopic $topic): RedirectResponse
    {
        abort_unless($topic->module_id === $module->id, 404);

        $topic->delete();

        return redirect()
            ->route('admin.modules.show', $module)
            ->with('success', 'Topik dihapus. Soal terkait tidak ikut dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, Module $module, ?ModuleTopic $topic = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => [
                'required',
                'string',
                'max:100',
                'regex:/^[a-z0-9_-]+$/',
                Rule::unique('module_topics', 'code')
                    ->where(fn ($query) => $query->where('module_id', $module->id))
                    ->ignore($topic?->id),
            ],
            'description' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['required', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ]);
    }

    /**
     * @return array{id:int,name:string,code:string}
     */
    private function modulePayload(Module $module): array
    {
        return [
            'id' => $module->id,
            'name' => $module->name,
            'code' => $module->code,
        ];
    }
}
