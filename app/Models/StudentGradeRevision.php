<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentGradeRevision extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'student_grade_record_id', 'revision', 'previous_values', 'new_values',
        'changed_by', 'reason', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'previous_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
            'revision' => 'integer',
        ];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(StudentGradeRecord::class, 'student_grade_record_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
