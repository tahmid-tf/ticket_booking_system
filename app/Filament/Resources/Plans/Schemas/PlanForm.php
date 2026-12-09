<?php

namespace App\Filament\Resources\Plans\Schemas;

use App\Filament\Support\BillingFields;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class PlanForm
{
    /**
     * On/off features shown on pricing pages and checked by the app.
     */
    public const FEATURE_FLAGS = [
        'free_events' => 'Free events at 0%',
        'email_tickets' => 'Email tickets',
        'sms_tickets' => 'SMS tickets',
        'scanner_app' => 'Scanner app',
        'seat_maps' => 'Seat maps',
        'promo_codes' => 'Promo codes',
        'wallet_passes' => 'Wallet passes',
        'custom_branding' => 'Custom branding',
        'waiting_room' => 'Waiting room',
        'weekly_payouts' => 'Weekly payouts',
        'api' => 'API access',
        'dedicated_manager' => 'Dedicated manager',
        'onsite_staff' => 'On-site staff',
        'printed_tickets' => 'Printed tickets',
    ];

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Plan'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')->required()->maxLength(60),
                        TextInput::make('slug')->required()->alphaDash()->maxLength(60)
                            ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule)
                            ->disabledOn('edit')
                            ->helperText(__('Used in links and code. Cannot change after creation.')),
                        Textarea::make('description')->columnSpanFull()->maxLength(255),
                        TextInput::make('sort_order')->numeric()->default(0)->required(),
                        TextInput::make('payout_delay_days')->label(__('Payout delay (days after event)'))->numeric()->minValue(0)->maxValue(60)->default(5)->required(),
                        Toggle::make('is_public')->label(__('Shown on the pricing page'))->default(true),
                        Toggle::make('is_active')->label(__('Can be chosen'))->default(true),
                    ]),
                Section::make(__('Price and commission'))
                    ->description(__('Changes apply to new sales only. Orders keep the rates they were sold at.'))
                    ->columns(3)
                    ->schema([
                        BillingFields::money('monthly_price')->label(__('Monthly price'))->default(0)->required(),
                        BillingFields::money('per_event_price')->label(__('Per-event price'))->helperText(__('Set only for pay-per-event plans.')),
                        BillingFields::percent('commission_bps')->label(__('Base commission'))->required(),
                        BillingFields::money('per_ticket_fixed')->label(__('Fixed fee per paid ticket'))->default(0)->required(),
                        BillingFields::money('per_ticket_cap')->label(__('Fee cap per ticket'))->helperText(__('Leave empty for no cap.')),
                    ]),
                Section::make(__('Volume tiers'))
                    ->description(__('The commission for an event is picked by its expected attendees. Without a matching tier the base commission applies.'))
                    ->schema([
                        Repeater::make('commissionTiers')
                            ->relationship()
                            ->hiddenLabel()
                            ->columns(3)
                            ->orderColumn(false)
                            ->addActionLabel(__('Add tier'))
                            ->schema([
                                TextInput::make('min_attendees')->numeric()->minValue(0)->required(),
                                TextInput::make('max_attendees')->numeric()->minValue(0)->gte('min_attendees')->placeholder(__('No limit')),
                                BillingFields::percent('commission_bps')->label(__('Commission'))->required(),
                            ]),
                    ]),
                Section::make(__('Features'))
                    ->columns(3)
                    ->schema([
                        ...collect(self::FEATURE_FLAGS)->map(fn (string $label, string $key) => Toggle::make("features.{$key}")->label(__($label)))->values()->all(),
                        TextInput::make('features.sms_included')->label(__('SMS included per month'))->numeric()->minValue(0),
                        TextInput::make('features.team_members')->label(__('Team members'))->numeric()->minValue(1)->placeholder(__('Unlimited')),
                    ]),
            ]);
    }
}
