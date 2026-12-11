<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SubjectRequest;
use App\Models\KnowledgeArea;
use App\Models\Subject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Asignaturas y materias.
 */
class SubjectController extends Controller
{
    public function index(Request $request): Response
    {
        $subjects = Subject::query()
            ->withCount('studyPlans')
            ->with('knowledgeAreas:id,name')
            ->when($request->search, fn ($q, $search) => $q->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            }))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('admin/subjects/Index', [
            'subjects' => $subjects,
            'filters' => $request->only('search'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/subjects/Create', $this->formData());
    }

    public function store(SubjectRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $subject = Subject::create(Arr::except($data, 'knowledge_area_ids'));
        $subject->knowledgeAreas()->sync($data['knowledge_area_ids'] ?? []);

        return redirect()
            ->route('admin.subjects.index')
            ->with('success', 'Asignatura registrada correctamente.');
    }

    public function edit(Subject $subject): Response
    {
        return Inertia::render('admin/subjects/Edit', [
            'subject' => $subject->load('knowledgeAreas:id'),
            ...$this->formData(),
        ]);
    }

    public function update(SubjectRequest $request, Subject $subject): RedirectResponse
    {
        $data = $request->validated();
        $subject->update(Arr::except($data, 'knowledge_area_ids'));
        $subject->knowledgeAreas()->sync($data['knowledge_area_ids'] ?? []);

        return redirect()
            ->route('admin.subjects.index')
            ->with('success', 'Asignatura actualizada correctamente.');
    }

    public function destroy(Subject $subject): RedirectResponse
    {
        $subject->delete();

        return redirect()
            ->route('admin.subjects.index')
            ->with('success', 'Asignatura eliminada correctamente.');
    }

    /** Áreas de conocimiento: definen qué docentes pueden dar la asignatura. */
    private function formData(): array
    {
        return [
            'knowledgeAreas' => KnowledgeArea::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ];
    }
}
