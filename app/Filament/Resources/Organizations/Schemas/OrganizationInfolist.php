<?php

namespace App\Filament\Resources\Organizations\Schemas;

use App\Models\Organization;
use App\Support\Money;
use App\Support\Payouts\PayoutLedger;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Show organization details and balances together. Reuse one ledger summary for all
 * balance fields on the page.
 */
class OrganizationInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $summaries = [];
        $summary = function (Organization $record) use (&$summaries): array {
            return $summaries[$record->id] ??= app(PayoutLedger::class)->summary($record);
        };

        return $schema
            ->components([
                Section::make(__('Organization'))
                    ->columns(2)
                    ->schema([
                        TextEntry::make('name'),
                        TextEntry::make('slug'),
                        TextEntry::make('email'),
                        TextEntry::make('phone'),
                        TextEntry::make('website')->placeholder('—'),
                        TextEntry::make('bio')->placeholder('—')->columnSpanFull(),
                    ]),
                Section::make(__('Money'))
                    ->columns(4)
                    ->schema([
                        TextEntry::make('balance')->label(__('Balance'))->state(fn (Organization $record) => Money::format($summary($record)['balance'])),
                        TextEntry::make('held')->label(__('Waiting to settle'))->state(fn (Organization $record) => Money::format($summary($record)['held'])),
                        TextEntry::make('in_payout')->label(__('In payouts'))->state(fn (Organization $record) => Money::format($summary($record)['in_payout'])),
                        TextEntry::make('available')->label(__('Available'))->state(fn (Organization $record) => Money::format($summary($record)['available'])),
                    ]),
                Section::make(__('Verification'))
                    ->columns(2)
                    ->schema([
                        TextEntry::make('kyc_status')->label(__('Status'))->badge(),
                        TextEntry::make('kyc_submitted_at')->label(__('Submitted'))->dateTime()->placeholder(__('Not submitted')),
                        TextEntry::make('legal_name')->placeholder('—'),
                        TextEntry::make('trade_licence')->placeholder('—'),
                        TextEntry::make('tin')->label(__('TIN'))->placeholder('—'),
                        TextEntry::make('bin')->label(__('BIN'))->placeholder('—'),
                        TextEntry::make('kyc_notes')->label(__('Rejection reason'))->placeholder('—')->columnSpanFull(),
                        ...collect(Organization::KYC_DOCUMENTS)->map(fn (string $document) => TextEntry::make("document_{$document}")
                            ->label(match ($document) {
                                'trade_licence' => __('Trade licence'),
                                'owner_nid' => __('Owner NID'),
                                'tin_certificate' => __('TIN certificate'),
                            })
                            ->state(fn (Organization $record) => $record->getFirstMedia("kyc_{$document}")?->file_name)
                            ->placeholder(__('Not uploaded'))
                            ->url(fn (Organization $record) => $record->hasMedia("kyc_{$document}") && auth()->user()->can('reviewKyc', $record)
                                ? route('admin.kyc.download', [$record, $document])
                                : null, shouldOpenInNewTab: true)
                            ->color('primary'))->all(),
                    ]),
            ]);
    }
}
