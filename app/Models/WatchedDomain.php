<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** An email domain on the server (a cPanel account's main, addon or parked domain). MailBosun only watches the ones switched on. */
class WatchedDomain extends Model
{
    public const KINDS = ['main' => 'Main domain', 'addon' => 'Addon domain', 'parked' => 'Parked (alias)'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['watched' => 'boolean', 'mail_here' => 'boolean', 'first_seen_at' => 'datetime', 'removed_at' => 'datetime'];
    }

    public function scopePresent(Builder $query): void
    {
        $query->whereNull('removed_at');
    }

    public function mailboxCount(): int
    {
        return Mailbox::query()->where('domain', $this->domain)->whereNull('removed_at')->count();
    }
}
