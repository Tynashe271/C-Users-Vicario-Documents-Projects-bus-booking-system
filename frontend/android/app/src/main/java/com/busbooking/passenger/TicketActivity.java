package com.busbooking.passenger;

import android.graphics.Color;
import android.os.Bundle;
import android.util.Base64;
import android.webkit.WebView;
import android.widget.LinearLayout;

import com.busbooking.passenger.api.ApiClient;
import com.busbooking.passenger.util.Formats;

import org.json.JSONArray;
import org.json.JSONObject;

import java.nio.charset.StandardCharsets;

/** Booking details with one boarding QR code per passenger, shown to the conductor at boarding. */
public class TicketActivity extends BaseActivity {

    public static final String EXTRA_BOOKING_ID = "booking_id";

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        load();
    }

    private void load() {
        setBusy(true);
        api.get("/bookings/" + getIntent().getLongExtra(EXTRA_BOOKING_ID, 0), new ApiClient.Callback() {
            @Override
            public void onSuccess(JSONObject booking) {
                setBusy(false);
                render(booking);
            }

            @Override
            public void onError(String message) {
                setBusy(false);
                addText(message, com.google.android.material.R.attr.textAppearanceBodyLarge);
            }
        });
    }

    private void render(JSONObject booking) {
        content.removeAllViews();
        JSONObject trip = booking.optJSONObject("trip");
        JSONObject route = trip == null ? null : trip.optJSONObject("route");
        JSONObject company = trip == null ? null : trip.optJSONObject("company");
        addText(route == null ? "Your trip" : route.optString("name"), com.google.android.material.R.attr.textAppearanceHeadlineSmall);
        if (trip != null) {
            addText(Formats.day(trip.optString("departs_at")) + "\nDeparts " + Formats.time(trip.optString("departs_at")) + "  ·  Arrives " + Formats.time(trip.optString("arrives_at")),
                    com.google.android.material.R.attr.textAppearanceBodyLarge);
        }
        addText((company == null ? "" : company.optString("name") + "  ·  ") + "Reference " + booking.optString("reference") + "  ·  " + Formats.bookingStatus(booking.optString("status")),
                com.google.android.material.R.attr.textAppearanceBodyMedium);

        boolean confirmed = "confirmed".equals(booking.optString("status")) || "completed".equals(booking.optString("status"));
        if (!confirmed) {
            addText("Tickets appear here once your payment is confirmed.", com.google.android.material.R.attr.textAppearanceBodyLarge);
            return;
        }
        addText("Show each QR code to the conductor when boarding, with your ID. Arrive 30 minutes before departure.", com.google.android.material.R.attr.textAppearanceBodyMedium);

        JSONArray passengers = booking.optJSONArray("passengers");
        for (int index = 0; passengers != null && index < passengers.length(); index++) {
            JSONObject passenger = passengers.optJSONObject(index);
            JSONObject seat = passenger.optJSONObject("seat");
            JSONObject ticket = passenger.optJSONObject("ticket");
            addCard("Seat " + (seat == null ? "" : seat.optString("number")), passenger.optString("full_name"),
                    ticket == null ? "Ticket being issued" : "Ticket " + ticket.optString("status", "issued"), null, null);
            if (ticket != null) {
                addQrCode(ticket.optLong("id"));
            }
        }
    }

    /** The API returns the QR code as SVG; a WebView renders it without extra libraries. */
    private void addQrCode(long ticketId) {
        WebView qr = new WebView(this);
        qr.setBackgroundColor(Color.WHITE);
        qr.getSettings().setJavaScriptEnabled(false);
        LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(dp(240), dp(240));
        params.gravity = android.view.Gravity.CENTER_HORIZONTAL;
        params.bottomMargin = dp(20);
        content.addView(qr, params);
        api.getText("/tickets/" + ticketId + "/qr", new ApiClient.TextCallback() {
            @Override
            public void onSuccess(String svg) {
                String html = "<html><body style=\"margin:0;display:flex;align-items:center;justify-content:center;background:#fff\">"
                        + "<img alt=\"Boarding QR code\" style=\"width:100%;height:auto\" src=\"data:image/svg+xml;base64,"
                        + Base64.encodeToString(svg.getBytes(StandardCharsets.UTF_8), Base64.NO_WRAP) + "\"></body></html>";
                qr.loadDataWithBaseURL(null, html, "text/html", "UTF-8", null);
            }

            @Override
            public void onError(String message) {
                showMessage("QR code unavailable: " + message);
            }
        });
    }
}
