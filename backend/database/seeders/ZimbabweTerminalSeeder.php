<?php

namespace Database\Seeders;

use App\Models\Terminal;
use Illuminate\Database\Seeder;

/**
 * Seeds only well-known, real Zimbabwean long-distance bus termini so a fresh install has stations
 * to build routes from. Coordinates, opening hours and contacts are deliberately left blank:
 * platform administrators fill them in (and add every other station) under Admin → Stations.
 */
class ZimbabweTerminalSeeder extends Seeder
{
    public function run(): void
    {
        $terminals = [
            ['name' => 'Roadport Terminal', 'city' => 'Harare', 'type' => 'bus_station'],
            ['name' => 'Mbare Musika', 'city' => 'Harare', 'type' => 'bus_station'],
            ['name' => 'Renkini Bus Terminus', 'city' => 'Bulawayo', 'type' => 'bus_station'],
            ['name' => 'Sakubva Bus Terminus', 'city' => 'Mutare', 'type' => 'bus_station'],
            ['name' => 'Kudzanai Bus Terminus', 'city' => 'Gweru', 'type' => 'bus_station'],
            ['name' => 'Mucheke Bus Terminus', 'city' => 'Masvingo', 'type' => 'bus_station'],
            ['name' => 'Beitbridge Border Post', 'city' => 'Beitbridge', 'type' => 'border_post'],
        ];

        foreach ($terminals as $terminal) {
            Terminal::query()->firstOrCreate(
                ['name' => $terminal['name'], 'city' => $terminal['city']],
                ['country' => 'ZW', 'type' => $terminal['type'], 'active' => true],
            );
        }
    }
}
