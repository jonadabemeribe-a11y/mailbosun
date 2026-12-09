<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One email sent (or forwarded) to an outside address: which mail server it went to, where that server is, and whether it took it. */
class OutgoingDelivery extends Model
{
    public const STATUSES = [
        'sent' => 'Delivered to their server',
        'retrying' => 'Not taken yet, retrying',
        'bounced' => 'Bounced (refused for good)',
    ];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['first_tried_at' => 'datetime', 'delivered_at' => 'datetime', 'latitude' => 'float', 'longitude' => 'float', 'attempts' => 'integer'];
    }

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }
}
