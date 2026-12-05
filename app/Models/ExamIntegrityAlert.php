<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamIntegrityAlert extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_REVIEWING = 'reviewing';

    public const STATUS_RESOLVED = 'resolved';

    public const STATUS_DISMISSED = 'dismissed';

    public const STATUSES = [
        self::STATUS_OPEN => 'Open',
        self::STATUS_REVIEWING => 'Reviewing',
        self::STATUS_RESOLVED => 'Resolved',
        self::STATUS_DISMISSED => 'Dismissed',
    ];

    protected $fillable = [
        'exam_monitoring_session_id',
        'exam_id',
        'student_id',
        'rule_id',
        'event_type',
        'action',
        'risk_points',
        'risk_score_after',
        'explanation',
        'status',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'risk_points' => 'integer',
            'risk_score_after' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ExamMonitoringSession::class, 'exam_monitoring_session_id');
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(ExamIntegrityRule::class, 'rule_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ExamInvestigationNote::class, 'exam_integrity_alert_id');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function severityLabel(): string
    {
        return match (true) {
            $this->risk_points >= 30 => 'High',
            $this->risk_points >= 15 => 'Medium',
            default => 'Low',
        };
    }
}
