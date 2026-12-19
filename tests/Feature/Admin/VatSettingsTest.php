<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\VatSettings;
use App\Models\AuditEntry;
use App\Models\Event;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\Subscription;
use App\Models\TaxRule;
use App\Support\Billing\OrganizationFees;
use App\Support\Billing\TicketLine;
use App\Support\Events\EventPricing;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VatSettingsTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-20 06:00:00');
        TaxRule::create(['code' => 'vat', 'name' => 'VAT', 'rate_bps' => 1_500, 'effective_from' => '2025-07-01']);
    }

    public function test_only_super_admins_and_admins_open_the_page(): void
    {
        foreach (['finance', 'support'] as $role) {
            $this->signInAsStaff($role);
            $this->get('/admin/vat')->assertForbidden();
        }

        $this->signInAsStaff('admin');
        $this->get('/admin/vat')->assertOk()->assertSee('15%');
    }

    public function test_a_new_rate_starts_today_keeps_the_old_one_as_history_and_is_audited(): void
    {
        $admin = $this->signInAsStaff('admin');

        Livewire::test(VatSettings::class)
            ->callAction('changeRate', ['rate' => '7.5', 'starts_on' => '2026-12-20'])
            ->assertHasNoActionErrors();

        $this->assertSame(750, TaxRule::vatBps());
        $this->assertSame(1_500, TaxRule::vatRateBps(now()->subDay()));

        $entry = AuditEntry::where('description', 'admin.vat.update')->sole();
        $this->assertSame($admin->id, $entry->causer_id);
        $this->assertSame('15% → 7.5%', $entry->properties['details']['rate']);
    }

    public function test_a_scheduled_rate_waits_for_midnight_in_bangladesh(): void
    {
        $this->signInAsStaff('admin');

        Livewire::test(VatSettings::class)
            ->callAction('changeRate', ['rate' => '18', 'starts_on' => '2027-01-01'])
            ->assertHasNoActionErrors();

        $this->travelTo('2026-12-31 17:59:00');
        $this->assertSame(1_500, TaxRule::vatBps());

        $this->travelTo('2026-12-31 18:00:00');
        $this->assertSame(1_800, TaxRule::vatBps());
    }

    public function test_only_a_scheduled_rate_can_be_removed(): void
    {
        $this->signInAsStaff('admin');
        $scheduled = TaxRule::setVat(1_800, now()->addMonth());
        $current = TaxRule::inForce(TaxRule::VAT);

        Livewire::test(VatSettings::class)
            ->assertActionHidden(TestAction::make('remove')->table($current))
            ->callAction(TestAction::make('remove')->table($scheduled));

        $this->assertModelMissing($scheduled);
        $this->assertModelExists($current);
        $this->assertDatabaseHas('activity_log', ['description' => 'admin.vat.remove']);
    }

    #[DataProvider('refusedRates')]
    public function test_wrong_rates_and_dates_are_refused(string $rate, string $startsOn, string $field): void
    {
        $this->signInAsStaff('admin');

        Livewire::test(VatSettings::class)
            ->callAction('changeRate', ['rate' => $rate, 'starts_on' => $startsOn])
            ->assertHasActionErrors([$field]);

        $this->assertSame(1, TaxRule::count());
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function refusedRates(): array
    {
        return [
            'negative' => ['-1', '2026-12-20', 'rate'],
            'above 100%' => ['101', '2026-12-20', 'rate'],
            'already the rate' => ['15', '2026-12-20', 'rate'],
            'in the past' => ['10', '2026-12-19', 'starts_on'],
        ];
    }

    public function test_published_events_keep_their_rate_while_drafts_use_the_new_one(): void
    {
        [$published, $draft] = Event::factory()->count(2)->create()->all();
        $published->update(['fee_snapshot' => [...OrganizationFees::snapshot($published->organization), 'plan' => 'starter', 'vat_bps' => 1_500]]);
        foreach ([$published, $draft] as $event) {
            $event->organization->update(['service_charge' => 5_000, 'gateway_fee_bps' => 0]);
        }
        Subscription::factory()->for($draft->organization)->for(Plan::factory()->create())->create();

        TaxRule::setVat(1_000, TaxRule::today());

        $vatBps = fn (Event $event) => app(EventPricing::class)->breakdown($event->fresh(), [new TicketLine('General', 100_000, 1)])?->vatBps;
        $this->assertSame(1_500, $vatBps($published));
        $this->assertSame(1_000, $vatBps($draft));
    }

    public function test_turning_vat_off_stops_it_on_every_new_sale_and_turning_it_on_brings_back_the_saved_rate(): void
    {
        $admin = $this->signInAsStaff('admin');
        $published = Event::factory()->create();
        $published->update(['fee_snapshot' => [...OrganizationFees::snapshot($published->organization), 'plan' => 'starter', 'vat_bps' => 1_500]]);
        $vat = fn () => app(EventPricing::class)->breakdown($published->fresh(), [new TicketLine('General', 100_000, 1)])->vat;

        $this->assertSame(750, $vat());

        Livewire::test(VatSettings::class)->callAction('toggleVat')->assertHasNoActionErrors()->assertSee('VAT is off');

        $this->assertSame(0, TaxRule::vatBps());
        $this->assertSame(1_500, TaxRule::vatRateBps());
        $this->assertSame(0, $vat());
        $this->assertDatabaseHas('activity_log', ['description' => 'admin.vat.off', 'causer_id' => $admin->id]);

        Livewire::test(VatSettings::class)->callAction('toggleVat')->assertSee('VAT is on');

        $this->assertSame(1_500, TaxRule::vatBps());
        $this->assertSame(750, $vat());
    }

    public function test_a_new_rate_saved_while_vat_is_off_waits_until_it_is_on(): void
    {
        $this->signInAsStaff('admin');
        PlatformSetting::put(PlatformSetting::VAT_ENABLED, false);

        Livewire::test(VatSettings::class)
            ->callAction('changeRate', ['rate' => '10', 'starts_on' => '2026-12-20'])
            ->assertHasNoActionErrors();

        $this->assertSame(0, TaxRule::vatBps());

        PlatformSetting::put(PlatformSetting::VAT_ENABLED, true);
        $this->assertSame(1_000, TaxRule::vatBps());
    }
}
