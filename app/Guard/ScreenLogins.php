<?php

namespace App\Guard;

use App\Models\User;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Logins to the MailBosun screen. Nobody is ever shown a password: each new
 * person (or one who forgot theirs) is emailed a one-time link, valid 24 hours,
 * to choose their own, and sets up the phone code at their first login.
 */
class ScreenLogins
{
    public function __construct(private Server $server) {}

    /** Creates the login, or updates its name and role, and emails a set-password link. */
    public function invite(string $email, string $name, string $role = 'admin', bool $resetPhoneCode = false): User
    {
        $user = User::query()->firstOrNew(['email' => strtolower(trim($email))]);
        $user->name = $name;
        $user->role = array_key_exists($role, User::ROLES) ? $role : 'viewer';
        // Unknown until they choose one, so nobody can guess it in the meantime.
        $user->password = Str::password(40);
        if (! $user->exists || $resetPhoneCode) {
            $this->clearPhoneCode($user);
        }
        $user->save();
        $this->sendLink($user);

        return $user;
    }

    public function sendLink(User $user): void
    {
        $link = URL::temporarySignedRoute('password.set', now()->addDay(), ['user' => $user->id, 'v' => $user->passwordVersion()]);
        $this->server->sendMail($user->email, config('guard.company').' MailBosun: set your password',
            view('mail.set-password', ['user' => $user, 'link' => $link, 'company' => config('guard.company')])->render());
    }

    /** For a lost phone: they scan a new code at their next login. */
    public function clearPhoneCode(User $user): void
    {
        $user->two_factor_secret = null;
        $user->two_factor_confirmed_at = null;
    }
}
