<?php

namespace Tests\Feature;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\TestCase;

class RouteRegistrationTest extends TestCase
{
    /**
     * Duplicate route names make `php artisan route:cache` fail, which breaks deployments.
     */
    public function test_every_route_name_is_unique(): void
    {
        $duplicateNames = collect(RouteFacade::getRoutes()->getRoutes())
            ->map(fn (Route $route): ?string => $route->getName())
            ->filter()
            ->countBy()
            ->filter(fn (int $count): bool => $count > 1)
            ->keys()
            ->all();

        $this->assertSame([], $duplicateNames, 'Duplicate route names: '.implode(', ', $duplicateNames));
    }

    public function test_module_and_management_record_routes_have_distinct_names(): void
    {
        $this->assertSame('/api/v1/modules/trips/records', route('modules.records.index', ['module' => 'trips'], false));
        $this->assertSame('/api/v1/management/users/records/5', route('management.records.show', ['resource' => 'users', 'id' => 5], false));
    }
}
