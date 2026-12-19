<?php

namespace Tests\Feature\Admin;

use App\Enums\EventStatus;
use App\Filament\Resources\Events\Pages\ListEvents;
use App\Models\Event;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class EventModerationTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    public function test_support_features_a_published_event(): void
    {
        $event = Event::factory()->published()->create(['is_featured' => false]);
        $this->signInAsStaff('support');

        Livewire::test(ListEvents::class)
            ->filterTable('status', EventStatus::Published->value)
            ->callAction(TestAction::make('feature')->table($event));

        $this->assertTrue($event->fresh()->is_featured);
        $this->assertSame('event_featured', Activity::where('log_name', 'events')->where('subject_id', $event->id)->sole()->description);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'audit', 'description' => 'admin.event.feature', 'organization_id' => $event->organization_id]);
    }

    public function test_cancel_event_is_hidden_until_switched_on(): void
    {
        $event = Event::factory()->published()->create();
        $this->signInAsStaff('support');

        Livewire::test(ListEvents::class)
            ->filterTable('status', EventStatus::Published->value)
            ->assertActionHidden(TestAction::make('cancel')->table($event))
            ->assertActionVisible(TestAction::make('details')->table($event));
    }

    public function test_cancelling_an_event_needs_a_reason(): void
    {
        config(['features.admin_event_cancel' => true, 'features.refunds' => true]);
        $event = Event::factory()->published()->create();
        $this->signInAsStaff('support');

        Livewire::test(ListEvents::class)
            ->filterTable('status', EventStatus::Published->value)
            ->callAction(TestAction::make('cancel')->table($event), ['reason' => ''])
            ->assertHasActionErrors(['reason' => 'required']);

        Livewire::test(ListEvents::class)
            ->filterTable('status', EventStatus::Published->value)
            ->callAction(TestAction::make('cancel')->table($event), ['reason' => 'Venue flooded']);

        $this->assertSame(EventStatus::Cancelled, $event->fresh()->status);
        $this->assertSame('Venue flooded', $event->fresh()->cancellation_reason);
    }
}
