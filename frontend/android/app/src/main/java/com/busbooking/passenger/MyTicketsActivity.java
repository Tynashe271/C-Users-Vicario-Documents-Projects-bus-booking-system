package com.busbooking.passenger;

import android.content.Intent;
import android.os.Bundle;

import com.busbooking.passenger.api.ApiClient;
import com.busbooking.passenger.util.Formats;

import org.json.JSONArray;
import org.json.JSONObject;

/** The signed-in passenger's bookings, newest first. */
public class MyTicketsActivity extends BaseActivity {

    @Override
    protected void onResume() {
        super.onResume();
        content.removeAllViews();
        if (!api.session().isSignedIn()) {
            addText("Sign in to see your tickets.", com.google.android.material.R.attr.textAppearanceBodyLarge);
            addButton("Sign in", view -> startActivity(new Intent(this, LoginActivity.class)));
            return;
        }
        setBusy(true);
        api.get("/bookings?per_page=50", new ApiClient.Callback() {
            @Override
            public void onSuccess(JSONObject body) {
                setBusy(false);
                content.removeAllViews();
                showBookings(body.optJSONArray("data"));
            }

            @Override
            public void onError(String message) {
                setBusy(false);
                addText(message, com.google.android.material.R.attr.textAppearanceBodyLarge);
            }
        });
    }

    private void showBookings(JSONArray bookings) {
        if (bookings == null || bookings.length() == 0) {
            addText("No bookings yet. Your tickets will appear here.", com.google.android.material.R.attr.textAppearanceBodyLarge);
            return;
        }
        for (int index = 0; index < bookings.length(); index++) {
            JSONObject booking = bookings.optJSONObject(index);
            JSONObject trip = booking.optJSONObject("trip");
            JSONObject route = trip == null ? null : trip.optJSONObject("route");
            String status = booking.optString("status");
            String when = trip == null ? "" : Formats.day(trip.optString("departs_at")) + " at " + Formats.time(trip.optString("departs_at"));
            Class<?> target = "pending_payment".equals(status) ? PaymentActivity.class : TicketActivity.class;
            String extra = target == PaymentActivity.class ? PaymentActivity.EXTRA_BOOKING_ID : TicketActivity.EXTRA_BOOKING_ID;
            addCard(Formats.bookingStatus(status), route == null ? booking.optString("reference") : route.optString("name"),
                    when, booking.optString("reference") + "  ·  " + Formats.money(booking.optString("currency"), booking.optString("total")),
                    view -> startActivity(new Intent(this, target).putExtra(extra, booking.optLong("id"))));
        }
    }
}
