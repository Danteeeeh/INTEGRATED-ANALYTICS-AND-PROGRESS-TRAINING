<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentGradeRecord extends Model
{
    public const REMARKS_PASSED = 'passed';

    public const REMARKS_FAILED = 'failed';

    public const REMARKS_INCOMPLETE = 'incomplete';

    public const REMARKS_EXCUSED = 'excused';

    public const STATUS_COMPUTED = 'computed';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_LOCKED = 'locked';

    protected $fillable = [
        'grade_sheet_id', 'class_id', 'academic_period_id', 'student_id',
        'ww_percent', 'pt_percent', 'qa_percent', 'initial_grade', 'final_grade',
        'letter_grade', 'remarks', 'status', 'is_official', 'computed_at',
        'published_at', 'revision', 'calculation_payload',
    ];

    protected function casts(): array
    {
        return [
            'ww_percent' => 'float',
            'pt_percent' => 'float',
            'qa_percent' => 'float',
            'initial_grade' => 'float',
            'final_grade' => 'float',
            'is_official' => 'boolean',
            'computed_at' => 'datetime',
            'published_at' => 'datetime',
            'revision' => 'integer',
            'calculation_payload' => 'array',
        ];
    }

    public function sheet(): BelongsTo
    {
        return $this->belongsTo(GradeSheet::class, 'grade_sheet_id');
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(ClassModel::class, 'class_id');
    }

    public function academicPeriod(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(StudentGradeRevision::class)->orderByDesc('revision');
    }

    public function scopeOfficial($query)
    {
        return $query->where('is_official', true)->whereIn('status', [
            self::STATUS_PUBLISHED, self::STATUS_LOCKED,
        ]);
    }
}
