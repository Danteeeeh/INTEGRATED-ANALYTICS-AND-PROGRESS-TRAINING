<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HomeBasedSubmission extends Model
{
    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_EVALUATED = 'evaluated';

    public const STATUS_RETURNED = 'returned';

    protected $fillable = [
        'grade_item_id', 'student_id', 'attempt', 'submitted_at', 'content',
        'attachments', 'status', 'score', 'feedback', 'evaluated_by', 'evaluated_at',
    ];

    protected function casts(): array
    {
        return [
            'attempt' => 'integer',
            'submitted_at' => 'datetime',
            'attachments' => 'array',
            'score' => 'float',
            'evaluated_at' => 'datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(GradeItem::class, 'grade_item_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluated_by');
    }
}
