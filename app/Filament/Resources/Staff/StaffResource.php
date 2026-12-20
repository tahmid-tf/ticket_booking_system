<?php

namespace App\Filament\Resources\Staff;

use App\Filament\Concerns\RestrictedToSuperAdmins;
use App\Filament\Resources\Staff\Pages\ManageStaff;
use App\Models\User;
use App\Support\Admin\StaffRoles;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * People with platform staff roles. Super admins only.
 */
class StaffResource extends Resource
{
    use RestrictedToSuperAdmins;

    protected static ?string $model = User::class;

    protected static ?string $slug = 'staff';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    public static function getNavigationGroup(): ?string
    {
        return __('Settings');
    }

    public static function getNavigationLabel(): string
    {
        return __('Admin staff');
    }

    public static function getModelLabel(): string
    {
        return __('staff member');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Staff');
    }

    /**
     * List accounts with platform staff roles. A role on an organizer's team alone does not
     * make someone a platform administrator.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereHas('roles', fn (Builder $roles) => $roles->whereIn('name', User::ADMIN_ROLES))->with('roles');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('email')->searchable(),
                TextColumn::make('roles.name')->label(__('Roles'))->badge()
                    ->state(fn (User $record) => $record->getRoleNames()->intersect(User::ADMIN_ROLES)->values()->all()),
                IconColumn::make('two_factor')->label(__('2FA'))->boolean()->state(fn (User $record) => $record->hasTwoFactorEnabled()),
            ])
            ->recordActions([
                Action::make('roles')
                    ->label(__('Edit roles'))
                    ->icon('heroicon-o-key')
                    ->fillForm(fn (User $record) => ['roles' => $record->getRoleNames()->intersect(User::ADMIN_ROLES)->values()->all()])
                    ->schema([CheckboxList::make('roles')->label(__('Roles'))->options(StaffRoles::options())->helperText(__('Untick everything to remove this person from staff.'))])
                    ->action(function (User $record, array $data, Action $action) {
                        try {
                            app(StaffRoles::class)->sync(auth()->user(), $record, $data['roles'] ?? []);
                        } catch (ValidationException $exception) {
                            Notification::make()->title(collect($exception->errors())->flatten()->first())->danger()->send();
                            $action->halt();
                        }

                        Notification::make()->title(__('Roles updated.'))->success()->send();
                    }),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ManageStaff::route('/')];
    }
}
