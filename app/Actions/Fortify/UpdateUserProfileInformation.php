<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

class UpdateUserProfileInformation implements UpdatesUserProfileInformation
{
    /**
     * Name, email and language. The phone number changes only through SMS verification.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function update(User $user, array $input): void
    {
        $input['email'] = filled($input['email'] ?? null) ? mb_strtolower($input['email']) : null;

        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
            'locale' => ['required', Rule::in(array_keys(config('brand.locales')))],
        ])->validateWithBag('updateProfileInformation');

        // A scanner or manager login keeps the name and email its organizer gave it.
        if ($user->isManagedAccount()) {
            $user->forceFill(['locale' => $input['locale']])->save();
            session()->put('locale', $input['locale']);

            return;
        }

        $emailChanged = $input['email'] !== $user->email;

        $user->forceFill([
            'name' => $input['name'],
            'email' => $input['email'],
            'locale' => $input['locale'],
            'email_verified_at' => $emailChanged ? null : $user->email_verified_at,
        ])->save();

        session()->put('locale', $input['locale']);
    }
}
