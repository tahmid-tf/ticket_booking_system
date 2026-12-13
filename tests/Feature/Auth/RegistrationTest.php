<?php

namespace Tests\Feature\Auth;

use App\Models\SmsLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_an_unverified_account_and_texts_a_code(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'Nusrat Jahan',
            'phone' => '01712-345678',
            'email' => 'Nusrat@Example.com',
        ]);

        $response->assertRedirect('/verify-phone');
        $this->assertAuthenticated();

        $user = User::firstWhere('phone', '+8801712345678');
        $this->assertSame('nusrat@example.com', $user->email);
        $this->assertNull($user->phone_verified_at);
        $this->assertNull($user->password);

        $sms = SmsLog::sole();
        $this->assertSame('+8801712345678', $sms->to);
        $this->assertMatchesRegularExpression('/\b\d{6}\b/', $sms->message);
    }

    public function test_a_password_can_be_set_at_registration(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Rafi Ahmed',
            'phone' => '01812345678',
            'password' => 'a-strong-password',
            'password_confirmation' => 'a-strong-password',
        ])->assertRedirect('/verify-phone');

        $this->assertTrue(Hash::check('a-strong-password', User::sole()->password));
    }

    public function test_email_is_optional(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Rafi Ahmed',
            'phone' => '01812345678',
        ])->assertRedirect('/verify-phone');

        $this->assertNull(User::firstWhere('phone', '+8801812345678')->email);
    }

    public function test_rejects_a_phone_number_that_already_has_an_account(): void
    {
        User::factory()->create(['phone' => '+8801712345678']);

        $response = $this->post(route('register.store'), [
            'name' => 'Someone Else',
            'phone' => '01712345678',
        ]);

        $response->assertSessionHasErrors('phone');
        $this->assertGuest();
        $this->assertSame(1, User::count());
    }

    public function test_rejects_a_number_that_is_not_a_bangladeshi_mobile(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Someone',
            'phone' => '029876543',
        ])->assertSessionHasErrors('phone');

        $this->assertGuest();
    }
}
