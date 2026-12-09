<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line of the daily health check: ok, warn or fail, with what was found. */
class HealthCheck extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['checked_at' => 'datetime'];
    }
}
