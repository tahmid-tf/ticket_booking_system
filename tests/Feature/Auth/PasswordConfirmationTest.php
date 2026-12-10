<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PasswordConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_right_password_confirms_and_continues(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('password.confirm.store'), ['password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('auth.password_confirmed_at');
    }

    public function test_a_wrong_password_is_refused(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('password.confirm.store'), ['password' => 'not-my-password'])
            ->assertSessionHasErrors('password')
            ->assertSessionMissing('auth.password_confirmed_at');
    }
}
