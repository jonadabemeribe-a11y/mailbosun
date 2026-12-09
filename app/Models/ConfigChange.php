<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A change to an account's set-up: a forwarder, a mail filter, a webmail identity, an account added or removed, a password change. */
class ConfigChange extends Model
{
    public const KINDS = [
        'mailbox_added' => 'Account added',
        'mailbox_removed' => 'Account removed',
        'password_changed' => 'Password changed',
        'forwarder_added' => 'Forwarder added',
        'forwarder_removed' => 'Forwarder removed',
        'filter_changed' => 'Mail filter changed',
        'identity_changed' => 'Webmail identity changed',
        'lock_changed' => 'Lock changed',
        'protection_changed' => 'Spam protection changed',
        'domain_added' => 'Domain added to the server',
        'domain_removed' => 'Domain removed from the server',
        'domain_watched' => 'Domain watching switched',
        'mail_moved' => 'Domain\'s mail moved',
    ];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['detected_at' => 'datetime'];
    }

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }
}
