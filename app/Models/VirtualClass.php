<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class VirtualClass extends Model
{
    use HasFactory, SoftDeletes;

    public const PROVIDER_ZOOM = 'zoom';

    public const PROVIDER_GOOGLE_MEET = 'google_meet';

    public const PROVIDER_MICROSOFT_TEAMS = 'microsoft_teams';

    public const PROVIDER_OTHER = 'other';

    /**
     * LMS-hosted video classroom provider. The LiveKit room name is assigned
     * only by the server when a virtual class is created or migrated.
     */
    public const PROVIDER_LIVEKIT = 'livekit';

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_ONGOING = 'ongoing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'course_id',
        'class_id',
        'instructor_id',
        'title',
        'description',
        'meeting_date',
        'start_time',
        'end_time',
        'meeting_provider',
        'meeting_url',
        'meeting_id',
        'meeting_password',
        'livekit_room_name',
        'reused_from_id',
        'recurrence',
        'status',
        'created_by',
    ];

    /**
     * The server-generated LiveKit room name must never leak into API/JSON
     * serialization — it is the room-access secret (master prompt §12).
     */
    protected $hidden = [
        'livekit_room_name',
    ];

    protected function casts(): array
    {
        return [
            'meeting_date' => 'date',
            'recurrence' => 'array',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(ClassModel::class, 'class_id');
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function attendees(): HasMany
    {
        return $this->hasMany(VirtualClassAttendee::class);
    }

    public function reusedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reused_from_id');
    }

    public function reusedSessions(): HasMany
    {
        return $this->hasMany(self::class, 'reused_from_id');
    }

    /**
     * Full start datetime, combining the `meeting_date` + `start_time` columns.
     */
    public function startsAt(): ?Carbon
    {
        if (! $this->meeting_date || ! $this->start_time) {
            return null;
        }

        return Carbon::parse($this->meeting_date->format('Y-m-d').' '.$this->start_time);
    }

    /**
     * Full end datetime, combining the `meeting_date` + `end_time` columns.
     */
    public function endsAt(): ?Carbon
    {
        if (! $this->meeting_date || ! $this->end_time) {
            return null;
        }

        $start = $this->startsAt();
        $end = Carbon::parse($this->meeting_date->format('Y-m-d').' '.$this->end_time);

        // An end clock earlier than the start clock is an overnight session
        // (11:00 PM – 1:00 AM). Without moving the end to the next day,
        // hasEnded() treats it as finished the moment it is created.
        if ($start && $end->lessThan($start)) {
            $end->addDay();
        }

        return $end;
    }

    /**
     * Human-readable span of the session.
     *
     * Lives here rather than in the views so the student, admin and instructor
     * pages cannot format the same session differently.
     */
    public function durationLabel(): string
    {
        $start = $this->startsAt();
        $end = $this->endsAt();

        if (! $start || ! $end) {
            return 'n/a';
        }

        $minutes = $start->diffInMinutes($end);

        return sprintf('%d hr %02d min', intdiv($minutes, 60), $minutes % 60);
    }

    /**
     * Human name for the meeting platform.
     *
     * Lives here rather than in a `@php` block inside the view. Blade compiles
     * `@php ... @endphp` by matching the first `@php` anywhere in the file to
     * the next `@endphp`, so an inline `@php(...)` earlier in the same view
     * swallowed the whole body and the page died on an undefined variable.
     * Keeping it a method also means the student and admin pages cannot disagree
     * about what to call the same provider.
     */
    public function providerLabel(): string
    {
        return match ($this->meeting_provider) {
            'zoom' => 'Zoom',
            'google_meet' => 'Google Meet',
            'microsoft_teams' => 'Microsoft Teams',
            'livekit' => 'Virtual Classroom',
            'other' => 'Other',
            null, '' => 'Other',
            default => ucfirst((string) $this->meeting_provider),
        };
    }

    /**
     * Has the scheduled end time already passed?
     */
    public function hasEnded(): bool
    {
        return ($end = $this->endsAt()) !== null && $end->isPast();
    }

    public function isLive(): bool
    {
        return $this->status === self::STATUS_ONGOING;
    }

    /**
     * Is this session hosted by the LMS itself (LiveKit)?
     */
    public function isLiveKit(): bool
    {
        return $this->meeting_provider === self::PROVIDER_LIVEKIT;
    }

    /**
     * Is the room open right now? Unlike isLive() this also checks the clock,
     * so a session whose end time passed but whose status has not been synced
     * yet is not treated as joinable.
     */
    public function isLiveNow(): bool
    {
        return $this->status === self::STATUS_ONGOING && ! $this->hasEnded();
    }

    public function canStart(): bool
    {
        return $this->status === self::STATUS_SCHEDULED && ! $this->hasEnded();
    }

    public function canCancel(): bool
    {
        return in_array($this->status, [self::STATUS_SCHEDULED, self::STATUS_ONGOING], true) && ! $this->hasEnded();
    }

    /**
     * Can a student open this session from a listing row?
     *
     * A built-in LiveKit classroom has no meeting_url at all — the room lives
     * inside the LMS and only opens once the instructor starts the class — so
     * requiring a link hid the Join button on every LiveKit session. The rule
     * mirrors what the join route actually allows: LiveKit needs the class to
     * be live, while external providers still need their link to hand over.
     */
    public function canStudentJoin(): bool
    {
        if ($this->hasEnded() || ! in_array($this->status, [self::STATUS_SCHEDULED, self::STATUS_ONGOING], true)) {
            return false;
        }

        if ($this->isLiveKit()) {
            return $this->status === self::STATUS_ONGOING;
        }

        return filled($this->meeting_url);
    }

    /**
     * Backwards-compatible name used by the listing views.
     */
    public function studentCanJoin(): bool
    {
        return $this->canStudentJoin();
    }

    /**
     * Why a student cannot join yet, for the surfaces that show a disabled
     * button. Null means the session is joinable.
     */
    public function joinUnavailableReason(): ?string
    {
        if ($this->status === self::STATUS_CANCELLED) {
            return 'This class was cancelled.';
        }

        if ($this->status === self::STATUS_COMPLETED || $this->hasEnded()) {
            return 'This class has ended.';
        }

        if ($this->isLiveKit()) {
            return $this->status === self::STATUS_ONGOING
                ? null
                : 'Waiting for the instructor to start this class.';
        }

        return filled($this->meeting_url) ? null : 'The meeting link has not been added yet.';
    }

    public function canEnd(): bool
    {
        // Only a live class can be closed by the instructor. A mere scheduled
        // class must be Started first — ending it directly would skip the
        // session entirely.
        return $this->status === self::STATUS_ONGOING && ! $this->hasEnded();
    }

    /**
     * Can this session's exact link and built-in room be reopened for a new
     * date/time? Available once the session has ended, completed, or been
     * cancelled (never while it is currently live).
     */
    public function canReopen(): bool
    {
        if ($this->isLiveNow()) {
            return false;
        }

        return $this->status === self::STATUS_COMPLETED
            || $this->status === self::STATUS_CANCELLED
            || $this->hasEnded();
    }

    /**
     * Auto-close the meeting once its end time passes.
     *
     * Called whenever a virtual class is read so the status self-corrects
     * without requiring a scheduler. Cancelled and completed rows are left
     * untouched.
     *
     * @return bool  True when this call changed the status.
     */
    public function syncStatus(): bool
    {
        if (! in_array($this->status, [self::STATUS_SCHEDULED, self::STATUS_ONGOING], true)) {
            return false;
        }

        if (! $this->hasEnded()) {
            return false;
        }

        $this->forceFill(['status' => self::STATUS_COMPLETED])->save();

        return true;
    }

    /**
     * Auto-close every meeting whose end time has passed.
     *
     * Meant for `schedule:run` via the console kernel.
     */
    public static function autoCloseExpired(): int
    {
        $affected = 0;

        VirtualClass::query()
            ->whereIn('status', [self::STATUS_SCHEDULED, self::STATUS_ONGOING])
            ->whereDate('meeting_date', '<=', now()->toDateString())
            ->get()
            ->each(function (self $virtualClass) use (&$affected) {
                if (! $virtualClass->syncStatus()) {
                    return;
                }

                $affected++;

                // A LiveKit room keeps running until its room is deleted; the
                // status alone only stops new tokens. Closing through the
                // session closer also seals the open attendance rows.
                if ($virtualClass->isLiveKit() && $virtualClass->livekit_room_name) {
                    app(\App\Services\VirtualClassSessionCloser::class)->close($virtualClass);
                }
            });

        return $affected;
    }
}
