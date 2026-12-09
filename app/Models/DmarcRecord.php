<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a DMARC report: this many emails claiming to be from the company's domain came from this server,
 * and whether they passed. Verdicts: "ours" (the company's own mail servers), "passed" (another service the
 * domain allows, such as a newsletter tool), "failed" (an impersonation, or a service that is not set up).
 */
class DmarcRecord extends Model
{
    public const VERDICTS = [
        'ours' => 'Our mail server',
        'passed' => 'Another service, allowed',
        'failed' => 'Failed: impersonation or not set up',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['count' => 'integer'];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(DmarcReport::class, 'dmarc_report_id');
    }
}
