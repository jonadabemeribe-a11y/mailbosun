<?php

namespace App\Console\Commands;

use App\Guard\ScreenLogins;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Creates a login for the MailBosun screen (or resets one) and emails the
 * person a one-time link, valid 24 hours, to choose their own password. No
 * password is ever shown on screen. The authenticator app is set up at the
 * first login. Admins can do the same on the Users page.
 */
#[Signature('guard:user {email} {name} {--role=admin : admin, responder or viewer} {--reset-2fa : Make the person set up their authenticator app again}')]
#[Description('Create or reset a MailBosun screen login and email a set-password link')]
class GuardUser extends Command
{
    public function handle(ScreenLogins $logins): int
    {
        if (! array_key_exists((string) $this->option('role'), User::ROLES)) {
            $this->error('The role must be one of: '.implode(', ', array_keys(User::ROLES)));

            return self::FAILURE;
        }
        $user = $logins->invite($this->argument('email'), $this->argument('name'), (string) $this->option('role'), (bool) $this->option('reset-2fa'));
        $this->info("Emailed a set-password link (valid 24 hours) to {$user->email} ({$user->roleName()}).");

        return self::SUCCESS;
    }
}
