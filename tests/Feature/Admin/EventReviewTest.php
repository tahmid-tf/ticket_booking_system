<?php

namespace Tests\Feature\Admin;

use App\Enums\EventStatus;
use App\Filament\Resources\Events\Pages\ListEvents;
use App\Models\Event;
use App\Models\User;
use Database\Seeders\BillingSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EventReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_reviewer_approves_an_event_and_it_goes_live(): void
    {
        $this->seed(BillingSeeder::class);
        $event = Event::factory()->create(['status' => EventStatus::InReview]);

        $this->actingAs($this->reviewer());
        Livewire::test(ListEvents::class)->callAction(TestAction::make('approve')->table($event));

        $event->refresh();
        $this->assertSame(EventStatus::Published, $event->status);
        $this->assertNotNull($event->fee_snapshot);
    }

    public function test_reviewer_sends_an_event_back_with_notes(): void
    {
        $event = Event::factory()->create(['status' => EventStatus::InReview]);

        $this->actingAs($this->reviewer());
        Livewire::test(ListEvents::class)->callAction(TestAction::make('reject')->table($event), ['notes' => 'Please add the venue address.']);

        $event->refresh();
        $this->assertSame(EventStatus::Draft, $event->status);
        $this->assertSame('Please add the venue address.', $event->review_notes);
    }

    private function reviewer(): User
    {
        $user = User::factory()->withTwoFactor()->create();
        $user->assignRole(Role::findOrCreate('support'));

        return $user;
    }
}
