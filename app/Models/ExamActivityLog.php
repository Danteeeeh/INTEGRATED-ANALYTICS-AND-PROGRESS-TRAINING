<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamActivityLog extends Model
{
    /**
     * Only event names are stored. A copy/paste event never carries the copied
     * text; metadata is limited to the allowlist in ExamIntegrityService.
     */
    public const EVENT_LABELS = [
        'tab_switch' => 'Tab hidden / switched',
        'focus_lost' => 'Window focus lost',
        'focus_regained' => 'Window focus regained',
        'copy_paste' => 'Clipboard activity',
        'page_navigation' => 'Exam page navigation',
        'attempt_started' => 'Exam session started',
        'submission' => 'Exam submitted',
    ];

    public const SESSION_EVENTS = [
        'tab_switch',
        'focus_lost',
        'focus_regained',
        'copy_paste',
        'page_navigation',
    ];

    public const SUSPICIOUS_EVENTS = [
        'copy_paste',
        'page_navigation',
    ];

    protected $fillable = [
        'exam_monitoring_session_id',
        'exam_id',
        'student_id',
        'event_type',
        'occurred_at',
        'metadata',
        'is_suspicious',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'metadata' => 'array',
            'is_suspicious' => 'boolean',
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

    public function eventLabel(): string
    {
        return self::EVENT_LABELS[$this->event_type] ?? ucfirst(str_replace('_', ' ', (string) $this->event_type));
    }
}
