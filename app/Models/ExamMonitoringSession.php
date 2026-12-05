<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamMonitoringSession extends Model
{
    public const REVIEW_OPEN = 'open';

    public const REVIEW_REVIEWING = 'reviewing';

    public const REVIEW_RESOLVED = 'resolved';

    public const REVIEW_DISMISSED = 'dismissed';

    public const REVIEW_STATUSES = [
        self::REVIEW_OPEN => 'Open',
        self::REVIEW_REVIEWING => 'Reviewing',
        self::REVIEW_RESOLVED => 'Resolved',
        self::REVIEW_DISMISSED => 'Dismissed',
    ];

    public const RISK_LEVELS = [
        'low' => 'Low',
        'medium' => 'Medium',
        'high' => 'High',
        'critical' => 'Critical',
    ];

    protected $fillable = [
        'exam_attempt_id',
        'exam_id',
        'student_id',
        'risk_score',
        'risk_level',
        'event_count',
        'suspicious_event_count',
        'flagged_for_review',
        'review_status',
        'reviewed_by',
        'reviewed_at',
        'last_event_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'risk_score' => 'integer',
            'event_count' => 'integer',
            'suspicious_event_count' => 'integer',
            'flagged_for_review' => 'boolean',
            'reviewed_at' => 'datetime',
            'last_event_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(ExamAttempt::class, 'exam_attempt_id');
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ExamActivityLog::class, 'exam_monitoring_session_id');
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(ExamIntegrityAlert::class, 'exam_monitoring_session_id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ExamInvestigationNote::class, 'exam_monitoring_session_id');
    }

    public function riskLevelLabel(): string
    {
        return self::RISK_LEVELS[$this->risk_level] ?? ucfirst((string) $this->risk_level);
    }

    public function reviewStatusLabel(): string
    {
        return self::REVIEW_STATUSES[$this->review_status] ?? ucfirst((string) $this->review_status);
    }
}
