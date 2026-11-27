<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed what a real installation needs: roles and permissions plus real bus stations.
     *
     * Operators, buses, routes, timetables and prices are entered by the operators themselves.
     * Create the first platform administrator with `php artisan app:create-platform-administrator`.
     * Sample operators and demo accounts for local development: `php artisan db:seed --class=DemoDataSeeder`.
     */
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);
        $this->call(ZimbabweTerminalSeeder::class);
    }
}
