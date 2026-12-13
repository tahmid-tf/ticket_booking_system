<?php

namespace Tests\Feature\Auth;

use App\Models\SmsLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhoneVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_unverified_users_are_sent_to_verify_their_phone(): void
    {
        $this->actingAs(User::factory()->unverifiedPhone()->create())
            ->get(route('organizer.onboarding'))
            ->assertRedirect(route('phone.verify'));
    }

    public function test_the_correct_code_verifies_the_phone_and_returns_to_the_intended_page(): void
    {
        $user = User::factory()->unverifiedPhone()->create();
        $this->actingAs($user)->get(route('organizer.onboarding'));
        $this->post(route('phone.verify.send'));

        $response = $this->post(route('phone.verify.store'), ['code' => $this->lastCode()]);

        $response->assertRedirect(route('organizer.onboarding'));
        $this->assertNotNull($user->fresh()->phone_verified_at);
    }

    public function test_a_wrong_code_does_not_verify(): void
    {
        $user = User::factory()->unverifiedPhone()->create();
        $this->actingAs($user)->post(route('phone.verify.send'));
        $wrongCode = $this->lastCode() === '000000' ? '111111' : '000000';

        $this->post(route('phone.verify.store'), ['code' => $wrongCode])->assertSessionHasErrors('code');

        $this->assertNull($user->fresh()->phone_verified_at);
    }

    public function test_a_login_code_cannot_be_used_to_verify(): void
    {
        $user = User::factory()->unverifiedPhone()->create();
        $this->post(route('otp.send'), ['phone' => $user->phone]);
        $loginCode = $this->lastCode();

        $this->actingAs($user)->post(route('phone.verify.store'), ['code' => $loginCode])->assertSessionHasErrors('code');

        $this->assertNull($user->fresh()->phone_verified_at);
    }

    public function test_the_number_cannot_be_changed_to_one_with_an_account(): void
    {
        User::factory()->create(['phone' => '+8801812345678']);

        $this->actingAs(User::factory()->unverifiedPhone()->create())
            ->put(route('phone.verify.number'), ['phone' => '01812345678'])
            ->assertSessionHasErrors('phone');
    }

    public function test_a_confirmed_number_cannot_be_changed_here(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('phone.verify.number'), ['phone' => '01812345678'])->assertForbidden();

        $this->assertNotSame('+8801812345678', $user->fresh()->phone);
    }

    private function lastCode(): string
    {
        preg_match('/\b(\d{6})\b/', SmsLog::latest('id')->value('message'), $matches);

        return $matches[1];
    }
}
