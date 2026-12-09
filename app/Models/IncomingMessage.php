<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An email that arrived from outside (or was refused at the door), with where it came from and what happened to it. */
class IncomingMessage extends Model
{
    public const STATUSES = [
        'inbox' => 'Delivered to Inbox',
        'spam' => 'Sent to Spam',
        'rejected' => 'Refused at the door',
        'delayed' => 'Delayed (greylisting)',
    ];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['received_at' => 'datetime', 'spam_score' => 'float', 'latitude' => 'float', 'longitude' => 'float'];
    }
}
