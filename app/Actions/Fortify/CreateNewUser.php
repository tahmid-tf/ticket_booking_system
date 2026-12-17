<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Rules\BangladeshPhone;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Register with a Bangladeshi mobile number (verified by SMS code next)
     * and an optional email address. The password is optional too: sign-in
     * also works by SMS code, and one can be added later in settings.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        $input['phone'] = PhoneNumber::normalize($input['phone'] ?? null) ?? ($input['phone'] ?? null);
        $input['email'] = filled($input['email'] ?? null) ? mb_strtolower($input['email']) : null;

        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', new BangladeshPhone, Rule::unique(User::class)],
            'email' => ['nullable', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'password' => $this->optionalPasswordRules(),
        ], [
            'phone.unique' => __('This number already has an account. Sign in instead.'),
        ])->validate();

        return User::create([
            'name' => $input['name'],
            'phone' => $input['phone'],
            'email' => $input['email'],
            'locale' => app()->getLocale(),
            'password' => $input['password'] ?? null,
        ]);
    }
}
