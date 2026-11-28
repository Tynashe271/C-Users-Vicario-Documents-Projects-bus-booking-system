<?php

namespace Database\Seeders;

use App\Models\Bus;
use App\Models\Company;
use App\Models\Seat;
use App\Models\Terminal;
use App\Models\TransportRoute;
use App\Models\Trip;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Seeds a realistic (but illustrative, not scraped) set of Zimbabwean intercity bus
 * operators: their fleet, terminals, routes and fares. Distances, durations and fares
 * are reasonable approximations for demo purposes — verify against real operator
 * schedules before relying on them for anything production-facing.
 */
class ZimbabweBusOperatorsSeeder extends Seeder
{
    public function run(): void
    {
        $terminals = $this->seedTerminals();

        foreach ($this->operators() as $operatorDefinition) {
            $company = $this->seedCompany($operatorDefinition);
            $buses = $this->seedBuses($company, $operatorDefinition['buses']);
            $this->seedRoutesAndTrips($company, $terminals, $buses, $operatorDefinition['routePairs']);
        }
    }

    /**
     * @return Collection<string, Terminal> keyed by city name
     */
    private function seedTerminals(): Collection
    {
        $definitions = [
            // Reused from DemoTransportSeeder — premium coaches share these hubs.
            ['name' => 'Roadport Terminal', 'city' => 'Harare', 'country' => 'ZW', 'latitude' => -17.8252, 'longitude' => 31.0335],
            ['name' => 'Intercity Terminal', 'city' => 'Bulawayo', 'country' => 'ZW', 'latitude' => -20.1325, 'longitude' => 28.6265],
            ['name' => 'Fourth Street Terminal', 'city' => 'Mutare', 'country' => 'ZW', 'latitude' => -18.9707, 'longitude' => 32.6709],
            // Mass-transit / economy operator hubs.
            ['name' => 'Mbare Musika', 'city' => 'Harare', 'country' => 'ZW', 'latitude' => -17.8500, 'longitude' => 31.0250],
            ['name' => 'Renkini Terminus', 'city' => 'Bulawayo', 'country' => 'ZW', 'latitude' => -20.1483, 'longitude' => 28.5806],
            ['name' => 'Gweru Terminus', 'city' => 'Gweru', 'country' => 'ZW', 'latitude' => -19.4500, 'longitude' => 29.8167],
            ['name' => 'Masvingo Terminus', 'city' => 'Masvingo', 'country' => 'ZW', 'latitude' => -20.0744, 'longitude' => 30.8328],
            ['name' => 'Victoria Falls Terminus', 'city' => 'Victoria Falls', 'country' => 'ZW', 'latitude' => -17.9243, 'longitude' => 25.8572],
            ['name' => 'Beitbridge Terminus', 'city' => 'Beitbridge', 'country' => 'ZW', 'latitude' => -22.2167, 'longitude' => 30.0000],
            ['name' => 'Chiredzi Terminus', 'city' => 'Chiredzi', 'country' => 'ZW', 'latitude' => -21.0500, 'longitude' => 31.6667],
        ];

        return collect($definitions)->mapWithKeys(function (array $attributes): array {
            $terminal = Terminal::query()->updateOrCreate(
                ['name' => $attributes['name'], 'city' => $attributes['city']],
                $attributes,
            );

            return [$attributes['name'] => $terminal];
        });
    }

    /**
     * @return array<int, array{
     *     slug: string, name: string, registration_number: string, hub: array{origin: string, destination: string},
     *     buses: array<int, array{key: string, registration_number: string, model: string, class: string,
     *         seat_capacity: int, seats_per_row: int, amenities: array<int, string>}>,
     *     routePairs: array<int, array{origin: string, destination: string, distance: int, duration: int,
     *         fare: float, bus: string, departure_time: string}>,
     * }>
     */
    private function operators(): array
    {
        return [
            [
                'slug' => 'zupco',
                'name' => 'ZUPCO (Zimbabwe United Passenger Company)',
                'registration_number' => 'ZW-OP-ZUPCO',
                'buses' => [
                    ['key' => 'ZUP-001', 'registration_number' => 'ZUP-001', 'model' => 'Yutong ZK6122H', 'class' => 'standard', 'seat_capacity' => 65, 'seats_per_row' => 4, 'amenities' => []],
                    ['key' => 'ZUP-002', 'registration_number' => 'ZUP-002', 'model' => 'Yutong ZK6122H', 'class' => 'standard', 'seat_capacity' => 65, 'seats_per_row' => 4, 'amenities' => []],
                ],
                'routePairs' => [
                    ['origin' => 'Mbare Musika', 'destination' => 'Renkini Terminus', 'distance' => 440, 'duration' => 480, 'fare' => 15, 'bus' => 'ZUP-001', 'departure_time' => '06:00'],
                    ['origin' => 'Mbare Musika', 'destination' => 'Masvingo Terminus', 'distance' => 292, 'duration' => 330, 'fare' => 10, 'bus' => 'ZUP-001', 'departure_time' => '06:30'],
                    ['origin' => 'Mbare Musika', 'destination' => 'Gweru Terminus', 'distance' => 275, 'duration' => 300, 'fare' => 9, 'bus' => 'ZUP-002', 'departure_time' => '07:00'],
                ],
            ],
            [
                'slug' => 'pathfinder-luxury-coaches',
                'name' => 'Pathfinder Luxury Coaches',
                'registration_number' => 'ZW-OP-PATHFINDER',
                'buses' => [
                    ['key' => 'PLC-001', 'registration_number' => 'PLC-001', 'model' => 'Scania Irizar i6', 'class' => 'luxury', 'seat_capacity' => 36, 'seats_per_row' => 4, 'amenities' => ['wifi', 'charging_ports', 'air_conditioning', 'reclining_seats', 'onboard_toilet']],
                ],
                'routePairs' => [
                    ['origin' => 'Roadport Terminal', 'destination' => 'Intercity Terminal', 'distance' => 440, 'duration' => 375, 'fare' => 28, 'bus' => 'PLC-001', 'departure_time' => '08:00'],
                    ['origin' => 'Roadport Terminal', 'destination' => 'Fourth Street Terminal', 'distance' => 265, 'duration' => 240, 'fare' => 20, 'bus' => 'PLC-001', 'departure_time' => '08:30'],
                ],
            ],
            [
                'slug' => 'city-link',
                'name' => 'City Link',
                'registration_number' => 'ZW-OP-CITYLINK',
                'buses' => [
                    ['key' => 'CTL-001', 'registration_number' => 'CTL-001', 'model' => 'Marcopolo Paradiso', 'class' => 'executive', 'seat_capacity' => 44, 'seats_per_row' => 4, 'amenities' => ['wifi', 'charging_ports', 'air_conditioning']],
                ],
                'routePairs' => [
                    ['origin' => 'Roadport Terminal', 'destination' => 'Intercity Terminal', 'distance' => 440, 'duration' => 400, 'fare' => 22, 'bus' => 'CTL-001', 'departure_time' => '09:00'],
                    ['origin' => 'Intercity Terminal', 'destination' => 'Victoria Falls Terminus', 'distance' => 439, 'duration' => 400, 'fare' => 25, 'bus' => 'CTL-001', 'departure_time' => '07:30'],
                ],
            ],
            [
                'slug' => 'extra-city-bus-services',
                'name' => 'Extra City Bus Services',
                'registration_number' => 'ZW-OP-EXTRACITY',
                'buses' => [
                    ['key' => 'EXC-001', 'registration_number' => 'EXC-001', 'model' => 'Isuzu Super Long', 'class' => 'semi-luxury', 'seat_capacity' => 60, 'seats_per_row' => 4, 'amenities' => ['air_conditioning']],
                ],
                'routePairs' => [
                    ['origin' => 'Mbare Musika', 'destination' => 'Beitbridge Terminus', 'distance' => 580, 'duration' => 480, 'fare' => 22, 'bus' => 'EXC-001', 'departure_time' => '07:00'],
                    ['origin' => 'Mbare Musika', 'destination' => 'Masvingo Terminus', 'distance' => 292, 'duration' => 300, 'fare' => 12, 'bus' => 'EXC-001', 'departure_time' => '07:30'],
                ],
            ],
            [
                'slug' => 'king-lion-bus-services',
                'name' => 'King Lion Bus Services',
                'registration_number' => 'ZW-OP-KINGLION',
                'buses' => [
                    ['key' => 'KLB-001', 'registration_number' => 'KLB-001', 'model' => 'Foton Auman', 'class' => 'standard', 'seat_capacity' => 65, 'seats_per_row' => 4, 'amenities' => []],
                ],
                'routePairs' => [
                    ['origin' => 'Mbare Musika', 'destination' => 'Masvingo Terminus', 'distance' => 292, 'duration' => 330, 'fare' => 11, 'bus' => 'KLB-001', 'departure_time' => '06:30'],
                    ['origin' => 'Masvingo Terminus', 'destination' => 'Chiredzi Terminus', 'distance' => 155, 'duration' => 150, 'fare' => 8, 'bus' => 'KLB-001', 'departure_time' => '11:00'],
                ],
            ],
            [
                'slug' => 'munenzva-bus-services',
                'name' => 'Munenzva Bus Services',
                'registration_number' => 'ZW-OP-MUNENZVA',
                'buses' => [
                    ['key' => 'MUN-001', 'registration_number' => 'MUN-001', 'model' => 'Foton Auman', 'class' => 'standard', 'seat_capacity' => 65, 'seats_per_row' => 4, 'amenities' => []],
                ],
                'routePairs' => [
                    ['origin' => 'Mbare Musika', 'destination' => 'Masvingo Terminus', 'distance' => 292, 'duration' => 330, 'fare' => 10, 'bus' => 'MUN-001', 'departure_time' => '05:30'],
                    ['origin' => 'Mbare Musika', 'destination' => 'Gweru Terminus', 'distance' => 275, 'duration' => 300, 'fare' => 9, 'bus' => 'MUN-001', 'departure_time' => '06:00'],
                ],
            ],
        ];
    }

    /**
     * @param  array{slug: string, name: string, registration_number: string}  $definition
     */
    private function seedCompany(array $definition): Company
    {
        return Company::query()->updateOrCreate(
            ['slug' => $definition['slug']],
            [
                'name' => $definition['name'],
                'registration_number' => $definition['registration_number'],
                'status' => 'active',
                'currency' => 'USD',
                'settings' => [
                    'tax_rate' => 0,
                    'commission_rate' => 5,
                    'booking_service_fee' => 1,
                    'optional_services' => [],
                ],
            ],
        );
    }

    /**
     * @param  array<int, array{key: string, registration_number: string, model: string, class: string, seat_capacity: int, seats_per_row: int, amenities: array<int, string>}>  $busDefinitions
     * @return Collection<string, Bus> keyed by the definition's `key`
     */
    private function seedBuses(Company $company, array $busDefinitions): Collection
    {
        return collect($busDefinitions)->mapWithKeys(function (array $definition) use ($company): array {
            $bus = Bus::query()->updateOrCreate(
                ['registration_number' => $definition['registration_number']],
                [
                    'company_id' => $company->id,
                    'model' => $definition['model'],
                    'class' => $definition['class'],
                    'seat_capacity' => $definition['seat_capacity'],
                    'status' => 'available',
                    'amenities' => $definition['amenities'],
                ],
            );

            $this->seedSeats($bus, $definition['seat_capacity'], $definition['seats_per_row']);

            return [$definition['key'] => $bus];
        });
    }

    private function seedSeats(Bus $bus, int $capacity, int $seatsPerRow): void
    {
        $positions = str_split(substr('ABCDE', 0, $seatsPerRow));
        $rows = (int) ceil($capacity / $seatsPerRow);
        $seatIndex = 0;

        foreach (range(1, $rows) as $row) {
            foreach ($positions as $position) {
                if ($seatIndex >= $capacity) {
                    break;
                }

                Seat::query()->firstOrCreate(
                    ['bus_id' => $bus->id, 'number' => $row.$position],
                    ['type' => $row <= 2 ? 'premium' : 'standard'],
                );

                $seatIndex++;
            }
        }
    }

    /**
     * @param  Collection<string, Terminal>  $terminals
     * @param  Collection<string, Bus>  $buses
     * @param  array<int, array{origin: string, destination: string, distance: int, duration: int, fare: float, bus: string, departure_time: string}>  $routePairs
     */
    private function seedRoutesAndTrips(Company $company, Collection $terminals, Collection $buses, array $routePairs): void
    {
        foreach ($routePairs as $pair) {
            foreach ([[$pair['origin'], $pair['destination']], [$pair['destination'], $pair['origin']]] as [$originName, $destinationName]) {
                $route = TransportRoute::query()->updateOrCreate(
                    [
                        'company_id' => $company->id,
                        'origin_terminal_id' => $terminals[$originName]->id,
                        'destination_terminal_id' => $terminals[$destinationName]->id,
                    ],
                    [
                        'name' => $terminals[$originName]->city.' to '.$terminals[$destinationName]->city,
                        'distance_km' => $pair['distance'],
                        'duration_minutes' => $pair['duration'],
                        'active' => true,
                    ],
                );

                [$hour, $minute] = explode(':', $pair['departure_time']);
                $bus = $buses[$pair['bus']];

                foreach (range(1, 7) as $daysFromNow) {
                    $departure = now()->addDays($daysFromNow)->setTime((int) $hour, (int) $minute)->startOfMinute();

                    Trip::query()->updateOrCreate(
                        ['route_id' => $route->id, 'departs_at' => $departure],
                        [
                            'company_id' => $company->id,
                            'bus_id' => $bus->id,
                            'arrives_at' => $departure->copy()->addMinutes($pair['duration']),
                            'base_fare' => $pair['fare'],
                            'currency' => 'USD',
                            'status' => 'available',
                        ],
                    );
                }
            }
        }
    }
}
