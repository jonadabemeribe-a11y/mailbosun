<?php

namespace Tests\Feature;

use App\Filament\Resources\AgentProposalResource\Pages\ListAgentProposals;
use App\Guard\Agent\AgentModel;
use App\Guard\Agent\SecurityAgent;
use App\Guard\Settings;
use App\Models\AgentProposal;
use App\Models\Alert;
use App\Models\BlockedIp;
use App\Models\GuardAction;
use App\Models\GuardState;
use App\Models\LoginEvent;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class SecurityAgentTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $tasks = [];

    /** Stands in for Claude: runs the given tool calls in order and reports what each one answered. */
    private function claudeWill(Closure $script): void
    {
        $this->app->instance(AgentModel::class, new class($script, $this->tasks) implements AgentModel
        {
            public function __construct(private Closure $script, private array &$tasks) {}

            public function investigate(string $system, string $task, array $tools): array
            {
                $this->tasks[] = $task;
                $call = fn (string $name, array $input) => (collect($tools)->firstWhere('name', $name)['run'])($input);

                return ['summary' => ($this->script)($call), 'input_tokens' => 1200, 'output_tokens' => 300];
            }
        });
    }

    private function switchOn(): void
    {
        app(Settings::class)->save(['agent_enabled' => true, 'anthropic_api_key' => 'sk-ant-test']);
    }

    private function alert(string $severity, array $attributes = []): Alert
    {
        return Alert::create(['severity' => $severity, 'type' => 'brute_force', 'title' => 'Wrong passwords', 'status' => 'open', ...$attributes]);
    }

    public function test_it_costs_nothing_while_switched_off_or_while_nothing_is_new(): void
    {
        $this->claudeWill(fn () => 'should not run');
        $this->alert('warning');

        $this->assertNull(app(SecurityAgent::class)->runIfNeeded(), 'switched off');

        $this->switchOn();
        $this->alert('info');
        Alert::query()->update(['agent_checked_at' => now()]);
        $this->assertNull(app(SecurityAgent::class)->runIfNeeded(), 'only alerts it already looked at, and info');
        $this->assertSame([], $this->tasks);
    }

    public function test_it_investigates_new_alerts_blocks_a_clear_attacker_and_closes_the_warning(): void
    {
        $this->switchOn();
        $alert = $this->alert('warning', ['ip' => '117.4.247.33', 'country' => 'VN']);
        $this->claudeWill(function (Closure $call) use ($alert) {
            $call('ip_report', ['ip' => '117.4.247.33']);
            $call('block_ip', ['ip' => '117.4.247.33', 'days' => 90, 'reason' => '121 wrong passwords on info@']);

            return "Blocked 117.4.247.33 (alert #{$alert->id}).";
        });

        $run = app(SecurityAgent::class)->runIfNeeded();

        $this->assertSame('done', $run->status);
        $this->assertStringContainsString("#{$alert->id}", $this->tasks[0]);
        $this->assertSame(['ip_report', 'block_ip'], array_column($run->steps, 'tool'));
        $block = BlockedIp::query()->where('ip', '117.4.247.33')->sole();
        $this->assertSame('agent', $block->source);
        $this->assertEqualsWithDelta(30, now()->diffInDays($block->expires_at), 0.1, 'never longer than 30 days, whatever it asks');
        $this->assertContains('block_ip 117.4.247.33', $this->server->calls);
        $this->assertSame('resolved', $alert->refresh()->status);
        $this->assertNotNull($alert->agent_checked_at);
        $this->assertNull(app(SecurityAgent::class)->runIfNeeded(), 'nothing new on the next pass');
    }

    public function test_it_cannot_block_staff_addresses_or_close_critical_alerts_and_must_propose_instead(): void
    {
        $this->switchOn();
        $samuel = $this->mailbox('ojo.samuel');
        LoginEvent::create(['mailbox_id' => $samuel->id, 'email' => $samuel->email, 'service' => 'webmail', 'success' => true, 'ip' => '105.118.0.18', 'country' => 'NG', 'attempts' => 1, 'first_seen_at' => now(), 'last_seen_at' => now()]);
        $critical = $this->alert('critical', ['type' => 'guessed_password', 'mailbox_id' => $samuel->id, 'ip' => '105.118.0.18']);
        $answers = [];
        $this->claudeWill(function (Closure $call) use ($critical, &$answers) {
            $answers[] = $call('block_ip', ['ip' => '105.118.0.18', 'days' => 1, 'reason' => 'test']);
            $answers[] = $call('close_alert', ['alert_id' => $critical->id, 'outcome' => 'dismissed', 'explanation' => 'owner mistyped']);
            $answers[] = $call('propose', ['action' => 'close_alert', 'alert_id' => $critical->id, 'reason' => 'Nigerian mobile address Samuel uses daily; likely mistyping.']);
            $answers[] = $call('propose', ['action' => 'close_alert', 'alert_id' => $critical->id, 'reason' => 'again']);

            return 'Waiting for approval.';
        });

        app(SecurityAgent::class)->runIfNeeded();

        $this->assertStringStartsWith('Refused', $answers[0]);
        $this->assertStringStartsWith('Refused', $answers[1]);
        $this->assertStringContainsString('Already waiting', $answers[3]);
        $this->assertNotContains('block_ip 105.118.0.18', $this->server->calls);
        $this->assertSame('open', $critical->refresh()->status);
        $this->assertSame(1, AgentProposal::query()->pending()->count());
    }

    public function test_a_person_approves_a_proposal_and_the_server_runner_gets_the_action_but_a_viewer_cannot(): void
    {
        $mailbox = $this->mailbox('old.box');
        $proposal = AgentProposal::create(['action' => 'suspend_all', 'mailbox_id' => $mailbox->id, 'reason' => 'Unused since 2018'])->refresh();
        $critical = $this->alert('critical');
        $closing = AgentProposal::create(['action' => 'close_alert', 'alert_id' => $critical->id, 'reason' => 'Owner mistyped'])->refresh();

        $viewer = User::factory()->create(['role' => 'viewer', 'two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($viewer)->withSession(['two_factor_passed' => $viewer->id]);
        Livewire::test(ListAgentProposals::class)->call('mountTableAction', 'approve', (string) $proposal->id)->call('callMountedTableAction');
        $this->assertSame('pending', $proposal->refresh()->status);

        $admin = User::factory()->create(['role' => 'admin', 'two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($admin)->withSession(['two_factor_passed' => $admin->id]);
        Livewire::test(ListAgentProposals::class)
            ->assertCanSeeTableRecords([$proposal, $closing])
            ->callTableAction('approve', $proposal)
            ->callTableAction('approve', $closing);

        $action = GuardAction::query()->sole();
        $this->assertSame(['suspend_all', $mailbox->id, $admin->id], [$action->type, $action->mailbox_id, $action->requested_by]);
        $this->assertSame(['approved', $action->id], [$proposal->refresh()->status, $proposal->guard_action_id]);
        $this->assertSame(['resolved', $admin->id], [$critical->refresh()->status, $critical->resolved_by]);
    }

    public function test_a_failed_run_is_recorded_and_its_alerts_are_tried_again_and_runs_a_day_are_capped(): void
    {
        $this->switchOn();
        app(Settings::class)->save(['agent_runs_per_day' => 2]);
        $alert = $this->alert('warning');
        $this->claudeWill(fn () => throw new \RuntimeException('API down'));

        $run = app(SecurityAgent::class)->runIfNeeded();
        $this->assertSame(['failed', 'API down'], [$run->status, $run->error]);
        $this->assertNull($alert->refresh()->agent_checked_at);

        $this->assertNotNull(app(SecurityAgent::class)->runIfNeeded());
        $this->assertNull(app(SecurityAgent::class)->runIfNeeded(), 'cap of 2 a day reached');

        GuardState::write('agent:requested', true);
        $this->assertNull(app(SecurityAgent::class)->runIfNeeded(), 'the cap also holds for Run now');
    }
}
