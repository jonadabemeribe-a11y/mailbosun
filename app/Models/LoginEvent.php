<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A login (or failed attempt) to an email account. Repeats from the same address within an hour are counted on one row. */
class LoginEvent extends Model
{
    public const SERVICES = ['imap' => 'Phone/Outlook (IMAP)', 'pop3' => 'Phone/Outlook (POP)', 'webmail' => 'Webmail', 'smtp' => 'Sending (SMTP)'];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['success' => 'boolean', 'first_seen_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }
}
