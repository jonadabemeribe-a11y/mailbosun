<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something to do on the mail server (lock, unlock, log out, remove a forwarder...).
 * The screen only records the request; the server-side runner carries it out within a minute.
 */
class GuardAction extends Model
{
    public const TYPES = [
        'lock' => 'Lock account',
        'unlock' => 'Unlock account',
        'change_password' => 'Change password',
        'kick' => 'Log out everywhere',
        'stop_receiving' => 'Stop receiving mail',
        'resume_receiving' => 'Resume receiving mail',
        'suspend_all' => 'Suspend completely',
        'restore' => 'Restore account',
        'remove_forwarder' => 'Remove forwarder',
        'move_to_spam' => 'Move to Spam',
        'release' => 'Release to Inbox',
        'mark_safe' => 'Mark genuine',
        'block_ip' => 'Block IP address',
        'unblock_ip' => 'Unblock IP address',
        'block_sender' => 'Block sender',
        'release_spam' => 'Not spam (from the staff digest)',
        'test_email' => 'Test email from the live map',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'executed_at' => 'datetime'];
    }

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @param  array<string, mixed>  $payload */
    public static function request(string $type, ?Mailbox $mailbox, array $payload = [], ?string $reason = null): self
    {
        return self::create([
            'type' => $type,
            'mailbox_id' => $mailbox?->id,
            'payload' => $payload,
            'reason' => $reason,
            'requested_by' => auth()->id(),
        ]);
    }
}
