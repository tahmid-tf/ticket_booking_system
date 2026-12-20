<?php

namespace App\Filament\Resources\Staff\Pages;

use App\Filament\Resources\Staff\StaffResource;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Support\Admin\StaffRoles;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

/**
 * Grant platform roles to an existing account. Staff access to the panel also depends on
 * the current two-factor setting.
 */
class ManageStaff extends ManageRecords
{
    protected static string $resource = StaffResource::class;

    /**
     * Merge the selected roles with the account's existing staff roles so granting access
     * to another area preserves earlier assignments.
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('add')
                ->label(__('Add staff member'))
                ->icon('heroicon-o-user-plus')
                ->modalDescription(fn () => PlatformSetting::adminTwoFactorRequired()
                    ? __('They need an account already. They must turn on two-factor authentication before they can open the admin.')
                    : __('They need an account already.'))
                ->schema([
                    TextInput::make('email')->label(__('Email of an existing account'))->email()->required()->exists('users', 'email'),
                    CheckboxList::make('roles')->label(__('Roles'))->options(StaffRoles::options())->required(),
                ])
                ->action(function (array $data) {
                    $user = User::where('email', $data['email'])->firstOrFail();
                    app(StaffRoles::class)->sync(auth()->user(), $user, array_values(array_unique([...$user->getRoleNames()->intersect(User::ADMIN_ROLES)->all(), ...$data['roles']])));

                    Notification::make()->title(__(':name is now staff.', ['name' => $user->name]))->success()->send();
                }),
        ];
    }
}
