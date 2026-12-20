<?php

namespace App\Filament\Resources\Organizations;

use App\Enums\KycStatus;
use App\Filament\Concerns\TranslatesModelLabels;
use App\Filament\Resources\Organizations\Pages\ListOrganizations;
use App\Filament\Resources\Organizations\Pages\ViewOrganization;
use App\Filament\Resources\Organizations\Schemas\OrganizationInfolist;
use App\Models\Organization;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * Find an organization, open its dashboard, set its fees or review its verification
 * documents.
 */
class OrganizationResource extends Resource
{
    use TranslatesModelLabels;

    protected static ?string $model = Organization::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationGroup(): ?string
    {
        return __('Organizations');
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = Organization::where('kyc_status', KycStatus::Pending)->whereNotNull('kyc_submitted_at')->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('Waiting for verification');
    }

    public static function infolist(Schema $schema): Schema
    {
        return OrganizationInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('events')->with(['members' => fn ($members) => $members->wherePivot('role', 'owner')]))
            ->columns([
                TextColumn::make('name')
                    ->searchable(['name', 'slug', 'email', 'phone'])
                    ->sortable()
                    ->weight('bold')
                    ->description(fn (Organization $record) => $record->email),
                TextColumn::make('owner')
                    ->label(__('Owner'))
                    ->state(fn (Organization $record) => $record->members->first()?->name)
                    ->description(fn (Organization $record) => $record->members->first()?->email)
                    ->placeholder('—'),
                TextColumn::make('kyc_status')->label(__('Verification'))->badge()->sortable(),
                TextColumn::make('events_count')->label(__('Events'))->sortable()->alignEnd(),
                TextColumn::make('service_charge')
                    ->label(__('Service charge'))
                    ->state(fn (Organization $record) => Money::format($record->serviceCharge()))
                    ->description(fn (Organization $record) => $record->service_charge === null ? __('Default') : __('Custom'))
                    ->alignEnd(),
                TextColumn::make('gateway_fee_bps')
                    ->label(__('Gateway fee'))
                    ->state(fn (Organization $record) => ($record->gatewayFeeBps() / 100).'%')
                    ->description(fn (Organization $record) => $record->gateway_fee_bps === null ? __('Default') : __('Custom'))
                    ->alignEnd(),
                TextColumn::make('created_at')->label(__('Joined'))->date()->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('kyc_status')->label(__('Verification'))->options(KycStatus::class),
                TernaryFilter::make('custom_fees')
                    ->label(__('Fees'))
                    ->trueLabel(__('Custom fees'))
                    ->falseLabel(__('Default fees'))
                    ->queries(
                        true: fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereNotNull('service_charge')->orWhereNotNull('gateway_fee_bps')),
                        false: fn (Builder $query) => $query->whereNull('service_charge')->whereNull('gateway_fee_bps'),
                    ),
                TrashedFilter::make(),
            ])
            ->recordUrl(fn (Organization $record) => static::getUrl('view', ['record' => $record]))
            ->recordActions([
                OrganizationActions::open(),
                ActionGroup::make([
                    ViewAction::make(),
                    OrganizationActions::fees(),
                    OrganizationActions::approveKyc(),
                    OrganizationActions::rejectKyc(),
                ]),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrganizations::route('/'),
            'view' => ViewOrganization::route('/{record}'),
        ];
    }

    /**
     * Allow the admin details page to find a soft-deleted organization when staff open its
     * record directly.
     */
    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}
