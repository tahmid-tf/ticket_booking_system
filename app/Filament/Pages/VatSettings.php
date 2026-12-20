<?php

namespace App\Filament\Pages;

use App\Filament\Support\ConfirmStep;
use App\Models\PlatformSetting;
use App\Models\TaxRule;
use App\Support\Admin\AdminMode;
use App\Support\Audit\AuditTrail;
use App\Support\Billing\FeeCalculator;
use App\Support\Money;
use BackedEnum;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

/**
 * Set the platform VAT rate on fees and choose whether to charge it. Each rate has a start
 * date so earlier rates remain available for past sales.
 */
class VatSettings extends Page implements HasTable
{
    use InteractsWithTable;

    /** The service charge the example on the page works with, in paisa. */
    private const EXAMPLE_SERVICE_CHARGE = 10_000;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static ?string $slug = 'vat';

    protected static ?int $navigationSort = 15;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasAnyRole(AdminMode::ROLES);
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Settings');
    }

    public static function getNavigationLabel(): string
    {
        return __('VAT');
    }

    public function getTitle(): string
    {
        return __('VAT');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Current VAT rate'))
                ->description(__('One rate for every organization. It is charged on our own fees, such as the service charge, never on ticket sales. On ticket orders it is taken from the organizer\'s payout.'))
                ->icon(Heroicon::OutlinedReceiptPercent)
                ->schema([
                    TextEntry::make('vat_status')
                        ->hiddenLabel()
                        ->state(fn () => PlatformSetting::vatEnabled() ? __('VAT is on') : __('VAT is off'))
                        ->badge()
                        ->color(fn () => PlatformSetting::vatEnabled() ? 'success' : 'gray')
                        ->icon(fn () => PlatformSetting::vatEnabled() ? Heroicon::CheckCircle : Heroicon::NoSymbol)
                        ->helperText(fn () => PlatformSetting::vatEnabled() ? null : __('New sales have no VAT, and VAT is not shown on them. The rate below is kept for when you turn it on again.')),
                    TextEntry::make('current_rate')
                        ->hiddenLabel()
                        ->state(fn () => self::percent(TaxRule::vatRateBps()))
                        ->size(TextSize::Large)
                        ->weight(FontWeight::Bold)
                        ->color(fn () => PlatformSetting::vatEnabled() ? null : 'gray')
                        ->helperText(fn () => ! PlatformSetting::vatEnabled() ? null : __('Example: :charge service charge × :rate = :vat VAT', [
                            'charge' => Money::format(self::EXAMPLE_SERVICE_CHARGE),
                            'rate' => self::percent(TaxRule::vatRateBps()),
                            'vat' => Money::format(FeeCalculator::applyBps(self::EXAMPLE_SERVICE_CHARGE, TaxRule::vatRateBps())),
                        ])),
                ])
                ->footerActions([$this->changeRateAction(), $this->toggleVatAction()]),
            EmbeddedTable::make(),
        ]);
    }

    /**
     * Show scheduled and historical rates alongside the current rate. A rate can be in
     * effect by date while VAT collection is switched off.
     */
    public function table(Table $table): Table
    {
        return $table
            ->query(TaxRule::query()->where('code', TaxRule::VAT))
            ->heading(__('All rates'))
            ->defaultSort('effective_from', 'desc')
            ->paginated(false)
            ->columns([
                TextColumn::make('rate_bps')->label(__('Rate'))->formatStateUsing(fn (int $state) => self::percent($state))->weight(FontWeight::SemiBold),
                TextColumn::make('effective_from')->label(__('Starts on'))->date('j M Y'),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->state(fn (TaxRule $record) => match (true) {
                        $record->isScheduled() => __('Scheduled'),
                        $record->is(TaxRule::inForce(TaxRule::VAT)) => PlatformSetting::vatEnabled() ? __('In use now') : __('Turned off'),
                        default => __('Past'),
                    })
                    ->badge()
                    ->color(fn (TaxRule $record) => match (true) {
                        $record->isScheduled() => 'warning',
                        $record->is(TaxRule::inForce(TaxRule::VAT)) && PlatformSetting::vatEnabled() => 'success',
                        default => 'gray',
                    }),
            ])
            ->recordActions([
                Action::make('remove')
                    ->label(__('Remove'))
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->visible(fn (TaxRule $record) => $record->isScheduled())
                    ->authorize(fn () => static::canAccess())
                    ->requiresConfirmation()
                    ->modalHeading(__('Remove this scheduled rate?'))
                    ->modalDescription(fn (TaxRule $record) => __('VAT will not change to :rate on :date.', ['rate' => self::percent($record->rate_bps), 'date' => self::day($record->effective_from)]))
                    ->modalSubmitActionLabel(__('Yes, remove'))
                    ->action(function (TaxRule $record): void {
                        $record->delete();
                        AuditTrail::recordPlatform(auth()->user(), 'admin.vat.remove', [
                            'rate' => self::percent($record->rate_bps),
                            'starts_on' => $record->effective_from->toDateString(),
                        ]);

                        Notification::make()->title(__('Scheduled rate removed.'))->success()->send();
                    }),
            ]);
    }

    /**
     * Compare the proposed rate with the one that would apply on the selected start date. A
     * future change may already be scheduled for that day.
     */
    public function changeRateAction(): Action
    {
        return Action::make('changeRate')
            ->label(__('Change VAT rate'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->authorize(fn () => static::canAccess())
            ->modalHeading(__('Change VAT rate'))
            ->modalSubmitActionLabel(__('Yes, save rate'))
            ->fillForm(fn () => ['starts_on' => TaxRule::today()->toDateString()])
            ->steps([
                Step::make('rate')->label(__('New rate'))->schema([
                    TextInput::make('rate')
                        ->label(__('New VAT rate'))
                        ->suffix('%')
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(100)
                        ->step(0.01)
                        ->required()
                        ->rule(fn (Get $get) => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                            $startsOn = blank($get('starts_on')) ? null : CarbonImmutable::parse($get('starts_on'));

                            if ($startsOn !== null && TaxRule::vatRateBps($startsOn) === self::typedBps($value)) {
                                $fail(__('VAT is already this rate on that date.'));
                            }
                        })
                        ->helperText(fn () => __('Now: :rate', ['rate' => self::percent(TaxRule::vatRateBps())])),
                    DatePicker::make('starts_on')
                        ->label(__('Starts on'))
                        ->required()
                        ->minDate(fn () => TaxRule::today()->toDateString())
                        ->helperText(__('Pick today to change it now, or a later date to schedule it.')),
                ]),
                ConfirmStep::make(function (Get $get) {
                    $startsOn = CarbonImmutable::parse($get('starts_on'));

                    return [
                        __('VAT rate') => self::percent(TaxRule::vatRateBps($startsOn)).' → '.self::percent(self::typedBps($get('rate'))),
                        __('Starts on') => self::day($startsOn),
                        __('Events already published') => __('Keep their rate'),
                    ];
                }, __('Events published from that day use the new rate. Events already published and paid orders never change.')),
            ])
            ->action(function (array $data): void {
                $startsOn = CarbonImmutable::parse($data['starts_on']);
                $before = TaxRule::vatRateBps($startsOn);
                $rule = TaxRule::setVat(self::typedBps($data['rate']), $startsOn);

                AuditTrail::recordPlatform(auth()->user(), 'admin.vat.update', [
                    'rate' => self::percent($before).' → '.self::percent($rule->rate_bps),
                    'starts_on' => $startsOn->toDateString(),
                ]);

                Notification::make()
                    ->title(match (true) {
                        ! PlatformSetting::vatEnabled() => __('Rate saved. It is used once you turn VAT on.'),
                        $rule->isScheduled() => __('VAT changes to :rate on :date.', ['rate' => self::percent($rule->rate_bps), 'date' => self::day($startsOn)]),
                        default => __('VAT is now :rate.', ['rate' => self::percent($rule->rate_bps)]),
                    })
                    ->success()
                    ->send();
            });
    }

    public function toggleVatAction(): Action
    {
        return Action::make('toggleVat')
            ->label(fn () => PlatformSetting::vatEnabled() ? __('Turn VAT off') : __('Turn VAT on'))
            ->icon(Heroicon::OutlinedPower)
            ->color(fn () => PlatformSetting::vatEnabled() ? 'danger' : 'success')
            ->outlined(fn () => PlatformSetting::vatEnabled())
            ->authorize(fn () => static::canAccess())
            ->requiresConfirmation()
            ->modalHeading(fn () => PlatformSetting::vatEnabled() ? __('Turn VAT off?') : __('Turn VAT on?'))
            ->modalDescription(fn () => PlatformSetting::vatEnabled()
                ? __('New sales will have no VAT, including for events already on sale, so organizers receive a little more. Orders already paid keep the VAT they were charged.')
                : __('New sales will have VAT again. Events use the rate saved when they were published (now :rate). Events published while VAT was off stay without VAT.', ['rate' => self::percent(TaxRule::vatRateBps())]))
            ->modalSubmitActionLabel(fn () => PlatformSetting::vatEnabled() ? __('Yes, turn off') : __('Yes, turn on'))
            ->action(function (): void {
                $enabled = ! PlatformSetting::vatEnabled();
                PlatformSetting::put(PlatformSetting::VAT_ENABLED, $enabled);
                AuditTrail::recordPlatform(auth()->user(), $enabled ? 'admin.vat.on' : 'admin.vat.off', ['rate' => self::percent(TaxRule::vatRateBps())]);

                Notification::make()
                    ->title($enabled ? __('VAT is on.') : __('VAT is off.'))
                    ->{$enabled ? 'success' : 'warning'}()
                    ->send();
            });
    }

    /**
     * Convert the percentage entered by staff to basis points. For example, 1.25 percent is
     * stored as 125.
     */
    private static function typedBps(int|float|string|null $percent): int
    {
        return (int) round((float) $percent * 100);
    }

    private static function percent(int $bps): string
    {
        return ($bps / 100).'%';
    }

    private static function day(CarbonInterface $date): string
    {
        return $date->translatedFormat('j M Y');
    }
}
