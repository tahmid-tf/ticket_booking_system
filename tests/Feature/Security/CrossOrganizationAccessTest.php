<?php

namespace Tests\Feature\Security;

use App\Enums\OrganizationRole;
use App\Models\Event;
use App\Models\Order;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * An organizer must never reach another organization's events or orders by guessing an ID.
 */
class CrossOrganizationAccessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function foreignRoutes(): array
    {
        return [
            'event editor' => ['get', 'organizer.events.edit', 'event'],
            'event basics' => ['put', 'organizer.events.basics', 'event'],
            'event publish' => ['post', 'organizer.events.publish', 'event'],
            'event cancel' => ['post', 'organizer.events.cancel', 'event'],
            'event delete' => ['delete', 'organizer.events.destroy', 'event'],
            'attendee export' => ['get', 'organizer.attendees.export', 'event'],
            'attendee message' => ['post', 'organizer.attendees.message', 'event'],
            'check-in dashboard' => ['get', 'organizer.check-in.show', 'event'],
            'order detail' => ['get', 'organizer.orders.show', 'order'],
            'order refund' => ['post', 'organizer.orders.refund', 'order'],
        ];
    }

    #[DataProvider('foreignRoutes')]
    public function test_an_owner_cannot_reach_another_organizations_records(string $method, string $routeName, string $target): void
    {
        $owner = User::factory()->withTwoFactor()->create();
        Organization::factory()->onboarded()->verified()->withMember(OrganizationRole::Owner, $owner)->create();

        $order = Order::factory()->create();
        $record = $target === 'order' ? $order : $order->event;

        $status = $this->actingAs($owner)->{$method}(route($routeName, $record->ulid))->getStatusCode();

        $this->assertContains($status, [403, 404], "{$routeName} answered {$status} for another organization's {$target}.");
        $this->assertNotSoftDeleted($order->event);
        $this->assertSame($order->event->status, Event::find($order->event_id)->status);
    }
}
