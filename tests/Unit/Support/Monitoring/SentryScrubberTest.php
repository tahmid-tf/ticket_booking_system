<?php

namespace Tests\Unit\Support\Monitoring;

use App\Support\Monitoring\SentryScrubber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sentry\Event;
use Sentry\ExceptionDataBag;
use Sentry\UserDataBag;

class SentryScrubberTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function personalData(): array
    {
        return [
            'email' => ['buyer.name@example.com'],
            'local mobile' => ['01711223344'],
            'international mobile' => ['+8801711223344'],
            'signed ticket code' => ['T1.01ARZ3NDEKTSV4RRFFQ69G5FAV.9f86d081884c7d65'],
            'rotating ticket code' => ['T2.01ARZ3NDEKTSV4RRFFQ69G5FAV.59273641.9f86d081884c7d65'],
            'barcode' => ['482913570264'],
        ];
    }

    #[DataProvider('personalData')]
    public function test_personal_data_is_removed_from_messages_and_exceptions(string $value): void
    {
        $event = Event::createEvent();
        $event->setMessage("Delivery failed for {$value}");
        $event->setExceptions([new ExceptionDataBag(new \RuntimeException("No ticket for {$value}"))]);

        $scrubbed = SentryScrubber::beforeSend($event);

        $this->assertSame('Delivery failed for [redacted]', $scrubbed->getMessage());
        $this->assertSame('No ticket for [redacted]', $scrubbed->getExceptions()[0]->getValue());
    }

    public function test_sensitive_request_fields_and_the_user_are_dropped(): void
    {
        $event = Event::createEvent();
        $event->setUser(UserDataBag::createFromUserIdentifier('42'));
        $event->setRequest([
            'url' => 'https://example.test/checkout/01ARZ3NDEKTSV4RRFFQ69G5FAV/otp/verify',
            'data' => ['code' => '483920', 'buyer_phone' => '01711223344', 'quantity' => 2],
            'headers' => ['Cookie' => 'session=abc', 'Accept' => 'text/html'],
        ]);

        $request = SentryScrubber::beforeSend($event)->getRequest();

        $this->assertNull($event->getUser());
        $this->assertSame(['code' => '[redacted]', 'buyer_phone' => '[redacted]', 'quantity' => 2], $request['data']);
        $this->assertSame(['Cookie' => '[redacted]', 'Accept' => 'text/html'], $request['headers']);
        $this->assertSame('https://example.test/checkout/01ARZ3NDEKTSV4RRFFQ69G5FAV/otp/verify', $request['url']);
    }
}
