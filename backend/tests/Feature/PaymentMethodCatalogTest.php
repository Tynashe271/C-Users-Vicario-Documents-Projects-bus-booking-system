<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingPassenger;
use App\Models\Bus;
use App\Models\Company;
use App\Models\Seat;
use App\Models\Terminal;
use App\Models\TransportRoute;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentMethodCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_lists_demo_and_staff_confirmed_methods_but_not_unconfigured_gateways(): void
    {
        $codes = collect($this->getJson('/api/v1/payment-methods')->assertOk()->json('data'))->pluck('code')->all();

        $this->assertSame(['demo', 'whatsapp', 'bank_transfer', 'cash_branch', 'cash_agent', 'passenger_wallet'], $codes);
    }

    public function test_a_gateway_appears_once_it_is_configured(): void
    {
        config(['payments.providers.ecocash.initiate_url' => 'https://gateway.example.test/ecocash']);

        $method = collect($this->getJson('/api/v1/payment-methods')->json('data'))->firstWhere('code', 'ecocash');

        $this->assertSame(['code' => 'ecocash', 'label' => 'EcoCash', 'description' => 'Approve the payment on your phone.', 'confirmation' => 'gateway', 'wallet_funding' => true], $method);
    }

    public function test_demo_is_hidden_when_demo_payments_are_disabled(): void
    {
        config(['payments.providers' => array_diff_key(config('payments.providers'), ['demo' => true])]);

        $this->assertNotContains('demo', collect($this->getJson('/api/v1/payment-methods')->json('data'))->pluck('code'));
    }

    public function test_paying_with_an_unconfigured_gateway_is_refused_instead_of_left_pending(): void
    {
        [$user, $booking] = $this->bookingFixture();

        $this->actingAs($user)->postJson("/api/v1/bookings/{$booking->id}/payments", ['provider' => 'ecocash', 'amount' => 100], ['Idempotency-Key' => 'unconfigured-ecocash-1'])
            ->assertUnprocessable()->assertJsonValidationErrors('provider');
        $this->assertDatabaseMissing('payments', ['booking_id' => $booking->id]);
    }

    public function test_bank_transfer_gives_the_operators_own_account_and_reference(): void
    {
        [$user, $booking] = $this->bookingFixture(['account_name' => 'Zim Coaches (Pvt) Ltd', 'bank_name' => 'CBZ Bank', 'account_number' => '01234567890', 'branch' => 'Kwame Nkrumah']);

        $this->actingAs($user)->postJson("/api/v1/bookings/{$booking->id}/payments", ['provider' => 'bank_transfer', 'amount' => 100], ['Idempotency-Key' => 'bank-transfer-0001'])
            ->assertCreated()
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('provider_payload.instructions', 'Transfer USD 100.00 to Zim Coaches (Pvt) Ltd, CBZ Bank, account 01234567890, branch Kwame Nkrumah. Use reference BKBANK0001 so Zim Coaches can match your payment. Your ticket is issued once they confirm it.');
    }

    public function test_bank_transfer_is_refused_when_the_operator_has_no_bank_details(): void
    {
        config(['payments.providers.bank_transfer.instructions' => null]);
        [$user, $booking] = $this->bookingFixture();

        $this->actingAs($user)->postJson("/api/v1/bookings/{$booking->id}/payments", ['provider' => 'bank_transfer', 'amount' => 100], ['Idempotency-Key' => 'bank-transfer-0002'])
            ->assertUnprocessable()->assertJsonValidationErrors('provider');
    }

    public function test_wallet_can_only_be_funded_by_self_confirming_methods(): void
    {
        $user = User::factory()->create();

        foreach (['cash_branch', 'bank_transfer', 'whatsapp'] as $provider) {
            $this->actingAs($user)->postJson('/api/v1/wallet/deposits', ['amount' => 20, 'reference' => "TOPUP-$provider", 'provider' => $provider])
                ->assertUnprocessable()->assertJsonValidationErrors('provider');
        }
        $this->postJson('/api/v1/wallet/deposits', ['amount' => 20, 'reference' => 'TOPUP-demo', 'provider' => 'demo'])->assertCreated();
    }

    /**
     * @param  array<string, string>|null  $bankDetails
     * @return array{User, Booking}
     */
    private function bookingFixture(?array $bankDetails = null): array
    {
        $company = Company::create(['name' => 'Zim Coaches', 'slug' => 'zim-coaches', 'status' => 'active', 'settings' => [], 'bank_details' => $bankDetails]);
        $user = User::factory()->create();
        $origin = Terminal::create(['name' => 'Harare', 'city' => 'Harare', 'country' => 'ZW']);
        $destination = Terminal::create(['name' => 'Mutare', 'city' => 'Mutare', 'country' => 'ZW']);
        $route = TransportRoute::create(['company_id' => $company->id, 'origin_terminal_id' => $origin->id, 'destination_terminal_id' => $destination->id, 'name' => 'Harare-Mutare', 'duration_minutes' => 240]);
        $bus = Bus::create(['company_id' => $company->id, 'registration_number' => 'BANK123', 'model' => 'Scania', 'seat_capacity' => 1]);
        $seat = Seat::create(['bus_id' => $bus->id, 'number' => '1A']);
        $trip = Trip::create(['company_id' => $company->id, 'route_id' => $route->id, 'bus_id' => $bus->id, 'departs_at' => now()->addDay(), 'arrives_at' => now()->addDay()->addHours(4), 'base_fare' => 100, 'currency' => 'USD', 'status' => 'published']);
        $booking = Booking::create(['public_id' => Str::uuid(), 'reference' => 'BKBANK0001', 'company_id' => $company->id, 'trip_id' => $trip->id, 'user_id' => $user->id, 'contact_name' => 'Farai Ndlovu', 'contact_email' => $user->email, 'contact_phone' => '+263772222222', 'subtotal' => 100, 'total' => 100, 'currency' => 'USD', 'status' => 'pending_payment', 'payable_until' => now()->addMinutes(20)]);
        BookingPassenger::create(['booking_id' => $booking->id, 'trip_id' => $trip->id, 'seat_id' => $seat->id, 'full_name' => 'Farai Ndlovu', 'type' => 'adult', 'fare' => 100]);

        return [$user, $booking];
    }
}
