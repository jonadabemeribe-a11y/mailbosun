<?php

namespace App\Guard;

use App\Models\Alert;
use App\Models\HubServer;
use Illuminate\Support\Collection;

/**
 * The central dashboard's side: takes in each server's report, and raises the dashboard's own
 * alerts (emailed, pushed and texted like any other) when a server reports a new critical alert
 * or stops reporting.
 */
class Hub
{
    public function __construct(private Alerts $alerts) {}

    /** @param  array<string, mixed>  $report  already validated */
    public function receive(HubServer $server, array $report, ?string $fromIp): void
    {
        $seen = collect($server->report['alerts']['open'] ?? [])->pluck('id')->all();
        $server->forceFill(['report' => $report, 'reported_at' => now(), 'reported_from' => $fromIp])->save();

        foreach ($report['alerts']['open'] ?? [] as $alert) {
            if ($alert['severity'] === 'critical' && ! in_array($alert['id'], $seen, true)) {
                $this->alerts->raise('critical', 'hub_critical', null, "{$server->name}: {$alert['title']}",
                    ['hub_server_id' => $server->id, 'remote_alert_id' => $alert['id']], null, null,
                    "hub_critical:{$server->id}:{$alert['id']}", 24 * 30);
            }
        }

        // Back online: its "stopped reporting" alert closes by itself.
        $this->offlineAlerts($server)->each(fn (Alert $alert) => $alert->forceFill([
            'status' => 'resolved', 'resolved_at' => now(), 'action_taken' => 'The server reported again '.now()->toDateTimeString(),
        ])->save());
    }

    /** Raises an alert for each server that has stopped reporting. @return int servers offline */
    public function watch(): int
    {
        $offline = 0;
        foreach (HubServer::query()->get() as $server) {
            if (! $server->isOffline()) {
                continue;
            }
            $offline++;
            if ($this->offlineAlerts($server)->isEmpty()) {
                $this->alerts->raise('critical', 'hub_offline', null,
                    $server->reported_at === null ? "{$server->name} has never reported to this dashboard" : "{$server->name} stopped reporting ".$server->reported_at->diffForHumans(),
                    ['hub_server_id' => $server->id, 'why' => 'The server is down, MailBosun\'s watcher has stopped, or the key was changed. Check with "mailbosun status" on the server.'],
                    null, null, "hub_offline:{$server->id}:".now()->timestamp);
            }
        }

        return $offline;
    }

    /** @return Collection<int, Alert> */
    private function offlineAlerts(HubServer $server)
    {
        return Alert::query()->open()->where('type', 'hub_offline')->get()
            ->filter(fn (Alert $alert) => (int) ($alert->details['hub_server_id'] ?? 0) === $server->id)->values();
    }
}
