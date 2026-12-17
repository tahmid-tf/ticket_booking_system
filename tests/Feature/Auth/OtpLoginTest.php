<?php

namespace Tests\Feature\Auth;

use App\Models\Organization;
use App\Models\SmsLog;
use App\Models\User;
use App\Support\PhoneOtp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OtpLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_texted_code_signs_the_user_in(): void
    {
        $user = User::factory()->create(['phone' => '+8801712345678']);

        $this->post(route('otp.send'), ['phone' => '01712345678'])->assertSessionHasNoErrors();
        $response = $this->post(route('otp.login'), ['phone' => '01712345678', 'code' => $this->lastCode()]);

        $response->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_organizers_land_on_their_dashboard(): void
    {
        $user = User::factory()->create(['phone' => '+8801712345678']);
        Organization::factory()->withMember(user: $user)->create();

        $this->post(route('otp.send'), ['phone' => '01712345678'])->assertSessionHasNoErrors();

        $this->post(route('otp.login'), ['phone' => '01712345678', 'code' => $this->lastCode()])
            ->assertRedirect(route('organizer.dashboard'));
    }

    public function test_unknown_numbers_get_an_error_and_no_sms(): void
    {
        $this->post(route('otp.send'), ['phone' => '01712345678'])->assertSessionHasErrors('phone');

        $this->assertSame(0, SmsLog::count());
    }

    public function test_a_wrong_code_is_rejected(): void
    {
        User::factory()->create(['phone' => '+8801712345678']);
        $this->post(route('otp.send'), ['phone' => '01712345678']);
        $wrongCode = $this->lastCode() === '000000' ? '111111' : '000000';

        $this->post(route('otp.login'), ['phone' => '01712345678', 'code' => $wrongCode])->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_a_code_works_only_once(): void
    {
        User::factory()->create(['phone' => '+8801712345678']);
        $this->post(route('otp.send'), ['phone' => '01712345678']);
        $code = $this->lastCode();
        $this->post(route('otp.login'), ['phone' => '01712345678', 'code' => $code]);
        $this->post(route('logout'));

        $this->post(route('otp.login'), ['phone' => '01712345678', 'code' => $code])->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_five_wrong_attempts_burn_the_code(): void
    {
        User::factory()->create(['phone' => '+8801712345678']);
        $this->post(route('otp.send'), ['phone' => '01712345678']);
        $code = $this->lastCode();
        $wrongCode = $code === '000000' ? '111111' : '000000';

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('otp.login'), ['phone' => '01712345678', 'code' => $wrongCode]);
        }

        $this->post(route('otp.login'), ['phone' => '01712345678', 'code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_an_expired_code_is_rejected(): void
    {
        User::factory()->create(['phone' => '+8801712345678']);
        $this->post(route('otp.send'), ['phone' => '01712345678']);
        $code = $this->lastCode();

        $this->travel(6)->minutes();

        $this->post(route('otp.login'), ['phone' => '01712345678', 'code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_a_second_code_within_a_minute_is_refused(): void
    {
        User::factory()->create(['phone' => '+8801712345678']);
        $this->post(route('otp.send'), ['phone' => '01712345678']);

        $this->post(route('otp.send'), ['phone' => '01712345678'])->assertSessionHasErrors('phone');

        $this->assertSame(1, SmsLog::count());
    }

    public function test_accounts_with_two_factor_still_get_the_authenticator_challenge(): void
    {
        User::factory()->withTwoFactor()->create(['phone' => '+8801712345678']);
        $this->post(route('otp.send'), ['phone' => '01712345678']);

        $this->post(route('otp.login'), ['phone' => '01712345678', 'code' => $this->lastCode()])
            ->assertRedirect(route('two-factor.login'));

        $this->assertGuest();
    }

    public function test_the_fixed_test_code_signs_in_while_no_sms_gateway_is_configured(): void
    {
        config(['services.sms.test_code' => '424242', 'services.sms.driver' => 'log']);
        $user = User::factory()->create(['phone' => '+8801712345678']);
        $this->post(route('otp.send'), ['phone' => '01712345678']);

        $this->post(route('otp.login'), ['phone' => '01712345678', 'code' => '424242'])->assertSessionHasNoErrors();

        $this->assertAuthenticatedAs($user);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function realCodeSituations(): array
    {
        return [
            'an SMS gateway is configured' => ['gateway'],
            'the app runs in production' => ['production'],
            'the test code is empty' => ['empty'],
        ];
    }

    #[DataProvider('realCodeSituations')]
    public function test_a_random_code_is_sent_instead_of_the_test_code_when(string $situation): void
    {
        config(['services.sms.test_code' => $situation === 'empty' ? '' : '424242', 'services.sms.driver' => 'log']);

        if ($situation === 'gateway') {
            Http::fake();
            config(['services.sms.driver' => 'http', 'services.sms.url' => 'https://sms.example.test/send', 'services.sms.key' => 'test-key']);
        }

        if ($situation === 'production') {
            $this->app->detectEnvironment(fn () => 'production');
        }

        $otp = app(PhoneOtp::class);
        $otp->send('+8801712345678', PhoneOtp::PURPOSE_LOGIN);

        $this->assertNotSame('424242', $this->lastCode());
        $this->assertFalse($otp->verify('+8801712345678', PhoneOtp::PURPOSE_LOGIN, '424242'));
    }

    private function lastCode(): string
    {
        preg_match('/\b(\d{6})\b/', SmsLog::latest('id')->value('message'), $matches);

        return $matches[1];
    }
}
