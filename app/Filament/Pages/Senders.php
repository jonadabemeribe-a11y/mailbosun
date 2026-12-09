<?php

namespace App\Filament\Pages;

use App\Guard\SenderReputation;
use App\Models\SenderRule;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

/**
 * Sender reputation: the rules (blocked senders go to Spam; trusted ones are never
 * treated as spam when SPF/DKIM prove it is them) and each sending domain's record.
 * Changes reach the spam filter within two minutes.
 */
class Senders extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationIcon = 'heroicon-o-scale';

    protected static ?string $navigationGroup = 'Threats';

    protected static ?string $navigationLabel = 'Senders';

    protected static ?string $title = 'Sender reputation';

    protected static ?int $navigationSort = 4;

    protected static string $view = 'filament.pages.senders';

    /** Other words people might search the menu with. @return list<string> */
    public static function searchKeywords(): array
    {
        return ['sender reputation', 'block sender', 'trust sender', 'domains', 'spam senders'];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(SenderRule::query())
            ->heading('Rules')
            ->description('Blocked: their mail goes to Spam. Trusted: mail they really sent (proved by SPF/DKIM) is never treated as spam.')
            ->defaultSort('updated_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('pattern')->label('Sender')->searchable()->formatStateUsing(fn (string $state) => str_starts_with($state, '*@') ? 'anyone @'.substr($state, 2) : $state),
                Tables\Columns\TextColumn::make('kind')->label('Rule')->badge()->formatStateUsing(fn (string $state) => $state === 'block' ? 'Blocked' : 'Trusted')
                    ->color(fn (string $state) => $state === 'block' ? 'danger' : 'success'),
                Tables\Columns\TextColumn::make('reason')->wrap()->limit(80)->visibleFrom('md'),
                Tables\Columns\TextColumn::make('source')->label('By')->formatStateUsing(fn (string $state) => $state === 'auto' ? 'MailBosun' : 'Hand')->visibleFrom('md'),
                Tables\Columns\TextColumn::make('updated_at')->label('Since')->since(),
            ])
            ->filters([Tables\Filters\SelectFilter::make('kind')->label('Rule')->options(['block' => 'Blocked', 'trust' => 'Trusted'])])
            ->actions([
                Tables\Actions\Action::make('remove')->label('Remove')->icon('heroicon-o-x-mark')->color('gray')->requiresConfirmation()
                    ->action(function (SenderRule $record) {
                        $record->delete();
                        Notification::make()->title('Rule removed')->body('The spam filter is updated within two minutes.')->success()->send();
                    }),
            ])
            ->headerActions([
                $this->ruleAction('block', 'Block a sender', 'danger', 'heroicon-o-no-symbol'),
                $this->ruleAction('trust', 'Trust a sender', 'success', 'heroicon-o-shield-check'),
            ]);
    }

    private function ruleAction(string $kind, string $label, string $color, string $icon): Tables\Actions\Action
    {
        return Tables\Actions\Action::make($kind)->label($label)->color($color)->icon($icon)
            ->form([
                Forms\Components\TextInput::make('sender')->label('Email address or domain')->required()->placeholder('scam@example.com or example.com')
                    ->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                        if ($this->pattern((string) $value) === null) {
                            $fail('Type an email address (name@example.com) or a domain (example.com).');
                        }
                    }),
                Forms\Components\TextInput::make('reason')->label('Why')->maxLength(200),
            ])
            ->action(function (array $data) use ($kind) {
                $pattern = $this->pattern($data['sender']);
                $domain = ltrim(strstr($pattern, '@'), '@');
                if ($kind === 'block' && str_starts_with($pattern, '*@') && in_array($domain, SenderReputation::SHARED, true)) {
                    Notification::make()->title("Not blocked: everyone @{$domain} would be blocked")->body('Block the single address instead.')->danger()->send();

                    return;
                }
                SenderRule::query()->updateOrCreate(['pattern' => $pattern], ['kind' => $kind, 'source' => 'manual', 'reason' => $data['reason'] ?: null, 'requested_by' => auth()->id()]);
                Notification::make()->title(($kind === 'block' ? 'Blocked ' : 'Trusted ').$pattern)->body('The spam filter is updated within two minutes.')->success()->send();
            });
    }

    /** "name@example.com" stays as it is; "example.com" or "@example.com" becomes "*@example.com". */
    private function pattern(string $input): ?string
    {
        $input = strtolower(trim($input));
        if (preg_match('/^[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}$/', $input)) {
            return $input;
        }
        $domain = ltrim(preg_replace('/^\*?@/', '', $input), '.');

        return preg_match('/^[a-z0-9.\-]+\.[a-z]{2,}$/', $domain) ? '*@'.$domain : null;
    }

    public function domainRule(string $domain, string $kind): void
    {
        abort_unless((bool) auth()->user()?->canAct(), 403);
        $domain = strtolower($domain);
        if (! preg_match('/^[a-z0-9.\-]+\.[a-z]{2,}$/', $domain) || in_array($domain, SenderReputation::SHARED, true)) {
            return;
        }
        if ($kind === 'clear') {
            SenderRule::query()->where('pattern', '*@'.$domain)->delete();
        } else {
            SenderRule::query()->updateOrCreate(['pattern' => '*@'.$domain], ['kind' => $kind === 'block' ? 'block' : 'trust', 'source' => 'manual', 'reason' => 'From the reputation list', 'requested_by' => auth()->id()]);
        }
        Notification::make()->title('Saved')->body('The spam filter is updated within two minutes.')->success()->send();
    }

    protected function getViewData(): array
    {
        return ['domains' => app(SenderReputation::class)->domains()->take(60)->values(), 'shared' => SenderReputation::SHARED];
    }
}
