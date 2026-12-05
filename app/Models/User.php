<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Illuminate\Auth\Passwords\CanResetPassword;

class User extends Authenticatable implements CanResetPasswordContract
{
    public function staffSessions(): HasMany { return $this->hasMany(StaffSession::class); }

    public function callExtension(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(CallCenterExtension::class);
    }
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, CanResetPassword;

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    public function createdCrmActivities(): HasMany
    {
        return $this->hasMany(CrmActivity::class, 'actor_user_id');
    }

    public function assignedCrmTasks(): HasMany
    {
        return $this->hasMany(CrmTask::class, 'assigned_user_id');
    }

    public function assignedBookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'assigned_user_id');
    }

    public function callCenterQueues(): BelongsToMany
    {
        return $this->belongsToMany(CallCenterQueue::class, 'call_center_queue_user')->withPivot(['priority', 'is_active']);
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->isOwner()) return true;

        return $this->roles()
            ->whereHas('permissions', fn ($query) => $query->where('name', $permission))
            ->exists();
    }

    public function hasRole(string $role): bool
    {
        return $this->roles()->where('name', $role)->exists();
    }

    public function isOwner(): bool
    {
        return $this->hasRole('super-admin');
    }

    public function isAdmin(): bool
    {
        return $this->account_type === 'admin';
    }

    public function isB2b(): bool
    {
        return $this->account_type === 'b2b';
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'account_type',
        'company_name',
        'currency_code',
        'status',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
