<?php

namespace App\Models;

use App\Notifications\LmsPasswordReset;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'identifier',
        'password',
        'profile_photo_path',
        'phone',
        'address',
        'role_id',
        'department_id',
        'program_id',
        'section_id',
        'status',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'failed_login_attempts' => 'integer',
            'locked_until' => 'datetime',
            'last_failed_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function preferences(): HasMany
    {
        return $this->hasMany(UserPreference::class);
    }

    public function coursesCreated()
    {
        return $this->hasMany(Course::class, 'created_by');
    }

    public function classesInstructing()
    {
        return $this->hasMany(ClassModel::class, 'instructor_id');
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class, 'student_id');
    }

    public function moduleAssignments(): HasMany
    {
        return $this->hasMany(StudentModuleAssignment::class, 'student_id');
    }

    public function learningPlans(): HasMany
    {
        return $this->hasMany(LearningPlan::class, 'student_id');
    }

    public function aiModel(): HasOne
    {
        return $this->hasOne(StudentAiModel::class, 'student_id');
    }

    public function aiTrainingSamples(): HasMany
    {
        return $this->hasMany(StudentAiTrainingSample::class, 'student_id');
    }

    public function aiKnowledge(): HasMany
    {
        return $this->hasMany(StudentAiKnowledge::class, 'student_id');
    }

    public function aiUsageLogs(): HasMany
    {
        return $this->hasMany(AiUsageLog::class, 'user_id');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(AssignmentSubmission::class, 'student_id');
    }

    public function grades(): HasMany
    {
        return $this->hasMany(Grade::class, 'student_id');
    }

    public function officialGradeRecords(): HasMany
    {
        return $this->hasMany(StudentGradeRecord::class, 'student_id');
    }

    public function homeBasedSubmissions(): HasMany
    {
        return $this->hasMany(HomeBasedSubmission::class, 'student_id');
    }

    public function enrolledClasses(): BelongsToMany
    {
        return $this->belongsToMany(ClassModel::class, 'enrollments', 'student_id', 'class_id')
            ->withPivot('status', 'final_grade', 'notes', 'enrolled_at', 'completed_at')
            ->withTimestamps();
    }

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function getNameAttribute(): string
    {
        return $this->full_name;
    }

    /**
     * Use the LMS-branded setup/reset email instead of Laravel's generic one.
     */
    public function sendPasswordResetNotification($token)
    {
        $this->notify(new LmsPasswordReset($token));
    }

    public function hasRole(string ...$slugs): bool
    {
        return in_array($this->role?->slug, $slugs, true);
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(Role::ADMIN);
    }

    public function isInstructor(): bool
    {
        return $this->hasRole(Role::INSTRUCTOR);
    }

    public function isStudent(): bool
    {
        return $this->hasRole(Role::STUDENT);
    }

    public function isAaStaff(): bool
    {
        return $this->hasRole(Role::AA_STAFF);
    }

    public function hasPermission(string $permission): bool
    {
        if (! $this->role) {
            return false;
        }

        // Permission names per role, cached: policies call this on nearly
        // every request. Role's pivot events forget the key on any change.
        $names = Cache::remember(
            'role_permissions_'.$this->role->id,
            now()->addMinutes(10),
            fn () => $this->role->permissions()->pluck('name')->all()
        );

        return in_array($permission, $names, true);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function scopeActive($query)
    {
        return $query->where('users.status', 'active');
    }

    public function scopePending($query)
    {
        return $query->where('users.status', 'pending');
    }
}
