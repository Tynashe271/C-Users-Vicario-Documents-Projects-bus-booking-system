<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\PlatformResource;
use App\Services\BookingService;
use App\Services\FinanceService;
use App\Services\PassengerJourneyNotificationService;
use App\Services\TicketDeliveryService;
use App\Services\TripOccupancyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Payments collected outside Mufambi (WhatsApp orders, cash, bank transfer, POS) stay pending
 * until operator staff confirm the money arrived. Confirming one issues the passenger's tickets.
 */
class StaffConfirmedPaymentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $companyId = $this->authorisedCompanyId($request);

        $payments = Payment::query()
            ->with(['booking:id,reference,company_id,contact_name,contact_phone,total,currency,status,payable_until,trip_id', 'booking.trip:id,route_id,departs_at', 'booking.trip.route:id,name'])
            ->where('status', 'pending')
            ->whereIn('provider', config('payments.staff_confirmed_providers'))
            ->whereHas('booking', fn ($booking) => $booking->where('company_id', $companyId)->where('status', 'pending_payment')->where('payable_until', '>', now()))
            ->oldest('id')
            ->get();

        return response()->json(['data' => $payments]);
    }

    public function confirm(Request $request, Payment $payment, BookingService $bookingService, FinanceService $financeService, TicketDeliveryService $delivery, PassengerJourneyNotificationService $notifications, TripOccupancyService $occupancy): JsonResponse
    {
        $companyId = $this->authorisedCompanyId($request);
        $validated = $request->validate([
            'collected_via' => ['required', Rule::in(['ecocash', 'onemoney', 'innbucks', 'cash', 'bank_transfer', 'card', 'other'])],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        // One transaction: if issuing tickets fails, the payment goes back to pending instead of
        // being left "paid" against an unconfirmed booking.
        $payment = DB::transaction(function () use ($request, $payment, $companyId, $validated, $bookingService, $financeService, $delivery, $notifications, $occupancy): Payment {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $booking = Booking::whereKey($payment->booking_id)->lockForUpdate()->firstOrFail();
            abort_unless($booking->company_id === $companyId && in_array($payment->provider, config('payments.staff_confirmed_providers'), true), 404);
            abort_unless($payment->status === 'pending', 409, 'This payment is no longer awaiting confirmation.');
            abort_unless($booking->status === 'pending_payment' && $booking->payable_until?->isFuture(), 409, 'This booking has expired and its seats were released. Ask the passenger to book again.');

            $payment->update([
                'status' => 'paid',
                'paid_at' => now(),
                'provider_payload' => [...($payment->provider_payload ?? []), 'staff_confirmation' => [...$validated, 'confirmed_by' => $request->user()->id, 'confirmed_at' => now()->toIso8601String()]],
            ]);
            (new PlatformResource)->useModule('audit_logs')->fill([
                'company_id' => $companyId, 'user_id' => $request->user()->id, 'code' => 'payment.staff_confirmed.'.Str::uuid(), 'name' => 'Payment confirmed by staff', 'status' => 'recorded',
                'data' => ['record_type' => Payment::class, 'record_id' => $payment->id, 'booking_reference' => $booking->reference, 'amount' => (float) $payment->amount, 'collected_via' => $validated['collected_via'], 'ip_address' => $request->ip()],
            ])->save();
            $bookingService->confirmIfFullyPaid($booking, $payment, $financeService, $delivery, $notifications, $occupancy);

            return $payment;
        });

        return response()->json(['data' => $payment->refresh(), 'booking_status' => $payment->booking()->value('status')]);
    }

    public function decline(Request $request, Payment $payment, BookingService $bookingService): JsonResponse
    {
        $companyId = $this->authorisedCompanyId($request);
        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $payment = DB::transaction(function () use ($payment, $companyId, $validated, $request): Payment {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            abort_unless($payment->booking()->value('company_id') === $companyId && in_array($payment->provider, config('payments.staff_confirmed_providers'), true), 404);
            abort_unless($payment->status === 'pending', 409, 'This payment is no longer awaiting confirmation.');
            $payment->update(['status' => 'failed', 'provider_payload' => [...($payment->provider_payload ?? []), 'staff_decline' => ['reason' => $validated['reason'], 'declined_by' => $request->user()->id, 'declined_at' => now()->toIso8601String()]]]);

            return $payment;
        });
        $bookingService->releaseAfterPermanentPaymentFailure($payment->booking);

        return response()->json(['data' => $payment->refresh(), 'booking_status' => $payment->booking()->value('status')]);
    }

    private function authorisedCompanyId(Request $request): int
    {
        $user = $request->user();
        abort_unless($user->company_id && ($user->can('finance.manage') || $user->can('bookings.manage')), 403);

        return (int) $user->company_id;
    }
}
