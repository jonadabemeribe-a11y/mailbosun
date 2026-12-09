<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A received email that looks like phishing, with the reasons it was flagged. */
class PhishingMessage extends Model
{
    public const STATUSES = ['flagged' => 'Still in the Inbox', 'moved_to_spam' => 'Moved to Spam', 'deleted' => 'Deleted by the user', 'released' => 'Released', 'safe' => 'Marked genuine'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reasons' => 'array', 'received_at' => 'datetime'];
    }

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    public function senderDomain(): ?string
    {
        return $this->from_address && str_contains($this->from_address, '@')
            ? strtolower(substr(strrchr($this->from_address, '@'), 1))
            : null;
    }
}
