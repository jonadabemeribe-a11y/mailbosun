<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One DMARC report from one mail provider (Google, Microsoft...) about one day of mail claiming to be from the company's domain. */
class DmarcReport extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['begin_at' => 'datetime', 'end_at' => 'datetime'];
    }

    public function records(): HasMany
    {
        return $this->hasMany(DmarcRecord::class);
    }
}
