<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A sender rule kept in SpamAssassin. "block" sends their mail to Spam; "trust" means mail they
 * really sent (proved by SPF/DKIM) is never treated as spam. Pattern: an address or *@domain.
 */
class SenderRule extends Model
{
    protected $guarded = ['id'];
}
