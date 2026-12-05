<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GradeSheet extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_ASSESSMENT_IN_PROGRESS = 'assessment_in_progress';

    public const STATUS_COMPUTED = 'computed';

    public const STATUS_SUBMITTED_FOR_REVIEW = 'submitted_for_review';

    public const STATUS_UNDER_ACADEMIC_REVIEW = 'under_academic_review';

    public const STATUS_RETURNED_FOR_CORRECTION = 'returned_for_correction';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_LOCKED = 'locked';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_ASSESSMENT_IN_PROGRESS,
        self::STATUS_COMPUTED,
        self::STATUS_SUBMITTED_FOR_REVIEW,
        self::STATUS_UNDER_ACADEMIC_REVIEW,
        self::STATUS_RETURNED_FOR_CORRECTION,
        self::STATUS_APPROVED,
        self::STATUS_PUBLISHED,
        self::STATUS_LOCKED,
    ];

    public const LABELS = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_ASSESSMENT_IN_PROGRESS => 'Assessment In Progress',
        self::STATUS_COMPUTED => 'Computed',
        self::STATUS_SUBMITTED_FOR_REVIEW => 'Submitted for Review',
        self::STATUS_UNDER_ACADEMIC_REVIEW => 'Under Academic Review',
        self::STATUS_RETURNED_FOR_CORRECTION => 'Returned for Correction',
        self::STATUS_APPROVED => 'Approved',
        self::STATUS_PUBLISHED => 'Published',
        self::STATUS_LOCKED => 'Locked',
    ];

    /**
     * Authorized transitions. A teacher may only reach COMPUTED and
     * SUBMITTED_FOR_REVIEW; every academic decision belongs to AA.
     */
    public const TRANSITIONS = [
        self::STATUS_DRAFT => [self::STATUS_ASSESSMENT_IN_PROGRESS, self::STATUS_COMPUTED],
        self::STATUS_ASSESSMENT_IN_PROGRESS => [self::STATUS_COMPUTED],
        self::STATUS_COMPUTED => [self::STATUS_SUBMITTED_FOR_REVIEW, self::STATUS_ASSESSMENT_IN_PROGRESS],
        self::STATUS_SUBMITTED_FOR_REVIEW => [self::STATUS_UNDER_ACADEMIC_REVIEW],
        self::STATUS_UNDER_ACADEMIC_REVIEW => [
            self::STATUS_APPROVED,
            self::STATUS_RETURNED_FOR_CORRECTION,
        ],
        self::STATUS_RETURNED_FOR_CORRECTION => [
            self::STATUS_ASSESSMENT_IN_PROGRESS,
            self::STATUS_COMPUTED,
            self::STATUS_SUBMITTED_FOR_REVIEW,
        ],
        self::STATUS_APPROVED => [self::STATUS_PUBLISHED, self::STATUS_RETURNED_FOR_CORRECTION],
        self::STATUS_PUBLISHED => [self::STATUS_LOCKED],
        self::STATUS_LOCKED => [],
    ];

    protected $fillable = [
        'class_id', 'academic_period_id', 'grading_scheme_id', 'instructor_id', 'status',
        'computed_at', 'submitted_at', 'submitted_by',
        'review_started_at', 'review_started_by',
        'approved_at', 'approved_by', 'returned_at', 'returned_by',
        'published_at', 'published_by', 'locked_at', 'locked_by',
        'review_notes', 'total_students', 'graded_students', 'incomplete_students',
        'average_grade', 'revision',
    ];

    protected function casts(): array
    {
        return [
            'computed_at' => 'datetime',
            'submitted_at' => 'datetime',
            'review_started_at' => 'datetime',
            'approved_at' => 'datetime',
            'returned_at' => 'datetime',
            'published_at' => 'datetime',
            'locked_at' => 'datetime',
            'average_grade' => 'decimal:2',
            'total_students' => 'integer',
            'graded_students' => 'integer',
            'incomplete_students' => 'integer',
            'revision' => 'integer',
        ];
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(ClassModel::class, 'class_id');
    }

    public function academicPeriod(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class);
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(GradingScheme::class, 'grading_scheme_id');
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    public function records(): HasMany
    {
        return $this->hasMany(StudentGradeRecord::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(GradeSheetEvent::class);
    }

    public function statusLabel(): string
    {
        return self::LABELS[$this->status] ?? ucfirst(str_replace('_', ' ', $this->status));
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }

    public function isPublished(): bool
    {
        return in_array($this->status, [self::STATUS_PUBLISHED, self::STATUS_LOCKED], true);
    }

    public function isLocked(): bool
    {
        return $this->status === self::STATUS_LOCKED;
    }

    /**
     * A teacher may change assessments/scores only before review starts.
     * Once AA starts reviewing, the snapshot is frozen.
     */
    public function teacherCanEdit(): bool
    {
        return in_array($this->status, [
            self::STATUS_DRAFT,
            self::STATUS_ASSESSMENT_IN_PROGRESS,
            self::STATUS_COMPUTED,
            self::STATUS_RETURNED_FOR_CORRECTION,
        ], true);
    }

    /** AA may act only while the sheet is in the academic workflow. */
    public function aaCanReview(): bool
    {
        return in_array($this->status, [
            self::STATUS_SUBMITTED_FOR_REVIEW,
            self::STATUS_UNDER_ACADEMIC_REVIEW,
            self::STATUS_APPROVED,
            self::STATUS_PUBLISHED,
        ], true);
    }
}
