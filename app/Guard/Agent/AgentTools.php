<?php

namespace App\Guard\Agent;

use App\Guard\AttackerProfile;
use App\Guard\IpDefense;
use App\Guard\SecurityScore;
use App\Models\AgentProposal;
use App\Models\AgentRun;
use App\Models\Alert;
use App\Models\BlockedIp;
use App\Models\DmarcRecord;
use App\Models\Forwarder;
use App\Models\LoginEvent;
use App\Models\Mailbox;
use InvalidArgumentException;

/**
 * What the AI agent can use. Looking is free; it may also do the few things that are safe and easy to
 * undo (block an attacking address for up to 30 days, close a warning it has explained, write a note).
 * Anything that touches staff or cannot easily be undone becomes a proposal a person must approve.
 * Every limit is enforced here, whatever the model asks for.
 */
class AgentTools
{
    public const MAX_BLOCKS_PER_RUN = 10;

    public const MAX_BLOCK_DAYS = 30;

    private ?AgentRun $run = null;

    private int $blocks = 0;

    /** @var list<array{tool: string, input: array<string, mixed>, result: string}> */
    private array $steps = [];

    public function __construct(private IpDefense $defense, private AttackerProfile $attackers, private SecurityScore $score) {}

    public function startRun(AgentRun $run): void
    {
        $this->run = $run;
        $this->blocks = 0;
        $this->steps = [];
    }

    /** @return list<array{tool: string, input: array<string, mixed>, result: string}> */
    public function steps(): array
    {
        return $this->steps;
    }

    /**
     * The tool list for the model: name, description, JSON schema, and the PHP that answers it.
     *
     * @return list<array{name: string, description: string, input_schema: array<string, mixed>, run: callable(array<string, mixed>): string}>
     */
    public function definitions(): array
    {
        $string = fn (string $description) => ['type' => 'string', 'description' => $description];
        $object = fn (array $properties, array $required = []) => ['type' => 'object', 'properties' => (object) $properties, 'required' => $required, 'additionalProperties' => false];

        return [
            ['name' => 'list_open_problems', 'description' => 'Open alerts (newest first, with any note you wrote before) and the current security score with what costs points. Start here.',
                'input_schema' => $object([]), 'run' => fn (array $in) => $this->listOpenProblems()],
            ['name' => 'get_alert', 'description' => 'Everything stored about one alert, including its details.',
                'input_schema' => $object(['alert_id' => ['type' => 'integer']], ['alert_id']), 'run' => fn (array $in) => $this->getAlert((int) $in['alert_id'])],
            ['name' => 'mailbox_report', 'description' => 'One company email account: status (locked, suspended), password age, owner, the places it logged in from in the last 30 days (successes and failures per address), its forwarders and open alerts.',
                'input_schema' => $object(['email' => $string('Full address, e.g. name@example.com')], ['email']), 'run' => fn (array $in) => $this->mailboxReport((string) $in['email'])],
            ['name' => 'ip_report', 'description' => 'One internet address: country and city, wrong passwords and which accounts it tried in 30 days, any account it got into, emails it sent us, whether it is blocked, and whether it is protected (staff use it, a mail service, or our own server: never block those).',
                'input_schema' => $object(['ip' => $string('IPv4 or IPv6 address')], ['ip']), 'run' => fn (array $in) => $this->ipReport((string) $in['ip'])],
            ['name' => 'login_history', 'description' => 'Login rows (one per address per hour, with attempt counts) for an account and/or an address, newest first.',
                'input_schema' => $object(['email' => $string('Account, optional'), 'ip' => $string('Address, optional'), 'days' => ['type' => 'integer', 'description' => '1 to 30, default 7']]),
                'run' => fn (array $in) => $this->loginHistory($in['email'] ?? null, $in['ip'] ?? null, (int) ($in['days'] ?? 7))],
            ['name' => 'dmarc_failures', 'description' => 'From the domain reports Google and others send: servers that sent mail as our domain and failed the checks, grouped by sending server, with the DKIM and SPF domains seen.',
                'input_schema' => $object(['days' => ['type' => 'integer', 'description' => '1 to 30, default 14']]), 'run' => fn (array $in) => $this->dmarcFailures((int) ($in['days'] ?? 14))],
            ['name' => 'block_ip', 'description' => 'SAFE, done at once: blocks an attacking address in the firewall for 1 to 30 days (it unblocks itself). Refused for protected addresses. Blocking also closes that address\'s open alerts. Use for clear attacks only (password guessing, junk mail), never for an address an employee might be using.',
                'input_schema' => $object(['ip' => $string('Address to block'), 'days' => ['type' => 'integer', 'description' => '1 to 30'], 'reason' => $string('Short evidence-based reason')], ['ip', 'days', 'reason']),
                'run' => fn (array $in) => $this->blockIp((string) $in['ip'], (int) $in['days'], (string) $in['reason'])],
            ['name' => 'close_alert', 'description' => 'SAFE, done at once: closes a WARNING or INFO alert you have explained (resolved = dealt with, dismissed = not a real problem). Critical alerts cannot be closed this way: propose close_alert instead.',
                'input_schema' => $object(['alert_id' => ['type' => 'integer'], 'outcome' => ['type' => 'string', 'enum' => ['resolved', 'dismissed']], 'explanation' => $string('What you found, for the people reading the alert')], ['alert_id', 'outcome', 'explanation']),
                'run' => fn (array $in) => $this->closeAlert((int) $in['alert_id'], (string) $in['outcome'], (string) $in['explanation'])],
            ['name' => 'note_alert', 'description' => 'SAFE: writes what you found on an alert without closing it (shown under the alert). Use when a person must act or decide.',
                'input_schema' => $object(['alert_id' => ['type' => 'integer'], 'note' => ['type' => 'string']], ['alert_id', 'note']), 'run' => fn (array $in) => $this->noteAlert((int) $in['alert_id'], (string) $in['note'])],
            ['name' => 'propose', 'description' => 'Asks a person to approve a change you may not make alone. Actions: '.implode(', ', array_keys(AgentProposal::ACTIONS)).'. lock/unlock/kick/stop_receiving/suspend_all need email; remove_forwarder needs email (the forwarding address) and target; block_ip (for good) needs ip; close_alert needs alert_id. Explain the evidence and what happens if they approve.',
                'input_schema' => $object([
                    'action' => ['type' => 'string', 'enum' => array_keys(AgentProposal::ACTIONS)],
                    'reason' => $string('Evidence and the effect of approving, in plain words'),
                    'email' => $string('Account, when the action is about one'),
                    'target' => $string('Forwarding destination, for remove_forwarder'),
                    'ip' => $string('Address, for block_ip'),
                    'alert_id' => ['type' => 'integer', 'description' => 'The alert this is about'],
                ], ['action', 'reason']),
                'run' => fn (array $in) => $this->propose($in)],
        ];
    }

    /** Runs one tool by name, recording the step. */
    public function call(string $name, array $input): string
    {
        $tool = collect($this->definitions())->firstWhere('name', $name);
        if ($tool === null) {
            throw new InvalidArgumentException("No tool called {$name}.");
        }
        $result = ($tool['run'])($input);
        $this->steps[] = ['tool' => $name, 'input' => $input, 'result' => mb_substr($result, 0, 500)];

        return $result;
    }

    private function listOpenProblems(): string
    {
        $alerts = Alert::query()->open()->with('mailbox')->latest('id')->limit(40)->get()->map(fn (Alert $a) => [
            'id' => $a->id, 'severity' => $a->severity, 'type' => $a->type, 'title' => $a->title, 'account' => $a->mailbox?->email,
            'ip' => $a->ip, 'country' => $a->country, 'when' => $a->created_at?->toDateTimeString(), 'already_done' => $a->action_taken, 'your_note' => $a->agent_note,
        ]);
        $score = $this->score->calculate();

        return $this->json([
            'open_alerts' => $alerts,
            'security_score' => ['score' => $score['score'], 'grade' => $score['grade'], 'costs_points' => array_map(fn ($i) => "-{$i['points']} {$i['area']}: {$i['problem']}", $score['items'])],
            'pending_proposals' => AgentProposal::query()->pending()->get()->map(fn (AgentProposal $p) => "{$p->action} {$p->target()}"),
        ]);
    }

    private function getAlert(int $id): string
    {
        $alert = Alert::query()->with('mailbox')->findOrFail($id);

        return $this->json([...$alert->only(['id', 'severity', 'type', 'title', 'details', 'ip', 'country', 'status', 'action_taken', 'agent_note']), 'account' => $alert->mailbox?->email, 'when' => $alert->created_at?->toDateTimeString()]);
    }

    private function mailboxReport(string $email): string
    {
        $mailbox = Mailbox::query()->where('email', strtolower(trim($email)))->first();
        if ($mailbox === null) {
            return "No account {$email} is watched.";
        }
        $logins = LoginEvent::query()->where('mailbox_id', $mailbox->id)->where('last_seen_at', '>=', now()->subDays(30))
            ->selectRaw('ip, country, city, network, service, success, sum(attempts) as attempts, max(last_seen_at) as last_seen')
            ->groupBy('ip', 'country', 'city', 'network', 'service', 'success')->orderByDesc('last_seen')->limit(40)->get();

        return $this->json([
            'account' => $mailbox->only(['email', 'owner_name', 'is_shared', 'login_suspended', 'outgoing_suspended', 'incoming_suspended', 'locked_by_guard', 'locked_reason', 'notes', 'unread_count']),
            'locked_at' => $mailbox->locked_at?->toDateTimeString(),
            'kept_unlocked_by_a_person' => $mailbox->keptUnlockedLabel(),
            'password_changed_on' => $mailbox->password_changed_on?->toDateString(),
            'last_login' => ['at' => $mailbox->last_login_at?->toDateTimeString(), 'ip' => $mailbox->last_login_ip, 'country' => $mailbox->last_login_country],
            'logins_30_days' => $logins,
            'forwarders' => Forwarder::query()->where('mailbox_id', $mailbox->id)->orWhere('address', $mailbox->email)->get(['address', 'target', 'outside']),
            'open_alerts' => Alert::query()->open()->where('mailbox_id', $mailbox->id)->pluck('title', 'id'),
        ]);
    }

    private function ipReport(string $ip): string
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            return 'Not a valid address.';
        }

        return $this->json([...$this->attackers->for($ip), 'protected' => $this->defense->protected($ip)]);
    }

    private function loginHistory(?string $email, ?string $ip, int $days): string
    {
        if (blank($email) && blank($ip)) {
            return 'Give an email, an ip, or both.';
        }
        $rows = LoginEvent::query()->where('last_seen_at', '>=', now()->subDays(max(1, min(30, $days))))
            ->when(filled($email), fn ($q) => $q->where('email', strtolower(trim((string) $email))))
            ->when(filled($ip), fn ($q) => $q->where('ip', trim((string) $ip)))
            ->latest('last_seen_at')->limit(60)->get(['email', 'service', 'success', 'ip', 'country', 'city', 'network', 'attempts', 'first_seen_at', 'last_seen_at']);

        return $rows->isEmpty() ? 'No logins found.' : $this->json($rows);
    }

    private function dmarcFailures(int $days): string
    {
        $rows = DmarcRecord::query()->where('created_at', '>=', now()->subDays(max(1, min(30, $days))))
            ->where(fn ($q) => $q->where('dkim', '!=', 'pass')->where('spf', '!=', 'pass'))
            ->selectRaw('source_ip, header_from, dkim_domain, spf_domain, verdict, country, sum(count) as emails, max(created_at) as last_report')
            ->groupBy('source_ip', 'header_from', 'dkim_domain', 'spf_domain', 'verdict', 'country')->orderByDesc('emails')->limit(30)->get();

        return $rows->isEmpty() ? 'No failures reported.' : $this->json($rows);
    }

    private function blockIp(string $ip, int $days, string $reason): string
    {
        $ip = trim($ip);
        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            return 'Refused: not a valid address.';
        }
        if ($this->defense->protected($ip)) {
            return "Refused: {$ip} is protected (staff logged in from it in the last 30 days, a mail service, or our own server). If you still think it is hostile, propose block_ip so a person decides.";
        }
        if (BlockedIp::query()->active()->where('ip', $ip)->exists()) {
            return "{$ip} is already blocked.";
        }
        if ($this->blocks >= self::MAX_BLOCKS_PER_RUN) {
            return 'Refused: at most '.self::MAX_BLOCKS_PER_RUN.' blocks per run. Note the rest; the next run can continue.';
        }
        $days = max(1, min(self::MAX_BLOCK_DAYS, $days));
        $this->defense->block($ip, 'AI agent: '.$reason, 'agent', null, now()->addDays($days));
        $this->blocks++;

        return "Blocked {$ip} for {$days} days; its open alerts were closed.";
    }

    private function closeAlert(int $id, string $outcome, string $explanation): string
    {
        $alert = Alert::query()->findOrFail($id);
        if ($alert->status !== 'open') {
            return "Alert #{$id} is already {$alert->status}.";
        }
        if ($alert->severity === 'critical') {
            return 'Refused: critical alerts are closed by a person. Use propose with action close_alert and your evidence.';
        }
        $alert->update([
            'status' => $outcome === 'dismissed' ? 'dismissed' : 'resolved',
            'resolved_at' => now(),
            'action_taken' => mb_substr('AI agent: '.$explanation, 0, 1000),
            'agent_note' => $explanation,
        ]);

        return "Alert #{$id} closed as {$alert->status}.";
    }

    private function noteAlert(int $id, string $note): string
    {
        Alert::query()->findOrFail($id)->update(['agent_note' => mb_substr($note, 0, 2000)]);

        return "Note saved on alert #{$id}.";
    }

    /** @param  array<string, mixed>  $in */
    private function propose(array $in): string
    {
        $action = (string) ($in['action'] ?? '');
        if (! array_key_exists($action, AgentProposal::ACTIONS)) {
            return 'Refused: unknown action.';
        }
        $mailbox = filled($in['email'] ?? null) ? Mailbox::query()->where('email', strtolower(trim((string) $in['email'])))->first() : null;
        $alert = isset($in['alert_id']) ? Alert::query()->find((int) $in['alert_id']) : null;
        $payload = [];

        $problem = match ($action) {
            'lock', 'unlock', 'kick', 'stop_receiving', 'suspend_all' => $mailbox === null ? 'it needs a watched account in email' : null,
            'remove_forwarder' => blank($in['email'] ?? null) || blank($in['target'] ?? null) ? 'it needs email (the forwarding address) and target' : null,
            'block_ip' => ! filter_var((string) ($in['ip'] ?? ''), FILTER_VALIDATE_IP) ? 'it needs a valid ip' : null,
            'close_alert' => $alert === null || $alert->status !== 'open' ? 'it needs the id of an open alert' : null,
        };
        if ($problem !== null) {
            return "Refused: {$problem}.";
        }
        if ($action === 'remove_forwarder') {
            $payload = ['address' => strtolower(trim((string) $in['email'])), 'target' => trim((string) $in['target'])];
        }
        if ($action === 'block_ip') {
            $payload = ['ip' => trim((string) $in['ip'])];
        }

        $existing = AgentProposal::query()->pending()->where('action', $action)
            ->where('mailbox_id', $mailbox?->id)->where('alert_id', $alert?->id)->get()
            ->first(fn (AgentProposal $p) => (array) $p->payload == $payload);
        if ($existing !== null) {
            return "Already waiting for approval (proposal #{$existing->id}).";
        }

        $proposal = AgentProposal::create([
            'agent_run_id' => $this->run?->id,
            'alert_id' => $alert?->id,
            'mailbox_id' => $action === 'remove_forwarder' ? null : $mailbox?->id,
            'action' => $action,
            'payload' => $payload,
            'reason' => mb_substr((string) ($in['reason'] ?? ''), 0, 2000),
        ]);

        return "Proposal #{$proposal->id} is waiting for a person to approve it.";
    }

    private function json(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '{}';
    }
}
