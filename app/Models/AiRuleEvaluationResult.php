<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiRuleEvaluationResult extends Model
{
    protected $fillable = [
        'execution_id',
        'rule_id',
        'student_id',
        'matched',
        'applied',
        'outcome_label',
        'explanation',
        'condition_results',
        'context',
        'duration_ms',
    ];

    protected function casts(): array
    {
        return [
            'matched' => 'boolean',
            'applied' => 'boolean',
            'condition_results' => 'array',
            'context' => 'array',
            'duration_ms' => 'integer',
        ];
    }

    public function execution(): BelongsTo
    {
        return $this->belongsTo(AiRuleExecution::class, 'execution_id');
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(AiRule::class, 'rule_id')->withTrashed();
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }
}
