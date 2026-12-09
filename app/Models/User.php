<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use NotificationChannels\WebPush\HasPushSubscriptions;

/**
 * Someone allowed to use the MailBosun screen (added on the Users page, or with `php artisan guard:user`).
 * Admins do everything; responders act on threats (lock, block, move mail) but cannot change settings,
 * domains or users; viewers only look.
 */
#[Fillable(['name', 'email', 'password', 'role'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret'])]
class User extends Authenticatable implements FilamentUser
{
    public const ROLES = [
        'admin' => 'Admin: everything, including settings, domains and users',
        'responder' => 'Responder: acts on threats (lock, block, move mail), no settings',
        'viewer' => 'Viewer: looks only',
    ];

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /** Whether this person may press buttons that change something (lock, block, move mail...). */
    public function canAct(): bool
    {
        return in_array($this->role, ['admin', 'responder'], true);
    }

    public function roleName(): string
    {
        return ucfirst((string) $this->role);
    }

    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }

    /** Changes whenever the password changes, so a set-password link works only once. */
    public function passwordVersion(): string
    {
        return substr(hash_hmac('sha256', (string) $this->password, (string) config('app.key')), 0, 20);
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }
}
