<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class LearningSession extends Model
{
    use HasFactory, SoftDeletes;

    public const MODALITY_F2F = 'f2f';

    public const MODALITY_ONLINE = 'online';

    /** @var list<string> */
    public const MODALITIES = [self::MODALITY_F2F, self::MODALITY_ONLINE];

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const SOURCE_ATTENDANCE = 'attendance';

    public const SOURCE_VIRTUAL_CLASS = 'virtual_class';

    protected $fillable = [
        'class_id',
        'academic_period_id',
        'virtual_class_id',
        'title',
        'session_date',
        'start_time',
        'end_time',
        'modality',
        'status',
        'source',
        'dedupe_key',
        'created_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'session_date' => 'date',
        ];
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(ClassModel::class, 'class_id');
    }

    public function academicPeriod(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class);
    }

    public function virtualClass(): BelongsTo
    {
        return $this->belongsTo(VirtualClass::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_COMPLETED);
    }

    public function scopeForModality(Builder $query, string $modality): Builder
    {
        return $query->where('modality', $modality);
    }

    public function scopeBetweenDates(Builder $query, ?string $from, ?string $to): Builder
    {
        return $query
            ->when($from, fn (Builder $q) => $q->whereDate('session_date', '>=', $from))
            ->when($to, fn (Builder $q) => $q->whereDate('session_date', '<=', $to));
    }

    public function modalityLabel(): string
    {
        return $this->modality === self::MODALITY_ONLINE ? 'Online' : 'Face-to-Face';
    }
}
