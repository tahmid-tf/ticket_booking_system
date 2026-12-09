<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\City;
use Illuminate\Database\Seeder;

/**
 * Cities and categories. Idempotent, so it is safe to run in production.
 */
class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        $cities = [
            ['dhaka', 'Dhaka', 'ঢাকা', 'Dhaka', 23.8103, 90.4125],
            ['chattogram', 'Chattogram', 'চট্টগ্রাম', 'Chattogram', 22.3569, 91.7832],
            ['sylhet', 'Sylhet', 'সিলেট', 'Sylhet', 24.8949, 91.8687],
            ['khulna', 'Khulna', 'খুলনা', 'Khulna', 22.8456, 89.5403],
            ['rajshahi', 'Rajshahi', 'রাজশাহী', 'Rajshahi', 24.3745, 88.6042],
            ['coxs-bazar', "Cox's Bazar", 'কক্সবাজার', 'Chattogram', 21.4272, 92.0058],
            ['barishal', 'Barishal', 'বরিশাল', 'Barishal', 22.7010, 90.3535],
            ['rangpur', 'Rangpur', 'রংপুর', 'Rangpur', 25.7439, 89.2752],
            ['mymensingh', 'Mymensingh', 'ময়মনসিংহ', 'Mymensingh', 24.7471, 90.4203],
            ['cumilla', 'Cumilla', 'কুমিল্লা', 'Chattogram', 23.4607, 91.1809],
            ['gazipur', 'Gazipur', 'গাজীপুর', 'Dhaka', 23.9999, 90.4203],
            ['narayanganj', 'Narayanganj', 'নারায়ণগঞ্জ', 'Dhaka', 23.6238, 90.5000],
        ];

        foreach ($cities as $order => [$slug, $name, $nameBn, $division, $lat, $lng]) {
            City::updateOrCreate(['slug' => $slug], [
                'name' => $name,
                'name_bn' => $nameBn,
                'division' => $division,
                'latitude' => $lat,
                'longitude' => $lng,
                'sort_order' => $order,
                'is_active' => true,
            ]);
        }

        $categories = [
            ['concerts', 'Concerts', 'কনসার্ট', 345],
            ['comedy', 'Comedy', 'কমেডি', 40],
            ['festivals', 'Festivals', 'উৎসব', 290],
            ['workshops', 'Workshops', 'কর্মশালা', 160],
            ['conferences', 'Conferences', 'সম্মেলন', 220],
            ['campus', 'University fests', 'বিশ্ববিদ্যালয় উৎসব', 260],
            ['sports', 'Sports', 'খেলাধুলা', 120],
            ['theatre', 'Theatre', 'থিয়েটার', 15],
        ];

        foreach ($categories as $order => [$slug, $name, $nameBn, $hue]) {
            Category::updateOrCreate(['slug' => $slug], [
                'name' => $name,
                'name_bn' => $nameBn,
                'hue' => $hue,
                'sort_order' => $order,
                'is_active' => true,
            ]);
        }
    }
}
