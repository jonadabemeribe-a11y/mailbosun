<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A forwarder or auto-reply on a watched domain, as the server has it now. */
class Forwarder extends Model
{
    public const KINDS = ['forward' => 'Forwards to', 'autoreply' => 'Auto-reply', 'program' => 'Runs a program', 'discard' => 'Discards'];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['outside' => 'boolean', 'first_seen_at' => 'datetime'];
    }

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }
}
