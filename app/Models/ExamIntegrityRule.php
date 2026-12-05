<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamIntegrityRule extends Model
{
    public const EVENT_TYPES = [
        'tab_switch' => 'Tab switches in the session',
        'copy_paste' => 'Clipboard events in the session',
        'session_attempt' => 'Attempt number for the exam',
        'suspicious_events' => 'Suspicious events in the window',
        'rapid_submission' => 'Percent of exam time used before submitting',
    ];

    public const COMPARISONS = [
        'gte' => 'Greater than or equal to',
        'lte' => 'Less than or equal to',
    ];

    public const COMPARISON_SYMBOLS = [
        'gte' => '≥',
        'lte' => '≤',
    ];

    public const ACTIONS = [
        'flag_review' => 'Flag the session for review',
        'record_suspicious' => 'Record a suspicious activity alert',
        'increase_risk' => 'Increase the risk score only',
    ];

    protected $fillable = [
        'code',
        'name',
        'description',
        'event_type',
        'comparison',
        'threshold',
        'window_minutes',
        'risk_points',
        'action',
        'priority',
        'enabled',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'threshold' => 'integer',
            'window_minutes' => 'integer',
            'risk_points' => 'integer',
            'priority' => 'integer',
            'enabled' => 'boolean',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(ExamIntegrityAlert::class, 'rule_id');
    }

    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('enabled', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderByDesc('priority')->orderBy('id');
    }

    public function eventTypeLabel(): string
    {
        return self::EVENT_TYPES[$this->event_type] ?? ucfirst(str_replace('_', ' ', (string) $this->event_type));
    }

    public function comparisonLabel(): string
    {
        $symbol = self::COMPARISON_SYMBOLS[$this->comparison] ?? $this->comparison;

        return trim($symbol.' '.$this->threshold);
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? ucfirst(str_replace('_', ' ', (string) $this->action));
    }
}
