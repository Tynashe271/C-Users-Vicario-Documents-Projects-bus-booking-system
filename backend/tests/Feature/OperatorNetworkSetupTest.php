<?php

namespace Tests\Feature;

use App\Models\Bus;
use App\Models\Company;
use App\Models\RecurringSchedule;
use App\Models\Terminal;
use App\Models\TransportRoute;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Covers what a real operator needs to go live with no seeded demo data: add a bus that is
 * immediately bookable, get its documents approved, publish timetables and change prices.
 */
class OperatorNetworkSetupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_adding_a_bus_with_seats_per_row_creates_a_bookable_seat_plan(): void
    {
        [$company, $operator] = $this->operator();
        Sanctum::actingAs($operator);

        $response = $this->postJson('/api/v1/fleet/buses', ['registration_number' => 'AEZ 1234', 'model' => 'Yutong ZK6122', 'class' => 'standard', 'seat_capacity' => 10, 'seats_per_row' => 4]);

        $response->assertCreated()->assertJsonPath('seats_count', 10);
        $bus = Bus::where('registration_number', 'AEZ 1234')->firstOrFail();
        $this->assertSame($company->id, $bus->company_id);
        $this->assertSame(['1A', '1B', '1C', '1D', '2A', '2B', '2C', '2D', '3A', '3B'], $bus->seats()->orderBy('id')->pluck('number')->all());
        $this->assertDatabaseHas('seats', ['bus_id' => $bus->id, 'number' => '1A', 'position' => 'window']);
        $this->assertDatabaseHas('seats', ['bus_id' => $bus->id, 'number' => '1B', 'position' => 'aisle']);
    }

    public function test_platform_administrator_reviews_and_downloads_pending_bus_documents(): void
    {
        Storage::fake('local');
        [$company, $operator] = $this->operator();
        $bus = Bus::create(['company_id' => $company->id, 'registration_number' => 'AEZ 1234', 'model' => 'Yutong', 'seat_capacity' => 50]);
        Sanctum::actingAs($operator);
        $this->post('/api/v1/fleet/buses/'.$bus->id.'/documents', ['document_type' => 'insurance', 'code' => 'POL-77', 'expires_on' => now()->addYear()->toDateString(), 'document' => UploadedFile::fake()->create('insurance.pdf', 50, 'application/pdf')], ['Accept' => 'application/json'])->assertCreated();
        $this->getJson('/api/v1/admin/bus-documents')->assertForbidden();

        Sanctum::actingAs($this->administrator());
        $listing = $this->getJson('/api/v1/admin/bus-documents')->assertOk()
            ->assertJsonPath('data.0.document_type', 'insurance')
            ->assertJsonPath('data.0.bus.registration_number', 'AEZ 1234')
            ->assertJsonPath('data.0.bus.company.name', $company->name);
        $documentId = $listing->json('data.0.id');
        $this->get('/api/v1/admin/bus-documents/'.$documentId.'/file')->assertOk()->assertDownload();
        $this->patchJson('/api/v1/fleet/documents/'.$documentId.'/verification', ['decision' => 'approved'])->assertOk();

        $this->getJson('/api/v1/admin/bus-documents')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_changing_a_timetable_fare_reprices_only_future_unsold_departures(): void
    {
        $this->travelTo('2026-12-01 06:00:00');
        [$company, $operator] = $this->operator();
        $route = $this->route($company);
        $bus = $this->approvedBus($company);
        Sanctum::actingAs($operator);
        $scheduleId = $this->postJson('/api/v1/schedules', ['name' => 'Daily 08:00', 'route_id' => $route->id, 'bus_id' => $bus->id, 'days_of_week' => [1, 2, 3, 4, 5, 6, 7], 'departure_time' => '08:00', 'timezone' => 'Africa/Harare', 'starts_on' => '2026-12-01', 'fare' => 30, 'currency' => 'USD', 'generate_days' => 3])->assertCreated()->json('schedule.id');
        $departed = Trip::where('schedule_id', $scheduleId)->orderBy('departs_at')->firstOrFail();
        $departed->update(['status' => 'departed']);

        $this->putJson('/api/v1/schedules/'.$scheduleId, ['fare' => 35.5])->assertOk()->assertJsonPath('trips_repriced', 3);

        $this->assertSame('35.50', RecurringSchedule::findOrFail($scheduleId)->amount);
        $this->assertSame('30.00', (string) $departed->refresh()->base_fare);
        $this->assertSame(3, Trip::where('schedule_id', $scheduleId)->where('base_fare', 35.5)->count());
    }

    public function test_operator_cannot_move_records_to_another_company_or_use_its_buses(): void
    {
        [$company, $operator] = $this->operator();
        $otherCompany = Company::create(['name' => 'Other Coaches', 'slug' => 'other-coaches', 'status' => 'active']);
        $route = $this->route($company);
        $bus = $this->approvedBus($company);
        $otherBus = $this->approvedBus($otherCompany, 'OTHER 1');
        $trip = Trip::create(['company_id' => $company->id, 'route_id' => $route->id, 'bus_id' => $bus->id, 'departs_at' => now()->addDay(), 'arrives_at' => now()->addDay()->addHours(6), 'base_fare' => 30, 'currency' => 'USD', 'status' => 'published']);
        Sanctum::actingAs($operator);

        $this->putJson('/api/v1/management/routes/records/'.$route->id, ['company_id' => $otherCompany->id, 'name' => 'Renamed'])->assertOk();
        $this->putJson('/api/v1/management/trips/records/'.$trip->id, ['bus_id' => $otherBus->id])->assertStatus(422);
        $this->putJson('/api/v1/management/trips/records/'.$trip->id, ['base_fare' => 32])->assertOk()->assertJsonPath('data.base_fare', '32.00');

        $this->assertSame($company->id, $route->refresh()->company_id);
        $this->assertSame($bus->id, $trip->refresh()->bus_id);
    }

    public function test_inactive_stations_are_hidden_from_passengers_and_operators(): void
    {
        Terminal::create(['name' => 'Roadport Terminal', 'city' => 'Harare', 'country' => 'ZW']);
        Terminal::create(['name' => 'Closed Rank', 'city' => 'Harare', 'country' => 'ZW', 'active' => false]);

        $this->getJson('/api/v1/terminals')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Roadport Terminal');
    }

    public function test_a_fresh_install_seeds_real_stations_but_no_operators_or_logins(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('terminals', ['name' => 'Roadport Terminal', 'city' => 'Harare', 'country' => 'ZW', 'latitude' => null]);
        $this->assertDatabaseCount('companies', 0);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('trips', 0);

        $this->artisan('app:create-platform-administrator', ['email' => 'Owner@Example.test'])
            ->expectsOutputToContain('Created platform administrator owner@example.test')
            ->assertSuccessful();
        $administrator = User::where('email', 'owner@example.test')->firstOrFail();
        $this->assertTrue($administrator->hasRole('super_administrator'));
        $this->assertNull($administrator->company_id);
    }

    /** @return array{0: Company, 1: User} */
    private function operator(): array
    {
        $company = Company::create(['name' => 'Harare Coaches', 'slug' => 'harare-coaches', 'status' => 'active']);
        $operator = User::factory()->create(['company_id' => $company->id, 'role' => 'company_administrator']);
        $operator->assignRole('company_administrator');

        return [$company, $operator];
    }

    private function administrator(): User
    {
        $administrator = User::factory()->create(['company_id' => null, 'role' => 'super_administrator']);
        $administrator->assignRole('super_administrator');

        return $administrator;
    }

    private function route(Company $company): TransportRoute
    {
        $origin = Terminal::create(['name' => 'Roadport Terminal', 'city' => 'Harare', 'country' => 'ZW']);
        $destination = Terminal::create(['name' => 'Renkini Bus Terminus', 'city' => 'Bulawayo', 'country' => 'ZW']);

        return TransportRoute::create(['company_id' => $company->id, 'origin_terminal_id' => $origin->id, 'destination_terminal_id' => $destination->id, 'name' => 'Harare to Bulawayo', 'duration_minutes' => 360]);
    }

    private function approvedBus(Company $company, string $registration = 'AEZ 1234'): Bus
    {
        $bus = Bus::create(['company_id' => $company->id, 'registration_number' => $registration, 'model' => 'Yutong', 'seat_capacity' => 50, 'status' => 'available']);
        foreach (['insurance', 'permit'] as $documentType) {
            $bus->documents()->create(['company_id' => $company->id, 'document_type' => $documentType, 'file_path' => "documents/{$documentType}.pdf", 'expires_on' => today()->addYear(), 'status' => 'approved']);
        }

        return $bus;
    }
}
