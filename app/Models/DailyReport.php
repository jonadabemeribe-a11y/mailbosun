<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The security summary of one day, as it was emailed. */
class DailyReport extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        // "day" stays a plain Y-m-d string so it matches the same way in every database.
        return ['data' => 'array', 'sent_at' => 'datetime'];
    }
}
