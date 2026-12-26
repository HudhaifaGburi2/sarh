<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use NotificationChannels\WebPush\HasPushSubscriptions;
use Spatie\Permission\Traits\HasRoles;

/**
 * Everyone who signs in: staff (a role, e-mail and password, at /admin), drivers (a driver
 * record) and members of a company (merchants). The last two sign in with their phone, and
 * members of a company also with Google (ADR 0031).
 *
 * @property Carbon|null $phone_verified_at
 * @property string|null $given_phone_e164 typed after signing in with Google, and not proven
 * @property Carbon|null $suspended_at
 * @property Carbon|null $last_login_at
 */
#[Fillable(['name', 'email', 'password', 'phone_e164', 'locale'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, HasRoles, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, Notifiable;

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
            'phone_verified_at' => 'datetime',
            'suspended_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function isStaff(): bool
    {
        return $this->hasAnyRole(config('sarh.staff_roles'));
    }

    public function mustUseTwoFactor(): bool
    {
        return $this->hasAnyRole(config('sarh.mfa_required_roles'));
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin' && $this->isStaff();
    }

    /** May use the phone sign-in and what is behind it: never staff, never a suspended account. */
    public function isPhoneUser(): bool
    {
        return $this->phone_e164 !== null && $this->suspended_at === null && ! $this->isStaff();
    }

    /** May have an account on the website: with their phone, or with Google. Never staff, never a suspended account. */
    public function isClient(): bool
    {
        return $this->suspended_at === null && ! $this->isStaff() && ($this->phone_e164 !== null || $this->identities()->exists());
    }

    /** Where we reach them. Only phone_e164 may open anything. */
    public function contactPhone(): ?string
    {
        return $this->phone_e164 ?? $this->given_phone_e164;
    }

    /**
     * Laravel forgets "remember me" for an account whose password is null, and people who sign in by
     * phone have none: they would need a new code every two hours. An empty one never opens the door
     * for a typed password.
     */
    public function getAuthPassword(): string
    {
        return (string) $this->password;
    }

    /** @return HasMany<LinkedIdentity, $this> */
    public function identities(): HasMany
    {
        return $this->hasMany(LinkedIdentity::class);
    }

    /** @return HasOne<Driver, $this> */
    public function driver(): HasOne
    {
        return $this->hasOne(Driver::class);
    }

    /** @return BelongsToMany<Organization, $this> */
    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class)->withPivot('role')->withTimestamps();
    }
}
