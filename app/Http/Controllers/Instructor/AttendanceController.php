<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\ClassModel;
use App\Models\LearningSession;
use App\Services\LearningSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    public function __construct(private LearningSessionService $sessions)
    {
    }

    public function index(Request $request, ClassModel $class): View
    {
        $this->authorize('viewAny', AttendanceRecord::class);

        abort_if($class->instructor_id !== auth()->id(), 403);

        $query = AttendanceRecord::where('class_id', $class->id)
            ->with(['class', 'student', 'virtualClass']);

        if ($request->filled('week_number')) {
            $query->where('week_number', $request->week_number);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('attendance_date')) {
            $query->whereDate('attendance_date', $request->attendance_date);
        }

        $attendanceRecords = $query->orderBy('attendance_date', 'desc')
            ->paginate(10);

        return view('instructor.attendance.index', compact('class', 'attendanceRecords'));
    }

    public function create(ClassModel $class): View
    {
        $this->authorize('create', AttendanceRecord::class);

        abort_if($class->instructor_id !== auth()->id(), 403);

        $class->load('enrollments.student');
        $students = $class->enrollments()->where('status', 'active')->with('student')->get();
        $statusOptions = [
            AttendanceRecord::STATUS_PRESENT => 'Present',
            AttendanceRecord::STATUS_LATE => 'Late',
            AttendanceRecord::STATUS_ABSENT => 'Absent',
            AttendanceRecord::STATUS_EXCUSED => 'Excused',
        ];

        return view('instructor.attendance.create', compact('class', 'students', 'statusOptions'));
    }

    public function store(Request $request, ClassModel $class): RedirectResponse
    {
        $this->authorize('create', AttendanceRecord::class);

        abort_if($class->instructor_id !== auth()->id(), 403);

        $validated = $request->validate([
            'attendance_date' => 'required|date',
            'week_number' => 'nullable|integer|min:1',
            'session_title' => 'nullable|string|max:255',
            'modality' => 'nullable|in:f2f,online',
            'virtual_class_id' => 'nullable|exists:virtual_classes,id',
            'records' => 'required|array',
            'records.*.student_id' => 'required|exists:users,id',
            'records.*.status' => 'required|string|in:present,late,absent,excused',
            'records.*.notes' => 'nullable|string',
        ]);

        $this->sessions->recordAttendance(
            $class,
            $validated['attendance_date'],
            $validated['week_number'] ?? null,
            $validated['session_title'] ?? null,
            $validated['modality'] ?? LearningSession::MODALITY_F2F,
            $validated['records'],
            auth()->id(),
            $validated['virtual_class_id'] ?? null,
        );

        return redirect()->route('instructor.classes.attendance.index', $class)
            ->with('success', 'Attendance recorded successfully.');
    }

    public function show(ClassModel $class, AttendanceRecord $attendance): View
    {
        $this->authorize('view', $attendance);

        abort_if($class->instructor_id !== auth()->id(), 403);
        abort_if($attendance->class_id !== $class->id, 404);

        $attendance->load(['class', 'student', 'virtualClass', 'recordedBy']);

        $allRecords = AttendanceRecord::where('class_id', $class->id)
            ->where('attendance_date', $attendance->attendance_date)
            ->where('session_title', $attendance->session_title)
            ->with('student')
            ->get();

        return view('instructor.attendance.show', compact('class', 'attendance', 'allRecords'));
    }

    public function edit(ClassModel $class, AttendanceRecord $attendance): View
    {
        $this->authorize('update', $attendance);

        abort_if($class->instructor_id !== auth()->id(), 403);
        abort_if($attendance->class_id !== $class->id, 404);

        $class->load('enrollments.student');
        $students = $class->enrollments()->where('status', 'active')->with('student')->get();
        $statusOptions = [
            AttendanceRecord::STATUS_PRESENT => 'Present',
            AttendanceRecord::STATUS_LATE => 'Late',
            AttendanceRecord::STATUS_ABSENT => 'Absent',
            AttendanceRecord::STATUS_EXCUSED => 'Excused',
        ];

        $attendance->load('student');

        $sessionRecords = AttendanceRecord::where('class_id', $class->id)
            ->where('attendance_date', $attendance->attendance_date)
            ->where('session_title', $attendance->session_title)
            ->with('student')
            ->get();

        return view('instructor.attendance.edit', compact('class', 'attendance', 'students', 'statusOptions', 'sessionRecords'));
    }

    public function update(Request $request, ClassModel $class, AttendanceRecord $attendance): RedirectResponse
    {
        $this->authorize('update', $attendance);

        abort_if($class->instructor_id !== auth()->id(), 403);
        abort_if($attendance->class_id !== $class->id, 404);

        $validated = $request->validate([
            'attendance_date' => 'required|date',
            'week_number' => 'nullable|integer|min:1',
            'session_title' => 'nullable|string|max:255',
            'modality' => 'nullable|in:f2f,online',
            'virtual_class_id' => 'nullable|exists:virtual_classes,id',
            'student_id' => 'nullable|exists:users,id',
            'status' => 'nullable|in:present,late,absent,excused',
            'notes' => 'nullable|string',
            'records' => 'nullable|array',
            'records.*.id' => 'nullable|exists:attendance_records,id',
            'records.*.student_id' => 'required|exists:users,id',
            'records.*.status' => 'required|string|in:present,late,absent,excused',
            'records.*.notes' => 'nullable|string',
        ]);

        $previousSessionId = $attendance->learning_session_id;
        $modality = $validated['modality'] ?? $attendance->modality ?? LearningSession::MODALITY_F2F;

        if (! empty($validated['records'])) {
            foreach ($validated['records'] as $record) {
                $model = isset($record['id'])
                    ? AttendanceRecord::where('id', $record['id'])->where('class_id', $class->id)->first()
                    : null;

                if ($model) {
                    $model->update([
                        'attendance_date' => $validated['attendance_date'],
                        'week_number' => $validated['week_number'] ?? null,
                        'session_title' => $validated['session_title'] ?? null,
                        'modality' => $modality,
                        'status' => $record['status'],
                        'notes' => $record['notes'] ?? null,
                    ]);
                } else {
                    $model = AttendanceRecord::create([
                        'class_id' => $class->id,
                        'virtual_class_id' => $validated['virtual_class_id'] ?? null,
                        'attendance_date' => $validated['attendance_date'],
                        'week_number' => $validated['week_number'] ?? null,
                        'session_title' => $validated['session_title'] ?? null,
                        'modality' => $modality,
                        'student_id' => $record['student_id'],
                        'status' => $record['status'],
                        'notes' => $record['notes'] ?? null,
                        'recorded_by' => auth()->id(),
                    ]);
                }

                $this->sessions->attachRecord($model->fresh(), $modality, $validated['virtual_class_id'] ?? null);
            }
        } else {
            $attendance->update([
                'attendance_date' => $validated['attendance_date'],
                'week_number' => $validated['week_number'] ?? null,
                'session_title' => $validated['session_title'] ?? null,
                'modality' => $modality,
                'status' => $validated['status'] ?? $attendance->status,
                'notes' => $validated['notes'] ?? $attendance->notes,
            ]);

            $this->sessions->attachRecord($attendance->fresh(), $modality, $validated['virtual_class_id'] ?? null);
        }

        if ($previousSessionId) {
            $previous = LearningSession::find($previousSessionId);
            if ($previous) {
                $this->sessions->pruneIfEmpty($previous);
            }
        }

        return redirect()->route('instructor.classes.attendance.index', $class)
            ->with('success', 'Attendance updated successfully.');
    }
}
