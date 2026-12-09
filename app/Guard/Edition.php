<?php

namespace App\Guard;

/**
 * Which MailBosun this is. The full one runs as root and sees the whole server; Lite runs inside
 * one cPanel account on shared hosting, where the server's logs and firewall are out of reach.
 */
class Edition
{
    /** What Lite leaves out, in the words shown on the screen. @var list<string> */
    public const LITE_MISSING = [
        'Logins: wrong passwords, logins from abroad and impossible travel',
        'Blocking attackers\' addresses at the firewall',
        'The live mail map and the incoming and outgoing mail lists',
        '"Was this you?" emails to staff',
    ];

    public static function lite(): bool
    {
        return config('guard.edition') === 'lite';
    }

    public static function name(): string
    {
        return self::lite() ? 'MailBosun Lite' : 'MailBosun';
    }
}
