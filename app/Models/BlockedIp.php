<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An address blocked at the server's firewall: automatically (24 hours, then 7 days, then for good) or by hand. */
class BlockedIp extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['blocked_at' => 'datetime', 'expires_at' => 'datetime', 'unblocked_at' => 'datetime'];
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('unblocked_at');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
