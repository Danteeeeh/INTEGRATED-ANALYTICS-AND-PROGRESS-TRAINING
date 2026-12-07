<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreLessonRequest;
use App\Http\Requests\UpdateLessonRequest;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Module;
use App\Services\ReorderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LessonController extends Controller
{
    public function __construct(private ReorderService $reorder) {}

    public function index(?Course $course = null, ?Module $module = null, ?Request $request = null): View
    {
        // This action also serves the standalone /admin/lessons page, which has
        // neither {course} nor {module}, so both stay optional here. On the
        // nested route they are consumed positionally, which is what keeps the
        // remaining parameters aligned.
        $this->authorize('viewAny', Lesson::class);

        // Standalone /admin/lessons has no {module}: only treat as course-context
        // when the module id actually came from the route (not an empty instance).
        $hasRouteModule = $module !== null && $module->exists;

        $query = Lesson::with(['module', 'materials'])->withCount('materials');

        if ($hasRouteModule) {
            $this->authorize('view', $module);
            $query->where('module_id', $module->id);
        }

        // Standalone filters. $request is normally injected by the container;
        // guard anyway because this action also answers a bare route that has
        // no request to bind.
        $request = $request ?? request();

        if ($request->filled('module_id')) {
            $query->where('module_id', $request->module_id);
        }
        if ($request->filled('course_id')) {
            $query->whereHas('module', fn ($q) => $q->where('course_id', $request->course_id));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Filter by department code
        if ($request->filled('department')) {
            $department = \App\Models\Department::where('code', $request->department)->first();
            if ($department) {
                $query->whereHas('module.course', function ($q) use ($department) {
                    $q->where('department_id', $department->id);
                });
            }
        }

        // Filter by program code
        if ($request->filled('program')) {
            $program = \App\Models\Program::where('code', $request->program)->first();
            if ($program) {
                $query->whereHas('module.course', function ($q) use ($program) {
                    $q->where('program_id', $program->id);
                });
            }
        }

        $lessons = $query->orderBy('module_id')->orderBy('position')->orderBy('id')->paginate(20);

        $modules = \App\Models\Module::with('course')->orderBy('title')->get(['id', 'title', 'course_id']);
        $courses = \App\Models\Course::orderBy('code')->get(['id', 'code', 'title']);

        // For the standalone page, the view must not see an empty Module instance.
        if (! $hasRouteModule) {
            $module = null;
        }

        return view('admin.lessons.index', compact('module', 'lessons', 'modules', 'courses'));
    }

    public function create(Course $course, Module $module): View
    {
        $this->authorize('create', Lesson::class);
        $this->authorize('view', $module);

        $modules = Module::where('course_id', $module->course_id)
            ->orderBy('position')
            ->get(['id', 'title']);

        return view('admin.lessons.create', compact('module', 'modules'));
    }

    public function store(StoreLessonRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['created_by'] = $request->user()->id;
        $data['position'] = $data['position'] ?? Lesson::where('module_id', $data['module_id'])->max('position') + 1;
        $data['is_required'] = $request->boolean('is_required', false);

        $lesson = Lesson::create($data);

        if ($lesson->status === Lesson::STATUS_PUBLISHED) {
            app(\App\Services\NotificationService::class)->sendLessonPublishedNotification($lesson);
        }

        session()->flash('success', 'Lesson created successfully.');

        return redirect()->route('admin.courses.modules.lessons.show', [$lesson->module->course_id, $lesson->module, $lesson]);
    }

    public function show(Course $course, Module $module, Lesson $lesson): View
    {
        $this->authorize('view', $lesson);

        $lesson->load(['module.course', 'materials', 'creator']);

        return view('admin.lessons.show', compact('module', 'lesson'));
    }

    public function edit(Course $course, Module $module, Lesson $lesson): View
    {
        $this->authorize('update', $lesson);

        $modules = Module::where('course_id', $module->course_id)
            ->orderBy('position')
            ->get(['id', 'title']);

        return view('admin.lessons.edit', compact('module', 'lesson', 'modules'));
    }

    public function update(UpdateLessonRequest $request, Course $course, Module $module, Lesson $lesson): RedirectResponse
    {
        $data = $request->validated();
        $data['is_required'] = $request->boolean('is_required', $lesson->is_required);

        $wasPublished = $lesson->status === Lesson::STATUS_PUBLISHED;
        $lesson->update($data);

        if (! $wasPublished && $lesson->status === Lesson::STATUS_PUBLISHED) {
            app(\App\Services\NotificationService::class)->sendLessonPublishedNotification($lesson);
        }

        session()->flash('success', 'Lesson updated successfully.');

        return redirect()->route('admin.courses.modules.lessons.show', [$lesson->module->course_id, $lesson->module, $lesson]);
    }

    public function destroy(Course $course, Module $module, Lesson $lesson): RedirectResponse
    {
        $this->authorize('delete', $lesson);

        try {
            $lesson->delete();
            session()->flash('success', 'Lesson archived successfully.');
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.courses.modules.show', [$module->course_id, $module]);
    }

    public function reorder(Request $request, Course $course, Module $module): RedirectResponse
    {
        $request->validate([
            'lesson_ids' => 'required|array',
            'lesson_ids.*' => 'exists:lessons,id',
        ]);

        $this->authorize('update', $module);

        foreach ($request->lesson_ids as $id) {
            $lesson = Lesson::findOrFail($id);
            if ($lesson->module_id !== $module->id) {
                abort(403);
            }
            $this->authorize('update', $lesson);
        }

        $this->reorder->reorder(Lesson::class, $request->lesson_ids, 'module_id', $module->id);

        session()->flash('success', 'Lessons reordered successfully.');

        return back();
    }

    public function publish(Course $course, Module $module, Lesson $lesson): RedirectResponse
    {
        $this->authorize('update', $lesson);

        $lesson->update(['status' => Lesson::STATUS_PUBLISHED]);
        app(\App\Services\NotificationService::class)->sendLessonPublishedNotification($lesson->fresh());

        session()->flash('success', 'Lesson published successfully.');

        return back();
    }

    public function unpublish(Course $course, Module $module, Lesson $lesson): RedirectResponse
    {
        $this->authorize('update', $lesson);

        $lesson->update(['status' => Lesson::STATUS_DRAFT]);

        session()->flash('success', 'Lesson unpublished (draft) successfully.');

        return back();
    }
}
