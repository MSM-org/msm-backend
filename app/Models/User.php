<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Tymon\JWTAuth\Contracts\JWTSubject;

#[Fillable(['name', 'email', 'user_name', 'phone', 'role', 'status', 'password', 'added_by'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements JWTSubject
{
    public const STAFF_ROLES = ['management', 'technician', 'supervisor', 'hse_engineer', 'store_keeper'];

    public const OPERATIONS_ROLES = ['staff', ...self::STAFF_ROLES];

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public function managesStaff(): bool
    {
        return in_array($this->role, ['admin', 'management'], true);
    }

    public function canManageStaffRole(string $role): bool
    {
        return $this->managesStaff()
            && in_array($role, self::OPERATIONS_ROLES, true)
            && ($role !== 'management' || $this->role === 'admin');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(UserDocument::class);
    }

    /** @return list<string> */
    public function assignableProjectStaffRoles(): array
    {
        if ($this->role === 'supervisor') {
            return array_values(array_diff(self::OPERATIONS_ROLES, ['management']));
        }

        return array_values(array_filter(self::OPERATIONS_ROLES, $this->canManageStaffRole(...)));
    }

    // Users that THIS user added
    public function addedUsers(): HasMany
    {
        return $this->hasMany(self::class, 'added_by', 'id');
    }

    // The user who added THIS user
    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'added_by', 'id');
    }

    // Users who updated THIS user
    public function updatedByUsers(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'user_updates', 'user_id', 'updated_by')
            ->withTimestamps();
    }

    // Users that THIS user has updated
    public function updatedUsers(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'user_updates', 'updated_by', 'user_id')
            ->withTimestamps();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
        ];
    }

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims()
    {
        return [];
    }
}
