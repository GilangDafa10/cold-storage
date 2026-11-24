<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Services\ActivityLogger;
use App\UserRole;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Validation\ValidationException;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected static function booted(): void
    {
        static::updating(function (User $user) {
            if ($user->isDirty('forklift_zone') && (Pick::where('pda_user_id', $user->id)->whereNotNull('pda_device_id')->whereNull('gateout_at')->exists()
                || Cage::where('putaway_user_id', $user->id)->whereNotNull('putaway_claim_token')->exists())) {
                throw ValidationException::withMessages(['forklift_zone' => 'Selesaikan atau lepaskan tugas terkunci sebelum mengganti zona.']);
            }
        });
        static::updated(function (User $user): void {
            if ($user->wasChanged('can_create_operational_master') && auth()->check()) {
                ActivityLogger::record('user.master_permission', 'users', $user->id, [
                    'before' => (bool) $user->getRawOriginal('can_create_operational_master'),
                    'after' => $user->can_create_operational_master,
                ]);
            }
        });
    }

    protected $attributes = ['is_active' => true];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'pda_pin',
        'role',
        'forklift_zone',
        'is_active',
        'can_create_operational_master',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'pda_pin',
        'remember_token',
        'pda_device_id',
        'pda_device_bound_at',
        'pda_last_active_at',
        'pda_binding_version',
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
            'pda_pin' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'can_create_operational_master' => 'boolean',
            'last_activity_at' => 'datetime',
            'pda_device_bound_at' => 'datetime',
            'pda_last_active_at' => 'datetime',
            'pda_binding_version' => 'integer',
        ];
    }

    /**
     * Account status gates panel access; page/resource policies enforce roles.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active;
    }

    public function canWorkRoom(): bool
    {
        return $this->is_active && ($this->role->canAccessBackOffice() || ($this->role === UserRole::FORKLIFT_DRIVER && ($this->forklift_zone === 'room' || ($this->forklift_zone === null && ! static::where('role', UserRole::FORKLIFT_DRIVER->value)->where('is_active', true)->whereIn('forklift_zone', ['room', 'dock'])->exists()))));
    }

    public function canCreateOperationalMaster(): bool
    {
        return $this->is_active && ($this->role === UserRole::SUPERVISOR
            || ($this->role === UserRole::ADMIN && $this->can_create_operational_master));
    }

    /** Username selalu disimpan huruf kecil tanpa spasi tepi (login tidak peka huruf besar/kecil). */
    protected function username(): Attribute
    {
        return Attribute::set(fn (?string $value) => $value === null ? null : mb_strtolower(trim($value)));
    }
}
