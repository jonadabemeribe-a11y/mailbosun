<?php

namespace Tests\Feature;

use App\Filament\Resources\BlockedIpResource\Pages\ListBlockedIps;
use App\Filament\Resources\IncomingMessageResource\Pages\ListIncomingMessages;
use App\Filament\Search\MailGuardSearch;
use App\Models\Alert;
use App\Models\BlockedIp;
use App\Models\IncomingMessage;
use App\Models\SenderRule;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\GlobalSearch\GlobalSearchResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create(['two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($user)->withSession(['two_factor_passed' => $user->id]);
        Filament::setCurrentPanel(Filament::getPanel('guard'));
    }

    public function test_every_list_can_be_searched_from_the_top_bar(): void
    {
        foreach (Filament::getResources() as $resource) {
            $this->assertNotEmpty($resource::getGloballySearchableAttributes(), "{$resource} is not in the top-bar search");
        }
    }

    public function test_an_ip_address_is_found_everywhere_it_appears_and_each_result_opens_its_list_searched_for_it(): void
    {
        $blocked = BlockedIp::create(['ip' => '217.76.139.77', 'country' => 'DE', 'reason' => 'Guessing passwords', 'level' => 1, 'source' => 'auto', 'blocked_at' => now()]);
        Alert::create(['severity' => 'warning', 'type' => 'brute_force', 'title' => 'Wrong passwords from 217.76.139.77', 'ip' => '217.76.139.77', 'status' => 'open']);
        $mail = IncomingMessage::create(['ip' => '217.76.139.77', 'from_address' => 'x@spam.example', 'status' => 'rejected', 'received_at' => now()]);
        IncomingMessage::create(['ip' => '8.8.8.8', 'from_address' => 'ok@friend.example', 'status' => 'inbox', 'received_at' => now()]);

        $categories = app(MailGuardSearch::class)->getResults('217.76.139')->getCategories();

        $this->assertEqualsCanonicalizing(['blocked addresses', 'alerts', 'incoming emails'], $categories->keys()->map(fn ($k) => strtolower($k))->all());
        $blockedResult = $categories->first(fn ($results, $name) => strtolower($name) === 'blocked addresses')->first();
        $this->assertStringContainsString('tableSearch=217.76.139.77', urldecode($blockedResult->url));

        Livewire::test(ListBlockedIps::class)->set('tableSearch', '217.76.139.77')->assertCanSeeTableRecords([$blocked]);
        Livewire::test(ListIncomingMessages::class)->set('tableSearch', 'x@spam.example')->assertCanSeeTableRecords([$mail])->assertCountTableRecords(1);
    }

    public function test_menu_pages_are_found_by_name_or_by_other_words_and_sender_rules_are_found(): void
    {
        SenderRule::create(['pattern' => '*@cantonfair.com', 'kind' => 'block', 'source' => 'auto']);

        $titles = fn (string $query) => app(MailGuardSearch::class)->getResults($query)->getCategories()
            ->map(fn ($results) => collect($results)->map(fn (GlobalSearchResult $r) => (string) $r->title)->all())->all();

        $this->assertContains('Settings', $titles('greylisting')['Menu']);
        $this->assertContains('Health', $titles('dkim')['Menu']);
        $this->assertContains('Blocked addresses', $titles('blocked')['Menu']);
        $this->assertSame(['*@cantonfair.com'], $titles('cantonfair')['Sender rules']);
    }
}
