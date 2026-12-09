<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * On a central dashboard (an IT support company's own MailBosun): one server it looks after.
 * The server sends its status every 5 minutes with its key; only the key's hash is kept.
 */
class HubServer extends Model
{
    /** No report for this long and the server counts as offline. */
    public const OFFLINE_AFTER_MINUTES = 15;

    protected $guarded = ['id'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['report' => 'array', 'reported_at' => 'datetime'];
    }

    /** Adds a server and returns it with its key, shown once. @return array{0: self, 1: string} */
    public static function register(string $name): array
    {
        $token = 'mbh_'.Str::random(40);

        return [self::query()->create(['name' => $name, 'token_hash' => hash('sha256', $token)]), $token];
    }

    public static function findByToken(string $token): ?self
    {
        return $token === '' ? null : self::query()->where('token_hash', hash('sha256', $token))->first();
    }

    public function isOffline(): bool
    {
        return ($this->reported_at ?? $this->created_at)->lt(now()->subMinutes(self::OFFLINE_AFTER_MINUTES));
    }

    /** Worst first: offline, then critical alerts, then warnings, then the lowest grade. */
    public function urgency(): int
    {
        $report = (array) $this->report;

        return match (true) {
            $this->reported_at === null => 1000,
            $this->isOffline() => 900,
            default => (int) ($report['alerts']['critical'] ?? 0) * 100 + (int) ($report['alerts']['warnings'] ?? 0) * 10 + (100 - (int) ($report['score'] ?? 100)) / 10,
        };
    }
}
