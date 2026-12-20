<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CurriculumGradingTemplate extends Model
{
    use HasFactory;

    public const TYPE_MAJOR = 'major';

    public const TYPE_MINOR = 'minor';

    public const SUBJECT_TYPES = [
        self::TYPE_MAJOR,
        self::TYPE_MINOR,
    ];

    protected $fillable = [
        'subject_type',
        'course_id',
        'academic_period_id',
        'ww_weight',
        'pt_weight',
        'qa_weight',
        'source_system',
        'external_id',
        'version',
        'is_active',
        'is_locked',
        'notes',
        'synced_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'ww_weight' => 'float',
            'pt_weight' => 'float',
            'qa_weight' => 'float',
            'is_active' => 'boolean',
            'is_locked' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function academicPeriod(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function gradingSchemes(): HasMany
    {
        return $this->hasMany(GradingScheme::class, 'curriculum_template_id');
    }

    public function isValid(): bool
    {
        $total = round((float) $this->ww_weight + (float) $this->pt_weight + (float) $this->qa_weight, 2);

        return abs($total - 100.0) < 0.001;
    }

    /**
     * Resolve the best matching active Curriculum template for a course & period.
     *
     * Priority:
     *   1. Course-specific template matching period (or global period = null)
     *   2. Subject-type template (`major` / `minor`) matching period (or null)
     */
    public static function resolveForCourse(?Course $course, ?int $academicPeriodId = null): ?self
    {
        if (! $course) {
            return null;
        }

        // 1. Course-specific override
        $courseTemplate = static::query()
            ->where('is_active', true)
            ->where('course_id', $course->id)
            ->where(function ($q) use ($academicPeriodId) {
                if ($academicPeriodId !== null) {
                    $q->where('academic_period_id', $academicPeriodId)
                        ->orWhereNull('academic_period_id');
                } else {
                    $q->whereNull('academic_period_id');
                }
            })
            ->orderByRaw('CASE WHEN academic_period_id IS NOT NULL THEN 0 ELSE 1 END')
            ->latest('id')
            ->first();

        if ($courseTemplate && $courseTemplate->isValid()) {
            return $courseTemplate;
        }

        // 2. Subject-type default (major / minor)
        $subjectType = strtolower(trim((string) ($course->subject_type ?? '')));
        if (! in_array($subjectType, self::SUBJECT_TYPES, true)) {
            return null;
        }

        $typeTemplate = static::query()
            ->where('is_active', true)
            ->whereNull('course_id')
            ->where('subject_type', $subjectType)
            ->where(function ($q) use ($academicPeriodId) {
                if ($academicPeriodId !== null) {
                    $q->where('academic_period_id', $academicPeriodId)
                        ->orWhereNull('academic_period_id');
                } else {
                    $q->whereNull('academic_period_id');
                }
            })
            ->orderByRaw('CASE WHEN academic_period_id IS NOT NULL THEN 0 ELSE 1 END')
            ->latest('id')
            ->first();

        return ($typeTemplate && $typeTemplate->isValid()) ? $typeTemplate : null;
    }
}
