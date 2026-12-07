<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonMaterial;
use App\Models\MediaFile;
use App\Models\Module;
use App\Services\FileUploadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LessonController extends Controller
{
    /**
 * Lessons for a course, or for one of its modules.
 *
 * This action backs two routes: instructor/courses/{course}/lessons (the
 * course picker, no module) and .../modules/{module}/lessons. It previously
 * required a Module unconditionally, so the course-level route built an empty
 * one and 404'd. $module is therefore optional and, when absent, every lesson
 * in the course is listed instead.
 */
public function index(Course $course, ?Module $module = null): View
    {
        $this->authorize('viewAny', Lesson::class);

        abort_if(! $course->isManagedBy(auth()->user()), 403);

        if ($module) {
            abort_if($module->course_id !== $course->id, 404);

            $query = Lesson::where('module_id', $module->id);
        } else {
            $query = Lesson::whereHas('module', fn ($q) => $q->where('course_id', $course->id));
        }

        $lessons = $query
            ->with('module', 'materials')
            ->orderBy('module_id')
            ->orderBy('position', 'asc')
            ->paginate(10);

        return view('instructor.courses.modules.lessons.index', compact('course', 'module', 'lessons'));
    }

    public function create(Course $course, Module $module): View
    {
        $this->authorize('create', Lesson::class);

        abort_if(! $course->isManagedBy(auth()->user()), 403);
        abort_if($module->course_id !== $course->id, 404);

        $lessonTypes = [
            Lesson::TYPE_TEXT => 'Text',
            Lesson::TYPE_VIDEO => 'Video',
            Lesson::TYPE_AUDIO => 'Audio',
            Lesson::TYPE_PDF => 'PDF',
            Lesson::TYPE_DOCUMENT => 'Document',
            Lesson::TYPE_PRESENTATION => 'Presentation',
            Lesson::TYPE_EXTERNAL => 'External',
        ];

        return view('instructor.courses.modules.lessons.create', compact('course', 'module', 'lessonTypes'));
    }

    public function store(Request $request, Course $course, Module $module): RedirectResponse
    {
        $this->authorize('create', Lesson::class);

        abort_if(! $course->isManagedBy(auth()->user()), 403);
        abort_if($module->course_id !== $course->id, 404);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'objectives' => 'nullable|string',
            'content' => 'nullable|string',
            'duration_minutes' => 'nullable|integer|min:0',
            'position' => 'nullable|integer',
            'lesson_type' => 'required|string|in:text,video,audio,pdf,document,presentation,external',
            'external_url' => 'nullable|url|required_if:lesson_type,external',
            'is_required' => 'boolean',
            'availability_from' => 'nullable|date',
            'availability_until' => 'nullable|date|after:availability_from',
            'status' => 'required|string|in:draft,published,archived',
            'cr_require_all_materials' => 'nullable|boolean',
            'cr_min_minutes' => 'nullable|integer|min:0|max:600',
            'cr_require_content_view' => 'nullable|boolean',
            'materials' => 'nullable|array',
            'materials.*' => 'file|max:'.config('lms.uploads.lesson_material')
        ]);

        $validated['module_id'] = $module->id;
        $validated['created_by'] = auth()->id();
        $validated['position'] = $validated['position'] ?? Lesson::where('module_id', $module->id)->max('position') + 1;
        $validated['is_required'] = $validated['is_required'] ?? false;

        $validated['completion_rules'] = $this->normalizeCompletionRules($request);

        $lesson = Lesson::create($validated);

        if ($lesson->status === Lesson::STATUS_PUBLISHED) {
            app(\App\Services\NotificationService::class)->sendLessonPublishedNotification($lesson);
        }

        // Handle file uploads for lesson materials
        if ($request->hasFile('materials')) {
            $fileUploadService = new FileUploadService();

            foreach ($request->file('materials') as $index => $file) {
                // Private disk: the public disk hands the bytes to anyone
                // with the URL, bypassing enrollment checks. New material is
                // served through the authorized files.serve/download routes;
                // rows already stored on 'public' keep working untouched.
                $mediaFile = $fileUploadService->uploadFile($file, 'lesson_materials', [
                    'disk' => 'local',
                    'uploadable_type' => Lesson::class,
                    'uploadable_id' => $lesson->id,
                ]);

                LessonMaterial::create([
                    'lesson_id' => $lesson->id,
                    'media_file_id' => $mediaFile->id,
                    'title' => $file->getClientOriginalName(),
                    'description' => null,
                    'position' => $index + 1,
                    'is_required' => false,
                ]);
            }
        }

        return redirect()->route('instructor.courses.modules.lessons.index', [$course, $module])
            ->with('success', 'Lesson created successfully.');
    }

    public function show(Course $course, Module $module, Lesson $lesson): View
    {
        $this->authorize('view', $lesson);

        abort_if(! $course->isManagedBy(auth()->user()), 403);
        abort_if($module->course_id !== $course->id, 404);
        // Lesson is already scoped to the module via route binding

        $lesson->load('module', 'materials');

        return view('instructor.courses.modules.lessons.show', compact('course', 'module', 'lesson'));
    }

    public function edit(Course $course, Module $module, Lesson $lesson): View
    {
        $this->authorize('update', $lesson);

        abort_if(! $course->isManagedBy(auth()->user()), 403);
        abort_if($module->course_id !== $course->id, 404);
        // Lesson is already scoped to the module via route binding

        $lessonTypes = [
            Lesson::TYPE_TEXT => 'Text',
            Lesson::TYPE_VIDEO => 'Video',
            Lesson::TYPE_AUDIO => 'Audio',
            Lesson::TYPE_PDF => 'PDF',
            Lesson::TYPE_DOCUMENT => 'Document',
            Lesson::TYPE_PRESENTATION => 'Presentation',
            Lesson::TYPE_EXTERNAL => 'External',
        ];

        $lesson->load('materials');

        return view('instructor.courses.modules.lessons.edit', compact('course', 'module', 'lesson', 'lessonTypes'));
    }

    public function update(Request $request, Course $course, Module $module, Lesson $lesson): RedirectResponse
    {
        $this->authorize('update', $lesson);

        abort_if(! $course->isManagedBy(auth()->user()), 403);
        abort_if($module->course_id !== $course->id, 404);
        // Lesson is already scoped to the module via route binding

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'objectives' => 'nullable|string',
            'content' => 'nullable|string',
            'duration_minutes' => 'nullable|integer|min:0',
            'position' => 'nullable|integer',
            'lesson_type' => 'required|string|in:text,video,audio,pdf,document,presentation,external',
            'external_url' => 'nullable|url|required_if:lesson_type,external',
            'is_required' => 'boolean',
            'availability_from' => 'nullable|date',
            'availability_until' => 'nullable|date|after:availability_from',
            'status' => 'required|string|in:draft,published,archived',
            'cr_require_all_materials' => 'nullable|boolean',
            'cr_min_minutes' => 'nullable|integer|min:0|max:600',
            'cr_require_content_view' => 'nullable|boolean',
            'materials' => 'nullable|array',
            'materials.*' => 'file|max:'.config('lms.uploads.lesson_material')
        ]);

        $validated['is_required'] = $validated['is_required'] ?? false;

        $validated['completion_rules'] = $this->normalizeCompletionRules($request);

        $wasPublished = $lesson->status === Lesson::STATUS_PUBLISHED;
        $lesson->update($validated);

        if (! $wasPublished && $lesson->status === Lesson::STATUS_PUBLISHED) {
            app(\App\Services\NotificationService::class)->sendLessonPublishedNotification($lesson);
        }

        // Handle new file uploads for lesson materials
        if ($request->hasFile('materials')) {
            $fileUploadService = new FileUploadService();
            $maxPosition = LessonMaterial::where('lesson_id', $lesson->id)->max('position') ?? 0;

            foreach ($request->file('materials') as $index => $file) {
                // Private disk: the public disk hands the bytes to anyone
                // with the URL, bypassing enrollment checks. New material is
                // served through the authorized files.serve/download routes;
                // rows already stored on 'public' keep working untouched.
                $mediaFile = $fileUploadService->uploadFile($file, 'lesson_materials', [
                    'disk' => 'local',
                    'uploadable_type' => Lesson::class,
                    'uploadable_id' => $lesson->id,
                ]);

                LessonMaterial::create([
                    'lesson_id' => $lesson->id,
                    'media_file_id' => $mediaFile->id,
                    'title' => $file->getClientOriginalName(),
                    'description' => null,
                    'position' => $maxPosition + $index + 1,
                    'is_required' => false,
                ]);
            }
        }

        return redirect()->route('instructor.courses.modules.lessons.index', [$course, $module])
            ->with('success', 'Lesson updated successfully.');
    }

    public function destroy(Course $course, Module $module, Lesson $lesson): RedirectResponse
    {
        $this->authorize('delete', $lesson);

        abort_if(! $course->isManagedBy(auth()->user()), 403);
        abort_if($module->course_id !== $course->id, 404);
        // Lesson is already scoped to the module via route binding

        $lesson->delete();

        return redirect()->route('instructor.courses.modules.lessons.index', [$course, $module])
            ->with('success', 'Lesson deleted successfully.');
    }

    public function reorder(Request $request, Course $course, Module $module): RedirectResponse
    {
        $this->authorize('update', Lesson::class);

        abort_if(! $course->isManagedBy(auth()->user()), 403);
        abort_if($module->course_id !== $course->id, 404);

        $validated = $request->validate([
            'order' => 'required|array',
            'order.*' => 'integer|exists:lessons,id',
        ]);

        foreach ($validated['order'] as $position => $lessonId) {
            Lesson::where('id', $lessonId)
                ->where('module_id', $module->id)
                ->update(['position' => $position + 1]);
        }

        return redirect()->route('instructor.courses.modules.lessons.index', [$course, $module])
            ->with('success', 'Lessons reordered successfully.');
    }

    public function materials(Course $course, Module $module, Lesson $lesson): View
    {
        $this->authorize('view', $lesson);

        abort_if(! $course->isManagedBy(auth()->user()), 403);
        abort_if($module->course_id !== $course->id, 404);
        abort_if($lesson->module_id !== $module->id, 404);

        $lesson->load('lessonMaterials.mediaFile');

        return view('instructor.courses.modules.lessons.materials', compact('course', 'module', 'lesson'));
    }

    public function uploadMaterialFile(Request $request, Course $course, Module $module, Lesson $lesson)
    {
        try {
            $this->authorize('update', $lesson);

            abort_if(! $course->isManagedBy(auth()->user()), 403);
            abort_if($module->course_id !== $course->id, 404);
            abort_if($lesson->module_id !== $module->id, 404);

            $request->validate([
                'files' => 'required|array',
                'files.*' => 'file|max:'.config('lms.uploads.lesson_material'),
                'title' => 'nullable|string|max:255',
                'description' => 'nullable|string',
                'is_required' => 'boolean',
            ]);

            $fileUploadService = new FileUploadService();
            $uploadedMaterials = [];
            $maxPosition = LessonMaterial::where('lesson_id', $lesson->id)->max('position') ?? 0;

            foreach ($request->file('files') as $index => $file) {
                // Private disk: the public disk hands the bytes to anyone
                // with the URL, bypassing enrollment checks. New material is
                // served through the authorized files.serve/download routes;
                // rows already stored on 'public' keep working untouched.
                $mediaFile = $fileUploadService->uploadFile($file, 'lesson_materials', [
                    'disk' => 'local',
                    'uploadable_type' => Lesson::class,
                    'uploadable_id' => $lesson->id,
                ]);

                $material = LessonMaterial::create([
                    'lesson_id' => $lesson->id,
                    'media_file_id' => $mediaFile->id,
                    'title' => $request->input('title', $file->getClientOriginalName()),
                    'description' => $request->input('description'),
                    'position' => $maxPosition + $index + 1,
                    'is_required' => $request->boolean('is_required', false),
                ]);

                $uploadedMaterials[] = [
                    'id' => $material->id,
                    'title' => $material->title,
                    'description' => $material->description,
                    'media_file_id' => $mediaFile->id,
                    'file_name' => $mediaFile->file_name,
                    'file_size' => $mediaFile->size,
                    'extension' => $mediaFile->extension,
                    'url' => $mediaFile->url,
                    'is_required' => $material->is_required,
                ];
            }

            return response()->json([
                'success' => true,
                'data' => $uploadedMaterials
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            \Log::error('File upload error: ' . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    public function addMaterial(Request $request, Course $course, Module $module, Lesson $lesson): RedirectResponse
    {
        $this->authorize('update', $lesson);

        abort_if(! $course->isManagedBy(auth()->user()), 403);
        abort_if($module->course_id !== $course->id, 404);
        abort_if($lesson->module_id !== $module->id, 404);

        $validated = $request->validate([
            'media_file_id' => 'required|exists:media_files,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'position' => 'nullable|integer|min:1',
            'is_required' => 'boolean',
            'access_until' => 'nullable|date',
        ]);

        $validated['lesson_id'] = $lesson->id;
        $validated['position'] = $validated['position'] ?? LessonMaterial::where('lesson_id', $lesson->id)->max('position') + 1;
        $validated['is_required'] = $validated['is_required'] ?? false;

        LessonMaterial::create($validated);

        return redirect()->route('instructor.courses.modules.lessons.materials', [$course, $module, $lesson])
            ->with('success', 'Material added successfully.');
    }

    public function updateMaterial(Request $request, Course $course, Module $module, Lesson $lesson, LessonMaterial $material): \Illuminate\Http\JsonResponse
    {
        $this->authorize('update', $lesson);

        abort_if(! $course->isManagedBy(auth()->user()), 403);
        abort_if($module->course_id !== $course->id, 404);
        abort_if($lesson->module_id !== $module->id, 404);
        abort_if($material->lesson_id !== $lesson->id, 404);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'position' => 'nullable|integer|min:1',
            'is_required' => 'boolean',
            'access_until' => 'nullable|date',
        ]);

        $validated['is_required'] = $validated['is_required'] ?? false;

        $material->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Material updated successfully.',
            'data' => $material->load('mediaFile')
        ]);
    }

    public function deleteMaterial(Course $course, Module $module, Lesson $lesson, LessonMaterial $material): RedirectResponse
    {
        $this->authorize('update', $lesson);

        abort_if(! $course->isManagedBy(auth()->user()), 403);
        abort_if($module->course_id !== $course->id, 404);
        abort_if($lesson->module_id !== $module->id, 404);
        abort_if($material->lesson_id !== $lesson->id, 404);

        $material->delete();

        return redirect()->route('instructor.courses.modules.lessons.materials', [$course, $module, $lesson])
            ->with('success', 'Material deleted successfully.');
    }

    public function setAllMaterialsRequired(Course $course, Module $module, Lesson $lesson): RedirectResponse
    {
        $this->authorize('update', $lesson);

        abort_if(! $course->isManagedBy(auth()->user()), 403);
        abort_if($module->course_id !== $course->id, 404);
        abort_if($lesson->module_id !== $module->id, 404);

        LessonMaterial::where('lesson_id', $lesson->id)->update(['is_required' => true]);

        return redirect()->route('instructor.courses.modules.lessons.materials', [$course, $module, $lesson])
            ->with('success', 'All materials set as required.');
    }

    public function setAllMaterialsOptional(Course $course, Module $module, Lesson $lesson): RedirectResponse
    {
        $this->authorize('update', $lesson);

        abort_if(! $course->isManagedBy(auth()->user()), 403);
        abort_if($module->course_id !== $course->id, 404);
        abort_if($lesson->module_id !== $module->id, 404);

        LessonMaterial::where('lesson_id', $lesson->id)->update(['is_required' => false]);

        return redirect()->route('instructor.courses.modules.lessons.materials', [$course, $module, $lesson])
            ->with('success', 'All materials set as optional.');
    }

    /**
     * Normalize the completion-rules form fields into the JSON payload stored
     * on the lesson. Empty rulesets are stored as null so the field stays
     * clean for lessons without requirements.
     */
    private function normalizeCompletionRules(Request $request): ?array
    {
        $rules = [];

        if ($request->boolean('cr_require_all_materials')) {
            $rules['require_all_materials'] = true;
        }

        $minMinutes = (int) $request->input('cr_min_minutes', 0);
        if ($minMinutes > 0) {
            $rules['min_minutes'] = min(600, $minMinutes);
        }

        if ($request->boolean('cr_require_content_view')) {
            $rules['require_content_view'] = true;
        }

        return $rules === [] ? null : $rules;
    }
}
