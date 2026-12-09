<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something MailBosun noticed. A critical one may already have locked the account. */
class Alert extends Model
{
    public const SEVERITIES = ['critical' => 'Critical', 'warning' => 'Warning', 'info' => 'Info'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['details' => 'array', 'resolved_at' => 'datetime', 'notified_at' => 'datetime'];
    }

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function scopeOpen(Builder $query): void
    {
        $query->where('status', 'open');
    }

    /** A kind of alert in words: "brute_force" becomes "Brute force". */
    public static function typeLabel(string $type): string
    {
        return str_replace('_', ' ', ucfirst($type));
    }
}
