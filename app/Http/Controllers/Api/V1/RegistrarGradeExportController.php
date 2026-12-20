<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GradeSubmission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Read-only Registrar grade handoff endpoint (Pull API).
 *
 * Exposes ONLY submitted grade extraction batches (never unsubmitted previews
 * or draft calculations). Accepts either:
 *   - Machine-to-machine `X-Registrar-Token` matching `REGISTRAR_EXPORT_TOKEN`
 *   - Authenticated Sanctum user with `admin` or `aa_staff` role
 */
class RegistrarGradeExportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeRegistrarAccess($request);

        $query = GradeSubmission::query()
            ->with(['class.course', 'instructor'])
            ->where('status', GradeSubmission::STATUS_SUBMITTED)
            ->orderBy('submitted_at', 'asc');

        if ($request->filled('export_status')) {
            $query->where('registrar_export_status', $request->string('export_status')->toString());
        }

        if ($request->filled('period')) {
            $query->where('period_label', $request->string('period')->toString());
        }

        if ($request->filled('class_code')) {
            $code = $request->string('class_code')->toString();
            $query->whereHas('class', fn ($q) => $q->where('code', $code));
        }

        $perPage = max(1, min(100, (int) $request->integer('per_page', 25)));
        $paginator = $query->paginate($perPage);

        $data = $paginator->getCollection()->map(function (GradeSubmission $submission) {
            return [
                'id' => $submission->id,
                'batch_code' => $submission->batch_code ?: sprintf('GRD-%d', $submission->id),
                'status' => $submission->status,
                'registrar_export_status' => $submission->registrar_export_status ?: GradeSubmission::EXPORT_PENDING,
                'registrar_exported_at' => $submission->registrar_exported_at?->toIso8601String(),
                'external_batch_ref' => $submission->external_batch_ref,
                'period_label' => $submission->period_label,
                'class_code' => $submission->class?->code,
                'course_code' => $submission->class?->course?->code,
                'course_title' => $submission->class?->course?->title,
                'subject_type' => $submission->class?->course?->subject_type,
                'instructor_name' => $submission->instructor?->full_name ?: $submission->instructor?->name,
                'instructor_email' => $submission->instructor?->email,
                'student_count' => $submission->student_count,
                'graded_count' => $submission->graded_count,
                'missing_count' => $submission->missing_count,
                'average_percent' => $submission->average_percent !== null ? (float) $submission->average_percent : null,
                'submitted_at' => $submission->submitted_at?->toIso8601String(),
                'rows' => is_array($submission->payload) ? $submission->payload : [],
            ];
        })->values();

        return response()->json([
            'data' => $data,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function acknowledge(Request $request, GradeSubmission $gradeSubmission): JsonResponse
    {
        $this->authorizeRegistrarAccess($request);

        abort_unless($gradeSubmission->status === GradeSubmission::STATUS_SUBMITTED, 422, 'Only submitted batches can be acknowledged.');

        $validated = $request->validate([
            'external_batch_ref' => ['nullable', 'string', 'max:120'],
            'export_status' => ['sometimes', 'string', 'in:exported,failed'],
        ]);

        $exportStatus = $validated['export_status'] ?? GradeSubmission::EXPORT_EXPORTED;

        $gradeSubmission->update([
            'registrar_export_status' => $exportStatus,
            'registrar_exported_at' => $exportStatus === GradeSubmission::EXPORT_EXPORTED ? now() : $gradeSubmission->registrar_exported_at,
            'external_batch_ref' => $validated['external_batch_ref'] ?? $gradeSubmission->external_batch_ref,
        ]);

        return response()->json([
            'id' => $gradeSubmission->id,
            'batch_code' => $gradeSubmission->batch_code ?: sprintf('GRD-%d', $gradeSubmission->id),
            'registrar_export_status' => $gradeSubmission->registrar_export_status,
            'registrar_exported_at' => $gradeSubmission->registrar_exported_at?->toIso8601String(),
            'external_batch_ref' => $gradeSubmission->external_batch_ref,
        ]);
    }

    private function authorizeRegistrarAccess(Request $request): void
    {
        $configuredToken = trim((string) config('curriculum_sync.registrar_export_token', ''));
        $providedToken = trim((string) $request->header('X-Registrar-Token', ''));

        if ($configuredToken !== '' && $providedToken !== '' && hash_equals($configuredToken, $providedToken)) {
            return;
        }

        $user = $request->user('sanctum') ?? $request->user();
        if ($user && ($user->isAdmin() || $user->isAaStaff())) {
            return;
        }

        abort(401, 'Unauthorized Registrar export access.');
    }
}
