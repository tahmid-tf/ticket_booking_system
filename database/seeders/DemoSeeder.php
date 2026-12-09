<?php

namespace Database\Seeders;

use App\Enums\EventStatus;
use App\Enums\FeeMode;
use App\Enums\OrganizationRole;
use App\Models\Category;
use App\Models\City;
use App\Models\Event;
use App\Models\Organization;
use App\Models\PayoutAccount;
use App\Models\Plan;
use App\Models\SeatMap;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Local demo data: one verified organizer, a seated venue and 10 events.
 * All names are fictional.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $owner = User::factory()->create([
            'name' => 'Demo Organizer',
            'email' => 'organizer@example.com',
            'phone' => '+8801700000001',
        ]);

        $organization = Organization::factory()->verified()->create([
            'slug' => 'nightjar-live',
            'name' => 'Nightjar Live',
            'legal_name' => 'Nightjar Live Entertainment Ltd.',
            'email' => 'hello@nightjar.example',
            'kyc_submitted_at' => now()->subDays(8),
        ]);

        $organization->members()->attach($owner, ['role' => OrganizationRole::Owner]);
        PayoutAccount::factory()->for($organization)->create(['account_name' => 'Nightjar Live Entertainment Ltd.']);

        $growth = Plan::where('slug', 'growth')->firstOrFail();
        Subscription::factory()->for($organization)->for($growth)->create();

        $dhaka = City::where('slug', 'dhaka')->firstOrFail();
        $venue = Venue::factory()->for($dhaka)->create([
            'slug' => 'riverside-arena',
            'name' => 'Riverside Arena',
            'address' => '12 Lakeview Road, Dhaka',
            'capacity' => 1200,
        ]);
        $seatMap = $this->createSeatMap($venue);

        $cities = City::pluck('id', 'slug');
        $categories = Category::pluck('id', 'slug');

        $events = [
            ['Monsoon Sessions: Live Unplugged', 'concerts', 'dhaka', 6, [['General', 1500], ['VIP', 4000]], true],
            ['Stand-up Night: Traffic Jam Edition', 'comedy', 'dhaka', 9, [['Regular', 800], ['Front row', 1500]], false],
            ['Hill Tracks Music Festival', 'festivals', 'sylhet', 21, [['Day pass', 2500], ['Weekend pass', 4500]], false],
            ['Product Design Bootcamp', 'workshops', 'dhaka', 12, [['Seat', 3000], ['Student', 1500]], false],
            ['Startup Bangla Summit', 'conferences', 'chattogram', 30, [['Delegate', 5000], ['Early Bird', 3500]], false],
            ['Spring Fest at the Campus', 'campus', 'rajshahi', 15, [['Free entry', 0]], false],
            ['Beachside Football Cup', 'sports', 'coxs-bazar', 18, [['Gallery', 300], ['Pavilion', 800]], false],
            ['The Lantern Keeper (Theatre)', 'theatre', 'dhaka', 25, [], 'seated'],
            ['Jazz by the River', 'concerts', 'khulna', 40, [['General', 1200]], false],
            ['Retro Night 2026', 'concerts', 'dhaka', -14, [['General', 1000]], false],
        ];

        foreach ($events as [$title, $category, $city, $daysAhead, $ticketTypes, $flag]) {
            $startsAt = now()->addDays($daysAhead)->setTime(19, 0);
            $isPast = $daysAhead < 0;
            $isSeated = $flag === 'seated';

            $event = Event::factory()->for($organization)->create([
                'category_id' => $categories[$category],
                'city_id' => $cities[$city],
                'plan_id' => $growth->id,
                'venue_id' => $city === 'dhaka' ? $venue->id : null,
                'seat_map_id' => $isSeated ? $seatMap->id : null,
                'slug' => Str::slug($title),
                'title' => $title,
                'status' => $isPast ? EventStatus::Ended : EventStatus::Published,
                'is_featured' => $flag === true,
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->copy()->addHours(4),
                'doors_at' => $startsAt->copy()->subHour(),
                'fee_mode' => FeeMode::PassOn,
                'capacity' => $isSeated ? $seatMap->seat_count : 1000,
                'published_at' => now()->subDays(7),
            ]);

            if ($isSeated) {
                $event->ticketTypes()->createMany([
                    ['name' => 'Premium', 'price' => 250000, 'quantity' => 36, 'is_seated' => true, 'price_zone' => 'premium', 'sort_order' => 0],
                    ['name' => 'Standard', 'price' => 120000, 'quantity' => 112, 'is_seated' => true, 'price_zone' => 'standard', 'sort_order' => 1],
                ]);

                continue;
            }

            foreach ($ticketTypes as $order => [$name, $taka]) {
                $event->ticketTypes()->create([
                    'name' => $name,
                    'price' => $taka * 100,
                    'quantity' => 400,
                    'max_per_order' => 8,
                    'sort_order' => $order,
                ]);
            }
        }
    }

    /**
     * 4 premium rows of 9 seats and 8 standard rows of 14 seats (148 seats).
     */
    private function createSeatMap(Venue $venue): SeatMap
    {
        $seatMap = $venue->seatMaps()->create(['name' => 'Main hall', 'version' => 1, 'layout' => ['width' => 1000, 'height' => 700, 'stage' => ['x' => 300, 'y' => 20, 'w' => 400, 'h' => 50]]]);

        $sections = [
            ['Premium', 'premium', range('A', 'D'), 9],
            ['Standard', 'standard', range('E', 'L'), 14],
        ];

        $y = 120;

        foreach ($sections as $order => [$name, $zone, $rows, $perRow]) {
            $section = $seatMap->sections()->create(['name' => $name, 'price_zone' => $zone, 'sort_order' => $order]);

            foreach ($rows as $row) {
                $startX = 500 - ($perRow - 1) * 25;

                for ($number = 1; $number <= $perRow; $number++) {
                    $section->seats()->create([
                        'seat_map_id' => $seatMap->id,
                        'row' => $row,
                        'number' => $number,
                        'label' => $row.$number,
                        'x' => $startX + ($number - 1) * 50,
                        'y' => $y,
                        'price_zone' => $zone,
                        'is_accessible' => $row === 'L' && $number <= 2,
                    ]);
                }

                $y += 40;
            }

            $y += 30;
        }

        $seatMap->update(['seat_count' => $seatMap->seats()->count()]);

        return $seatMap;
    }
}
