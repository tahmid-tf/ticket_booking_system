<?php

namespace Tests\Unit\Support;

use App\Support\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneNumberTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function acceptedFormats(): array
    {
        return [
            'local' => ['01712345678', '+8801712345678'],
            'with country code' => ['8801712345678', '+8801712345678'],
            'e164' => ['+8801712345678', '+8801712345678'],
            'spaces and dashes' => ['017-1234 5678', '+8801712345678'],
            'teletalk prefix' => ['01512345678', '+8801512345678'],
        ];
    }

    #[DataProvider('acceptedFormats')]
    public function test_normalizes_bangladeshi_mobile_numbers_to_e164(string $input, string $expected): void
    {
        $this->assertSame($expected, PhoneNumber::normalize($input));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function rejectedFormats(): array
    {
        return [
            'invalid operator prefix' => ['01212345678'],
            'too short' => ['0171234567'],
            'too long' => ['017123456789'],
            'landline' => ['029876543'],
            'foreign number' => ['+447911123456'],
        ];
    }

    #[DataProvider('rejectedFormats')]
    public function test_rejects_numbers_that_are_not_bangladeshi_mobiles(string $input): void
    {
        $this->assertNull(PhoneNumber::normalize($input));
    }

    public function test_mask_hides_the_middle_digits(): void
    {
        $this->assertSame('+880 17•• •••678', PhoneNumber::mask('+8801712345678'));
    }
}
