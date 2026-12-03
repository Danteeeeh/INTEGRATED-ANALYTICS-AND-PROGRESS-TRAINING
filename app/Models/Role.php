<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class Role extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        // User::hasPermission() caches permission names per role; any pivot
        // change (admin UI sync, seeder sync, attach/detach) must bust it.
        $forget = fn (Role $role) => Cache::forget('role_permissions_'.$role->id);

        foreach (['pivotSynced', 'pivotAttached', 'pivotDetached', 'pivotUpdated'] as $event) {
            static::registerModelEvent($event, $forget);
        }
    }

    public const ADMIN = 'admin';

    public const INSTRUCTOR = 'instructor';

    public const STUDENT = 'student';

    /**
     * AA Staff / Academic Officer — view-only in the LMS. The official data
     * and final grades stay in the Academic Affairs (AA) system; this role
     * exists so AA can look (not edit) at what the LMS holds.
     */
    public const AA_STAFF = 'aa_staff';

    protected $fillable = ['name', 'slug', 'description'];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions');
    }
}
