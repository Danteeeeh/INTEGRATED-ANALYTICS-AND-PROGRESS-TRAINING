<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamInvestigationNote extends Model
{
    protected $fillable = [
        'exam_monitoring_session_id',
        'exam_integrity_alert_id',
        'user_id',
        'note',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(ExamMonitoringSession::class, 'exam_monitoring_session_id');
    }

    public function alert(): BelongsTo
    {
        return $this->belongsTo(ExamIntegrityAlert::class, 'exam_integrity_alert_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
