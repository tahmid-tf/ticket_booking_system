<?php

namespace Tests\Feature\Admin;

use App\Enums\LedgerEntryType;
use App\Filament\Resources\Banners\BannerResource;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Cities\CityResource;
use App\Filament\Resources\Organizations\OrganizationResource;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Payouts\PayoutResource;
use App\Filament\Resources\Venues\VenueResource;
use App\Models\Event;
use App\Models\LedgerEntry;
use App\Models\Organization;
use Filament\Schemas\Schema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The admin panel in Bangla: every label, including the ones Filament builds
 * from field names, must have a translation in lang/bn.json.
 */
class AdminTranslationTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    /** A permissions-package error the panel catches while checking access; never on screen. */
    private const NEVER_SHOWN = ['There is no permission named `:permission` for guard `:guard`.'];

    /** @var array<string, string> missing translation key => where it was seen */
    private array $missing = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['features.admin_money' => true]);

        app('translator')->handleMissingKeysUsing(function (string $key, array $replace, ?string $locale) {
            // Filament's own wording comes with the package; Bangla text means a label was already translated.
            if ($locale === 'bn' && ! str_contains($key, '::') && ! preg_match('/\p{Bengali}/u', $key) && ! in_array($key, self::NEVER_SHOWN, true)) {
                $this->missing[$key] ??= request()->path();
            }

            return $key;
        });
    }

    public function test_every_admin_page_is_fully_translated(): void
    {
        $organization = Organization::factory()->create();
        $this->signInAsStaff('super_admin');
        $this->withSession(['locale' => 'bn']);
        $ended = Event::factory()->published()->for($organization)->create(['starts_at' => now()->subDays(2), 'ends_at' => now()->subDay()]);
        LedgerEntry::record($organization, LedgerEntryType::Sale, 100_000, ['event_id' => $ended->id]);

        foreach (['admin', 'admin/organizations', OrganizationResource::getUrl('view', ['record' => $organization]), 'admin/audit-log', 'admin/events', 'admin/payouts', PayoutResource::getUrl('view', ['record' => $ended]), 'admin/refunds', 'admin/banners', 'admin/categories', 'admin/cities', 'admin/pages', 'admin/venues', 'admin/staff', 'admin/security'] as $path) {
            $this->assertSame(200, $this->get($path)->getStatusCode(), $path);
        }

        $this->assertSame([], $this->missing, 'Add these strings to lang/bn.json.');
    }

    public function test_every_admin_form_label_is_translated(): void
    {
        app()->setLocale('bn');

        foreach ([BannerResource::class, CategoryResource::class, CityResource::class, PageResource::class, VenueResource::class] as $resource) {
            $form = $resource::form(Schema::make(app($resource::getPages()['index']->getPage()))->model($resource::getModel()));

            foreach ($form->getFlatComponents(withActions: false, withHidden: true) as $component) {
                if (method_exists($component, 'getLabel')) {
                    $component->getLabel();
                }
            }
        }

        $this->assertSame([], $this->missing, 'Add these strings to lang/bn.json.');
    }

    public function test_the_header_offers_bangla_while_in_english(): void
    {
        $this->signInAsStaff('admin');

        $this->get('/admin/organizations')->assertOk()
            ->assertSee(route('locale.update', 'bn'), false)
            ->assertSeeInOrder(['fi-admin-topbar-title', '>Organizations</h1>'], false);
    }

    public function test_switching_to_bangla_keeps_the_admin_on_the_same_page_in_bangla(): void
    {
        $this->signInAsStaff('admin');

        $this->post(route('locale.update', 'bn'), [], ['referer' => url('/admin/organizations')])
            ->assertRedirect(url('/admin/organizations'));

        $this->get('/admin/organizations')->assertOk()
            ->assertSee(route('locale.update', 'en'), false)
            ->assertSee('lang="bn"', false)
            ->assertSeeInOrder(['fi-admin-topbar-title', '>প্রতিষ্ঠান</h1>'], false)
            ->assertSee('সাইটের কনটেন্ট');
    }
}
