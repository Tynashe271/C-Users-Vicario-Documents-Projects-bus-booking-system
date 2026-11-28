<?php

namespace Tests\Feature;

use App\Jobs\DeliverPlatformNotification;
use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\Bus;
use App\Models\Company;
use App\Models\Seat;
use App\Models\Terminal;
use App\Models\TransportRoute;
use App\Models\Trip;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class WhatsAppOrderingTest extends TestCase
{
    use RefreshDatabase;

    public function test_whatsapp_order_links_to_the_operator_and_holds_seats_longer(): void
    {
        [$passenger, $booking] = $this->bookingFixture(whatsappNumber: '+263 77 123 4567');

        $response = $this->actingAs($passenger)->postJson("/api/v1/bookings/{$booking->id}/payments", ['provider' => 'whatsapp', 'amount' => 100], ['Idempotency-Key' => 'whatsapp-order-0001'])
            ->assertCreated()
            ->assertJsonPath('status', 'pending');

        $redirectUrl = $response->json('provider_payload.redirect_url');
        $this->assertStringStartsWith('https://wa.me/263771234567?text=', $redirectUrl);
        $message = rawurldecode(Str::after($redirectUrl, '?text='));
        $this->assertStringContainsString('Booking reference: BKWHATSAPP', $message);
        $this->assertStringContainsString('Amount due: USD 100.00', $message);
        $this->assertTrue($booking->fresh()->payable_until->gt(now()->addMinutes(55)));
        $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'status' => 'pending_payment']);
        $this->assertDatabaseMissing('tickets', ['booking_id' => $booking->id]);
    }

    public function test_whatsapp_order_is_refused_when_operator_has_no_number(): void
    {
        config(['payments.whatsapp.default_number' => null]);
        [$passenger, $booking] = $this->bookingFixture(whatsappNumber: null);

        $this->actingAs($passenger)->postJson("/api/v1/bookings/{$booking->id}/payments", ['provider' => 'whatsapp', 'amount' => 100], ['Idempotency-Key' => 'whatsapp-order-0002'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('provider');
    }

    public function test_operator_confirming_a_whatsapp_payment_issues_tickets(): void
    {
        Queue::fake([DeliverPlatformNotification::class]);
        [$passenger, $booking, $company] = $this->bookingFixture(whatsappNumber: '263771234567');
        $paymentId = $this->actingAs($passenger)->postJson("/api/v1/bookings/{$booking->id}/payments", ['provider' => 'whatsapp', 'amount' => 100], ['Idempotency-Key' => 'whatsapp-order-0003'])->json('id');
        $staff = $this->operatorStaff($company);

        $this->actingAs($staff)->getJson('/api/v1/operator/pending-payments')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.booking.reference', 'BKWHATSAPP');

        $this->postJson("/api/v1/operator/pending-payments/{$paymentId}/confirmation", ['collected_via' => 'ecocash', 'reference' => 'MP261126.1234.A00001'])
            ->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('booking_status', 'confirmed')
            ->assertJsonPath('data.provider_payload.staff_confirmation.confirmed_by', $staff->id);

        $this->assertDatabaseHas('tickets', ['booking_passenger_id' => $booking->passengers()->value('id')]);
        $this->postJson("/api/v1/operator/pending-payments/{$paymentId}/confirmation", ['collected_via' => 'ecocash'])->assertConflict();
        $this->getJson('/api/v1/operator/pending-payments')->assertOk()->assertJsonCount(0, 'data');
        Queue::assertPushed(DeliverPlatformNotification::class);
    }

    public function test_confirmation_still_issues_tickets_when_live_seat_updates_are_down(): void
    {
        Queue::fake([DeliverPlatformNotification::class]);
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key', 'broadcasting.connections.reverb.secret' => 'test-secret', 'broadcasting.connections.reverb.app_id' => 'test-app',
            'broadcasting.connections.reverb.options' => ['host' => '127.0.0.1', 'port' => 1, 'scheme' => 'http', 'useTLS' => false],
        ]);
        [$passenger, $booking, $company] = $this->bookingFixture(whatsappNumber: '263771234567');
        $paymentId = $this->actingAs($passenger)->postJson("/api/v1/bookings/{$booking->id}/payments", ['provider' => 'whatsapp', 'amount' => 100], ['Idempotency-Key' => 'whatsapp-order-0007'])->json('id');

        $this->actingAs($this->operatorStaff($company))->postJson("/api/v1/operator/pending-payments/{$paymentId}/confirmation", ['collected_via' => 'ecocash'])
            ->assertOk()
            ->assertJsonPath('booking_status', 'confirmed');

        $this->assertDatabaseHas('payments', ['id' => $paymentId, 'status' => 'paid']);
        $this->assertDatabaseHas('tickets', ['booking_passenger_id' => $booking->passengers()->value('id')]);
    }

    public function test_staff_of_another_operator_cannot_see_or_confirm_the_payment(): void
    {
        [$passenger, $booking] = $this->bookingFixture(whatsappNumber: '263771234567');
        $paymentId = $this->actingAs($passenger)->postJson("/api/v1/bookings/{$booking->id}/payments", ['provider' => 'whatsapp', 'amount' => 100], ['Idempotency-Key' => 'whatsapp-order-0004'])->json('id');
        $otherCompany = Company::create(['name' => 'Rival Coaches', 'slug' => 'rival-coaches', 'status' => 'active', 'settings' => []]);
        $rivalStaff = $this->operatorStaff($otherCompany);

        $this->actingAs($rivalStaff)->getJson('/api/v1/operator/pending-payments')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson("/api/v1/operator/pending-payments/{$paymentId}/confirmation", ['collected_via' => 'cash'])->assertNotFound();
        $this->actingAs($passenger)->postJson("/api/v1/operator/pending-payments/{$paymentId}/confirmation", ['collected_via' => 'cash'])->assertForbidden();

        $this->assertDatabaseHas('payments', ['id' => $paymentId, 'status' => 'pending']);
    }

    public function test_expired_whatsapp_booking_cannot_be_confirmed(): void
    {
        [$passenger, $booking, $company] = $this->bookingFixture(whatsappNumber: '263771234567');
        $paymentId = $this->actingAs($passenger)->postJson("/api/v1/bookings/{$booking->id}/payments", ['provider' => 'whatsapp', 'amount' => 100], ['Idempotency-Key' => 'whatsapp-order-0005'])->json('id');
        $this->travel(2)->hours();

        $this->actingAs($this->operatorStaff($company))->postJson("/api/v1/operator/pending-payments/{$paymentId}/confirmation", ['collected_via' => 'ecocash'])
            ->assertConflict();
        $this->assertDatabaseHas('payments', ['id' => $paymentId, 'status' => 'pending']);
    }

    public function test_operator_declining_a_payment_releases_the_seats(): void
    {
        [$passenger, $booking, $company] = $this->bookingFixture(whatsappNumber: '263771234567');
        $paymentId = $this->actingAs($passenger)->postJson("/api/v1/bookings/{$booking->id}/payments", ['provider' => 'whatsapp', 'amount' => 100], ['Idempotency-Key' => 'whatsapp-order-0006'])->json('id');

        $this->actingAs($this->operatorStaff($company))->postJson("/api/v1/operator/pending-payments/{$paymentId}/decline", ['reason' => 'Passenger never paid'])
            ->assertOk()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('booking_status', 'payment_failed');
        $this->assertDatabaseMissing('booking_passengers', ['booking_id' => $booking->id]);
    }

    public function test_wallet_cannot_be_topped_up_by_whatsapp(): void
    {
        $this->actingAs(User::factory()->create())->postJson('/api/v1/wallet/deposits', ['amount' => 20, 'reference' => 'WA-TOPUP', 'provider' => 'whatsapp'])
            ->assertUnprocessable()->assertJsonValidationErrors('provider');
    }

    private function operatorStaff(Company $company): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $staff = User::factory()->create(['company_id' => $company->id]);
        $staff->assignRole('company_administrator');

        return $staff;
    }

    /** @return array{User, Booking, Company} */
    private function bookingFixture(?string $whatsappNumber): array
    {
        $company = Company::create(['name' => 'Zim Coaches', 'slug' => 'zim-coaches', 'status' => 'active', 'settings' => [], 'support_information' => ['whatsapp_number' => $whatsappNumber]]);
        $passenger = User::factory()->create();
        $origin = Terminal::create(['name' => 'Harare', 'city' => 'Harare', 'country' => 'ZW']);
        $destination = Terminal::create(['name' => 'Bulawayo', 'city' => 'Bulawayo', 'country' => 'ZW']);
        $route = TransportRoute::create(['company_id' => $company->id, 'origin_terminal_id' => $origin->id, 'destination_terminal_id' => $destination->id, 'name' => 'Harare-Bulawayo', 'duration_minutes' => 360]);
        $bus = Bus::create(['company_id' => $company->id, 'registration_number' => 'WA123', 'model' => 'Scania', 'seat_capacity' => 1]);
        $seat = Seat::create(['bus_id' => $bus->id, 'number' => '1A']);
        $trip = Trip::create(['company_id' => $company->id, 'route_id' => $route->id, 'bus_id' => $bus->id, 'departs_at' => now()->addDays(2), 'arrives_at' => now()->addDays(2)->addHours(6), 'base_fare' => 100, 'currency' => 'USD', 'status' => 'published']);
        $booking = Booking::create(['public_id' => Str::uuid(), 'reference' => 'BKWHATSAPP', 'company_id' => $company->id, 'trip_id' => $trip->id, 'user_id' => $passenger->id, 'contact_name' => 'Tendai Moyo', 'contact_email' => $passenger->email, 'contact_phone' => '+263771111111', 'subtotal' => 100, 'total' => 100, 'currency' => 'USD', 'status' => 'pending_payment', 'payable_until' => now()->addMinutes(10)]);
        BookingPassenger::create(['booking_id' => $booking->id, 'trip_id' => $trip->id, 'seat_id' => $seat->id, 'full_name' => 'Tendai Moyo', 'type' => 'adult', 'fare' => 100]);

        return [$passenger, $booking, $company];
    }
}
