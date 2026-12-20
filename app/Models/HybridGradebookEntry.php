<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HybridGradebookEntry extends Model
{
    use HasFactory;

    public const MODE_ONLINE = 'online';

    public const MODE_F2F = 'f2f';

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_LMS_AUTO = 'lms_auto';

    protected $fillable = [
        'class_id',
        'student_id',
        'term',
        'category',
        'component',
        'week_label',
        'delivery_mode',
        'score',
        'max_score',
        'source',
        'updated_by',
    ];

    protected $casts = [
        'score' => 'decimal:2',
        'max_score' => 'decimal:2',
    ];

    public function class(): BelongsTo
    {
        return $this->belongsTo(ClassModel::class, 'class_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
