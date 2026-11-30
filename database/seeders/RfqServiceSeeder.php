<?php

namespace Database\Seeders;

use App\Models\RfqService;
use Illuminate\Database\Seeder;

class RfqServiceSeeder extends Seeder
{
    public function run(): void
    {
        $services = [
            ['hvac-ventilation', 'HVAC & Ventilation'],
            ['plumbing-sanitary', 'Plumbing & Sanitary'],
            ['electrical-works', 'Electrical Works'],
            ['technical-finishing', 'Technical & Finishing Works'],
        ];

        foreach ($services as $index => [$key, $label]) {
            RfqService::firstOrCreate(['key' => $key], [
                'label' => $label, 'sort_order' => ($index + 1) * 10, 'is_active' => true,
            ]);
        }
    }
}
