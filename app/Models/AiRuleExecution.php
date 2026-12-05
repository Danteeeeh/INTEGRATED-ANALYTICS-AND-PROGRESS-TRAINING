<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiRuleExecution extends Model
{
    protected $fillable = [
        'triggered_by',
        'student_id',
        'scope',
        'status',
        'rules_evaluated',
        'rules_matched',
        'students_evaluated',
        'duration_ms',
        'summary',
        'error_message',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'summary' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'rules_evaluated' => 'integer',
            'rules_matched' => 'integer',
            'students_evaluated' => 'integer',
            'duration_ms' => 'integer',
        ];
    }

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function results(): HasMany
    {
        return $this->hasMany(AiRuleEvaluationResult::class, 'execution_id')->orderBy('id');
    }

    public function matchedResults(): HasMany
    {
        return $this->results()->where('matched', true);
    }
}
