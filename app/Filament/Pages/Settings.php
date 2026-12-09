<?php

namespace App\Filament\Pages;

use App\Guard\Company;
use App\Guard\Countries;
use App\Guard\Edition;
use App\Guard\Settings as GuardSettings;
use App\Guard\Sms;
use App\Models\GuardState;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Throwable;

/** Who gets alerts, when accounts are locked, how phishing is handled, the password rule, and country blocking. */
class Settings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationGroup = 'System';

    protected static ?int $navigationSort = 9;

    protected static string $view = 'filament.pages.settings';

    /** @var array<string, mixed> */
    public array $data = [];

    /** Only admins see or change the settings. */
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    /** Other words people might search the menu with. @return list<string> */
    public static function searchKeywords(): array
    {
        return ['alerts', 'alert emails', 'auto lock', 'greylisting', 'spam line', 'spam score', 'spam digest', 'phishing', 'ceo fraud', 'invoice fraud', 'directors', 'password rule', 'two months', 'country blocking', 'automatic blocking', 'unused', 'history', 'report time', 'sms', 'text message', 'termii', 'ai agent', 'claude', 'was this you', 'login check', 'central dashboard', 'hub', 'msp', 'it support', 'api key'];
    }

    public function mount(GuardSettings $settings): void
    {
        $this->fillForm($settings);
    }

    public function form(Form $form): Form
    {
        // One tab per subject, so nothing is more than a click away; a field that fails to save opens its own tab.
        // Lite (one cPanel account, no root) hides what needs the server's logs or firewall.
        $lite = Edition::lite();

        return $form->statePath('data')->schema([
            Forms\Components\Tabs::make('settings')->persistTabInQueryString()->contained(false)->tabs([
                Forms\Components\Tabs\Tab::make($lite ? 'Alerts' : 'Alerts and logins')->icon('heroicon-o-bell-alert')->schema([
                    Forms\Components\Section::make('Alerts')->description('Critical alerts are emailed straight away; everything else is in the morning report.')->columns(2)->schema([
                        Forms\Components\TagsInput::make('alert_emails')->label('Send alerts and the daily report to')->placeholder('Add an email and press Enter')
                            ->nestedRecursiveRules(['email'])->required()->columnSpanFull(),
                        Forms\Components\Select::make('daily_report_hour')->label('Daily report at ('.Company::zoneLabel().' time)')
                            ->options(collect(range(0, 23))->mapWithKeys(fn ($h) => [$h => now()->setTime($h, 0)->format('g:i a')])->all())->required(),
                    ]),

                    Forms\Components\Section::make($lite ? 'Unused accounts' : 'Intruders')->columns(2)->schema([
                        Forms\Components\Toggle::make('auto_lock')->hidden($lite)->label('Lock accounts automatically on critical alerts')
                            ->helperText('Mass sending, a password guessed, or a login from a blocked country. The account is logged out everywhere; mail still arrives.')->columnSpanFull(),
                        Forms\Components\Toggle::make('login_check_enabled')->hidden($lite)->label('Ask staff "Was this you?" after an unusual sign-in')->columnSpanFull()
                            ->helperText('A first sign-in from abroad, two countries at once, or too far to travel: the person gets an email with "Yes, it was me" and "No". "No" raises a critical alert and, with the switches above and under Blocking on, locks the account and blocks the address.'),
                        Forms\Components\TextInput::make('send_limit_per_hour')->hidden($lite)->label('Lock when an account sends more than (emails per hour)')->numeric()->minValue(10)->required(),
                        Forms\Components\TextInput::make('external_recipients_per_hour')->hidden($lite)->label('…or emails more than (outside people per hour)')->numeric()->minValue(10)->required(),
                        Forms\Components\TextInput::make('failed_logins_per_ip')->hidden($lite)->label('Warn when one address gets this many wrong passwords in 15 minutes')->numeric()->minValue(3)->required(),
                        Forms\Components\TextInput::make('failed_logins_per_account')->hidden($lite)->label('Warn when one account gets this many wrong passwords in an hour')->numeric()->minValue(3)->required(),
                        Forms\Components\TextInput::make('unused_after_days')->label('Call an account unused after (days of unopened mail)')->numeric()->minValue(14)->required()
                            ->helperText('Listed under Accounts, filter "Looks unused", and in a weekly note. Nobody notices when an unused account is taken over.'),
                        Forms\Components\TagsInput::make('home_countries')->hidden($lite)->label('Home countries (2-letter codes)')->helperText('Logins from anywhere else are flagged. '.(($home = Company::homeCountry()) ? $home.' is '.Countries::name($home).'.' : 'Use 2-letter codes, e.g. GB, US, NG.'))
                            ->nestedRecursiveRules(['size:2', 'alpha'])->required(),
                        Forms\Components\TagsInput::make('trusted_networks')->hidden($lite)->label('Mail services that fetch mail for staff')
                            ->helperText('Logins from these (checked by reverse DNS) are not treated as strangers, e.g. outlook.com when someone reads their mail in Outlook.com.'),
                    ]),

                    Forms\Components\Section::make('Country blocking')->hidden($lite)->description('Off for now. When on, a login from a country not on the list locks the account at once.')->columns(2)->schema([
                        Forms\Components\Toggle::make('country_blocking_enabled')->label('Block logins from countries not on the list')->columnSpanFull(),
                        Forms\Components\TagsInput::make('allowed_countries')->label('Allowed countries (2-letter codes)')->nestedRecursiveRules(['size:2', 'alpha']),
                        Forms\Components\Placeholder::make('exceptions')->label('People allowed anywhere')
                            ->content('Set per person on Accounts → Edit details → "Allowed to log in from any country" (for staff who travel).'),
                    ]),

                ]),

                Forms\Components\Tabs\Tab::make('Spam and phishing')->icon('heroicon-o-funnel')->schema([
                    Forms\Components\Section::make('Spam protection')->description('The watcher applies these switches to the mail server within a minute.')->columns(2)->schema([
                        Forms\Components\Toggle::make('manage_protections')->label("Let MailBosun change the server's spam settings")->columnSpanFull()->live()
                            ->helperText('Off: greylisting and the spam score stay as they are on the server, and the two settings below are not applied.'),
                        Forms\Components\Toggle::make('greylisting_enabled')->hidden($lite)->label('Greylisting')->disabled(fn (Forms\Get $get) => ! $get('manage_protections'))
                            ->helperText('The first email from a server never seen before is delayed 5–30 minutes; most spam robots never retry. Google, Microsoft and other big providers are never delayed.'),
                        Forms\Components\TextInput::make('spam_score_line')->label('Send to Spam at a score of')->disabled(fn (Forms\Get $get) => ! $get('manage_protections'))->numeric()->minValue(2)->maxValue(10)->step(0.5)->required()
                            ->helperText('Lower catches more junk but sends some genuine mail to Spam (it is kept there, not lost). 4 is strict, 5 is the usual.'),
                        Forms\Components\Toggle::make('phishing_auto_block')->label('Act on very likely phishing by itself')->columnSpanFull()
                            ->helperText('Score 80 or more: moved to Spam and the sender\'s domain blocked (just the address for Gmail and similar). Shown on the screen so you can undo.'),
                        Forms\Components\Toggle::make('spam_digest_enabled')->label('Send staff a daily list of their Spam')->columnSpanFull()
                            ->helperText('Each morning at the daily report time, everyone with new mail in their Spam folder gets the list with a "Not spam" button that puts an email back in their Inbox. Nobody with an empty Spam folder is emailed.'),
                        Forms\Components\Placeholder::make('always_on')->hidden($lite)->label('Always on at the server')->columnSpanFull()->content(new HtmlString(
                            '✅ Antivirus (ClamAV): emails carrying a virus are refused &nbsp;·&nbsp; ✅ Fakes of '.e(Company::domain()).' from outside are refused &nbsp;·&nbsp; ✅ SpamCop blocklist &nbsp;·&nbsp; ✅ Program attachments (.exe, .js, .scr…) refused &nbsp;·&nbsp; ✅ Web-page and disk-image attachments (.html, .svg, .iso) sent to Spam'
                            .'<br>⏸ Spamhaus blocklist: needs a free Spamhaus DQS key (register at spamhaus.com), then it can be switched on'
                        )),
                    ]),

                    Forms\Components\Section::make('Phishing')->columns(2)->schema([
                        Forms\Components\Radio::make('phishing_mode')->label('When a phishing email arrives')->options([
                            'report' => 'Report it here and leave it in the Inbox',
                            'move' => 'Move it to the Spam folder straight away',
                        ])->required()->columnSpanFull(),
                        Forms\Components\TextInput::make('phishing_threshold')->label('Flag emails scoring at least')->numeric()->minValue(20)->maxValue(200)->required()
                            ->helperText('50 is a good start. Lower catches more but also flags some genuine mail.'),
                        Forms\Components\TagsInput::make('trusted_sender_domains')->label('Never flag mail from these domains')->placeholder('e.g. accessbankplc.com'),
                        Forms\Components\TagsInput::make('related_domains')->label('Sister companies\' domains')
                            ->helperText('Not treated as look-alikes of the company\'s own domain, and their staff names are expected.'),
                        Forms\Components\TagsInput::make('executive_names')->label('Directors and managers')->placeholder('e.g. Chidi Eze')->columnSpanFull()
                            ->helperText('Fraudsters copy these names onto outside addresses to ask staff for payments ("CEO fraud"). Mail in one of these names from outside the company is flagged straight away.'),
                    ]),

                ]),

                Forms\Components\Tabs\Tab::make('Blocking')->hidden($lite)->icon('heroicon-o-no-symbol')->schema([
                    Forms\Components\Section::make('Automatic blocking')->description('Attackers are blocked at the firewall: 24 hours the first time, 7 days the second, for good the third. Addresses staff logged in from in the last 30 days, Outlook.com/Gmail and the company\'s own servers are never blocked.')->columns(3)->schema([
                        Forms\Components\Toggle::make('auto_block_ips')->label('Block attacking addresses automatically')->columnSpanFull(),
                        Forms\Components\TextInput::make('block_after_failed_logins')->label('Wrong passwords in 15 minutes')->numeric()->minValue(3)->required(),
                        Forms\Components\TextInput::make('block_after_accounts_tried')->label('…or accounts tried in 15 minutes')->numeric()->minValue(2)->required(),
                        Forms\Components\TextInput::make('block_after_refusals_per_hour')->label('…or emails refused in an hour')->numeric()->minValue(3)->required(),
                        Forms\Components\Toggle::make('smart_greylisting')->label('Smart greylisting: never delay a sender that proved genuine')->columnSpanFull(),
                        Forms\Components\Toggle::make('reputation_auto_block')->label('Block domains that send nearly only junk')->helperText('5 or more emails in 30 days, 90% or more spam, refused or phishing.'),
                        Forms\Components\Toggle::make('reputation_auto_trust')->label('Trust domains that send only genuine mail')->helperText('5 or more delivered, none spam or phishing. Only counts when SPF/DKIM prove it is them.'),
                    ]),

                    Forms\Components\Section::make('Outgoing mail')->description('From the Deliveries list: is our own mail getting through?')->columns(2)->schema([
                        Forms\Components\TextInput::make('bounce_alert_min')->label('Warn when an account has at least this many bounces in a day')->numeric()->minValue(1)->required(),
                        Forms\Components\TextInput::make('bounce_alert_rate')->label('…and they are at least this % of what it sent')->numeric()->minValue(1)->maxValue(100)->suffix('%')->required()
                            ->helperText('Other servers refusing our mail as spam, and mail stuck for over 6 hours, are always reported.'),
                    ]),

                ]),

                Forms\Components\Tabs\Tab::make('Passwords')->icon('heroicon-o-key')->schema([
                    Forms\Components\Section::make('Email passwords')->description('Personal accounts only; shared and exempt accounts are left out.')->columns(3)->schema([
                        Forms\Components\Toggle::make('rotation_enabled')->label('Make staff change their email password regularly')->columnSpanFull()
                            ->helperText(fn (GuardSettings $settings) => $settings->get('rotation_started_on') ? 'Started on '.$settings->get('rotation_started_on').'.' : 'When switched on, everyone first gets the grace period below.'),
                        Forms\Components\TextInput::make('rotation_days')->label('Every (days)')->numeric()->minValue(14)->required()->helperText('60 is about 2 months.'),
                        Forms\Components\TextInput::make('rotation_reminder_days')->label('Start reminding (days before)')->numeric()->minValue(1)->required(),
                        Forms\Components\TextInput::make('rotation_grace_days')->label('Grace when first switched on (days)')->numeric()->minValue(0)->required(),
                    ]),

                ]),

                Forms\Components\Tabs\Tab::make('Text messages')->icon('heroicon-o-chat-bubble-left-ellipsis')->schema([
                    Forms\Components\Section::make('Text messages')->description('Critical alerts by SMS through Termii (termii.com), as well as email and push. Termii charges per text.')->columns(2)->schema([
                        Forms\Components\Toggle::make('sms_enabled')->label('Text critical alerts')->columnSpanFull(),
                        Forms\Components\TagsInput::make('sms_numbers')->label('Phone numbers')->placeholder('e.g. 0803 123 4567, then Enter')->columnSpanFull()
                            ->nestedRecursiveRules(['regex:/^\+?[\d\s\-()]{10,20}$/'])
                            ->helperText('Nigerian numbers can start with 0; they are saved as 234...'),
                        Forms\Components\Toggle::make('sms_warnings')->label('Text warnings too')->helperText('Off: only critical alerts (an account locked, mass sending, a guessed password).'),
                        Forms\Components\TextInput::make('sms_per_hour')->label('At most (texts an hour)')->numeric()->minValue(1)->maxValue(60)->required()
                            ->helperText('A storm of alerts cannot use up the credit; the rest still go by email and push.'),
                        Forms\Components\TextInput::make('termii_api_key')->label('Termii API key')->password()->autocomplete('off')
                            ->placeholder(fn (GuardSettings $settings) => $settings->get('termii_api_key') ? 'Saved (type a new one to replace it)' : 'From your Termii dashboard')
                            ->helperText('Never shown again once saved.'),
                        Forms\Components\TextInput::make('termii_sender_id')->label('Sender ID')->maxLength(11)->placeholder('e.g. '.str(Company::name())->replaceMatches('/[^A-Za-z0-9]/', '')->limit(11, ''))
                            ->helperText('The name the text comes from, as registered (and approved) in Termii.'),
                        Forms\Components\Radio::make('termii_channel')->label('Route')->options([
                            'dnd' => 'DND route: reaches numbers on Do-Not-Disturb (most Nigerian lines); needs an approved sender ID',
                            'generic' => 'Generic route: any sender ID, but not delivered to DND numbers',
                        ])->required()->columnSpanFull(),
                        Forms\Components\TextInput::make('termii_base_url')->label('Termii API address')->url()->required()->columnSpanFull()
                            ->helperText('Shown in your Termii dashboard; usually https://v3.api.termii.com.'),
                        Forms\Components\Actions::make([
                            Forms\Components\Actions\Action::make('test_sms')->label('Save and send a test text')->icon('heroicon-o-chat-bubble-left-ellipsis')
                                ->action(fn () => $this->sendTestSms()),
                        ])->columnSpanFull(),
                    ]),

                ]),

                Forms\Components\Tabs\Tab::make('AI agent')->icon('heroicon-o-sparkles')->schema([
                    Forms\Components\Section::make('AI agent')->description('Claude investigates new warnings and critical alerts. It blocks clear attackers (up to 30 days) and closes warnings it has explained by itself; anything that affects staff waits on the AI agent page for your approval. Billed by Anthropic per use.')->columns(2)->schema([
                        Forms\Components\Toggle::make('agent_enabled')->label('Let the AI agent investigate new alerts')->columnSpanFull(),
                        Forms\Components\TextInput::make('anthropic_api_key')->label('Claude API key')->password()->autocomplete('off')
                            ->placeholder(fn (GuardSettings $settings) => $settings->get('anthropic_api_key') ? 'Saved (type a new one to replace it)' : 'From console.anthropic.com, starts sk-ant-')
                            ->helperText('Never shown again once saved.'),
                        Forms\Components\TextInput::make('agent_model')->label('Model')->required()->helperText('claude-opus-5-5 unless you choose otherwise.'),
                        Forms\Components\TextInput::make('agent_runs_per_day')->label('At most (investigations a day)')->numeric()->minValue(1)->maxValue(200)->required()
                            ->helperText('A ceiling on cost. Nothing runs while there is nothing new.'),
                        Forms\Components\Actions::make([
                            Forms\Components\Actions\Action::make('run_agent')->label('Save and run the agent now')->icon('heroicon-o-sparkles')
                                ->action(fn () => $this->requestAgentRun()),
                        ])->columnSpanFull(),
                    ]),

                ]),

                Forms\Components\Tabs\Tab::make('Central dashboard')->icon('heroicon-o-server-stack')->schema([
                    Forms\Components\Section::make('Report to a central dashboard')
                        ->description('For an IT support company looking after several servers: this server sends its grade, alert counts and the titles of open alerts to their MailBosun every 5 minutes. No email contents, passwords or access to this server are sent.')
                        ->columns(2)->schema([
                            Forms\Components\TextInput::make('hub_url')->label('Dashboard address')->placeholder('https://security.your-it-company.com')
                                ->url()->rule('starts_with:https://')->validationMessages(['starts_with' => "Use the dashboard's https:// address."])
                                ->helperText('Leave empty to stop reporting.'),
                            Forms\Components\TextInput::make('hub_token')->label("This server's key")->password()->autocomplete('off')
                                ->placeholder(fn (GuardSettings $settings) => $settings->get('hub_token') ? 'Saved (type a new one to replace it)' : "Starts mbh_, from the dashboard's Servers page"),
                            Forms\Components\Placeholder::make('hub_last')->label('Last report')->columnSpanFull()
                                ->content(function () {
                                    $last = GuardState::read('hub:last');

                                    return $last ? ($last['ok'] ? '✅ ' : '⚠️ ').$last['result'].', '.Carbon::parse($last['at'])->diffForHumans() : 'Not sent yet: it goes within 5 minutes of saving an address and key.';
                                }),
                        ]),
                ]),

                Forms\Components\Tabs\Tab::make('History')->icon('heroicon-o-archive-box')->schema([
                    Forms\Components\Section::make('History')->schema([
                        Forms\Components\TextInput::make('keep_days')->label('Keep logins and sent-mail records for (days)')->numeric()->minValue(30)->required(),
                    ]),
                ]),
            ]),
        ]);
    }

    public function save(GuardSettings $settings): void
    {
        abort_unless(static::canAccess(), 403);
        $data = $this->form->getState();
        // Fields hidden in Lite are not in $data and must keep their saved values.
        foreach (['home_countries', 'allowed_countries'] as $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }
            $data[$key] = array_values(array_unique(array_map('strtoupper', (array) ($data[$key] ?? []))));
        }
        foreach (['trusted_networks', 'trusted_sender_domains', 'related_domains', 'alert_emails'] as $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }
            $data[$key] = array_values(array_unique(array_map(fn ($v) => strtolower(trim($v)), (array) ($data[$key] ?? []))));
        }
        $data['executive_names'] = array_values(array_unique(array_filter(array_map(fn ($v) => trim((string) $v), (array) ($data['executive_names'] ?? [])))));
        if (! empty($data['rotation_enabled']) && ! $settings->get('rotation_started_on')) {
            $data['rotation_started_on'] = today()->toDateString();
        }
        if (empty($data['rotation_enabled'])) {
            $data['rotation_started_on'] = null;
        }
        // The key is never sent back to the browser, so an empty box means "keep the saved one".
        $data['hub_url'] = rtrim(trim((string) ($data['hub_url'] ?? '')), '/');
        foreach (['termii_api_key', 'anthropic_api_key', 'hub_token'] as $key) {
            if (trim((string) ($data[$key] ?? '')) === '') {
                unset($data[$key]);
            }
        }
        $data['sms_numbers'] = array_values(array_unique(array_filter(array_map(fn ($n) => Sms::normalise((string) $n), (array) ($data['sms_numbers'] ?? [])))));
        $data['termii_sender_id'] = trim((string) ($data['termii_sender_id'] ?? ''));

        $settings->save($data);
        $this->fillForm($settings);
        Notification::make()->title('Settings saved')->body('The watcher uses them from its next check (within a minute).')->success()->send();
        $this->dispatch('settings-saved');
    }

    /** Saves, then texts every number on the list, saying whether Termii took it. */
    public function sendTestSms(): void
    {
        $this->save(app(GuardSettings::class));
        $settings = app(GuardSettings::class)->fresh();
        $numbers = (array) $settings->get('sms_numbers');
        if ($numbers === []) {
            Notification::make()->title('Add a phone number first')->warning()->send();

            return;
        }
        try {
            foreach ($numbers as $number) {
                app(Sms::class)->send($number, config('guard.company').' MailBosun: test text. Critical alerts will come like this.');
            }
            Notification::make()->title('Test text sent to '.implode(', ', $numbers))->body('It should arrive within a minute. If not, check the route and sender ID in Termii.')->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title('The test text was not sent')->body($e->getMessage())->danger()->persistent()->send();
        }
    }

    /** Saves, then asks the server runner to start an investigation within 5 minutes. */
    public function requestAgentRun(): void
    {
        $this->save(app(GuardSettings::class));
        $settings = app(GuardSettings::class)->fresh();
        if (! $settings->get('agent_enabled') || ! $settings->get('anthropic_api_key')) {
            Notification::make()->title('Switch the agent on and save a Claude API key first')->warning()->send();

            return;
        }
        GuardState::write('agent:requested', true);
        Notification::make()->title('The agent will start within 5 minutes')->body('Its findings appear on the AI agent page.')->success()->send();
    }

    /** Fills the form with the saved settings, never the saved keys themselves. */
    private function fillForm(GuardSettings $settings): void
    {
        $this->form->fill([...$settings->fresh()->all(), 'termii_api_key' => '', 'anthropic_api_key' => '', 'hub_token' => '']);
    }
}
