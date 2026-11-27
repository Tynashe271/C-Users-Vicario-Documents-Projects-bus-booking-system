package com.busbooking.passenger;

import android.content.Intent;
import android.os.Bundle;
import android.view.View;
import android.widget.RadioButton;
import android.widget.RadioGroup;

import com.busbooking.passenger.api.ApiClient;
import com.busbooking.passenger.util.Formats;
import com.google.android.material.button.MaterialButton;
import com.google.android.material.radiobutton.MaterialRadioButton;

import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

import java.util.ArrayList;
import java.util.Collections;
import java.util.List;
import java.util.UUID;

/**
 * Pays for a booking with the methods the backend says work right now (GET /payment-methods):
 * a test payment while demo mode is on, configured mobile-money/card gateways, and methods the
 * operator confirms (WhatsApp, bank transfer, cash).
 */
public class PaymentActivity extends BaseActivity {

    public static final String EXTRA_BOOKING_ID = "booking_id";

    private long bookingId;
    private JSONObject booking;
    private List<JSONObject> methods;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        bookingId = getIntent().getLongExtra(EXTRA_BOOKING_ID, 0);
        load();
    }

    private void load() {
        setBusy(true);
        api.get("/bookings/" + bookingId, new ApiClient.Callback() {
            @Override
            public void onSuccess(JSONObject body) {
                booking = body;
                if ("confirmed".equals(body.optString("status"))) {
                    setBusy(false);
                    openTicket();
                    return;
                }
                if (methods != null) {
                    setBusy(false);
                    render();
                    return;
                }
                loadMethods();
            }

            @Override
            public void onError(String message) {
                setBusy(false);
                showLoadError(message);
            }
        });
    }

    private void loadMethods() {
        api.get("/payment-methods", new ApiClient.Callback() {
            @Override
            public void onSuccess(JSONObject body) {
                setBusy(false);
                methods = new ArrayList<>();
                JSONArray data = body.optJSONArray("data");
                for (int index = 0; data != null && index < data.length(); index++) {
                    JSONObject method = data.optJSONObject(index);
                    // The app has no wallet PIN screen yet; wallet payments stay on the website.
                    if (!"passenger_wallet".equals(method.optString("code"))) {
                        methods.add(method);
                    }
                }
                render();
            }

            @Override
            public void onError(String message) {
                setBusy(false);
                showLoadError(message);
            }
        });
    }

    private void showLoadError(String message) {
        content.removeAllViews();
        addText(message, com.google.android.material.R.attr.textAppearanceBodyLarge);
        addButton("Try again", view -> load());
    }

    private void render() {
        content.removeAllViews();
        String total = Formats.money(booking.optString("currency"), booking.optString("total"));
        addText("Booking " + booking.optString("reference"), com.google.android.material.R.attr.textAppearanceTitleLarge);
        addText(Formats.bookingStatus(booking.optString("status")) + "  ·  Total " + total, com.google.android.material.R.attr.textAppearanceBodyLarge);

        if (!"pending_payment".equals(booking.optString("status"))) {
            addText("This booking can no longer be paid. Please search again to make a new booking.", com.google.android.material.R.attr.textAppearanceBodyMedium);
            return;
        }
        String payableUntil = booking.optString("payable_until");
        if (!payableUntil.isEmpty() && !"null".equals(payableUntil)) {
            addText("Pay by " + Formats.time(payableUntil) + " or the seats are released.", com.google.android.material.R.attr.textAppearanceBodyMedium);
        }

        JSONObject pending = latestPendingPayment();
        if (pending != null) {
            renderPendingPayment(pending);
            return;
        }
        if (methods.isEmpty()) {
            addText("No payment methods are available right now. Please try again later or contact the operator.", com.google.android.material.R.attr.textAppearanceBodyMedium);
            return;
        }

        addText("How would you like to pay?", com.google.android.material.R.attr.textAppearanceTitleMedium);
        RadioGroup group = new RadioGroup(this);
        int[] optionIds = new int[methods.size()];
        for (int index = 0; index < methods.size(); index++) {
            JSONObject method = methods.get(index);
            RadioButton option = new MaterialRadioButton(this);
            optionIds[index] = View.generateViewId();
            option.setId(optionIds[index]);
            option.setText(method.optString("label") + "\n" + method.optString("description"));
            option.setPadding(dp(8), dp(10), 0, dp(10));
            group.addView(option);
        }
        group.check(optionIds[0]);
        content.addView(group);
        MaterialButton payButton = addButton("Pay " + total, null);
        payButton.setOnClickListener(view -> {
            int checked = group.getCheckedRadioButtonId();
            for (int index = 0; index < optionIds.length; index++) {
                if (optionIds[index] == checked) {
                    startPayment(methods.get(index).optString("code"), payButton);
                    return;
                }
            }
            showMessage("Choose how you would like to pay.");
        });
    }

    private JSONObject latestPendingPayment() {
        JSONArray payments = booking.optJSONArray("payments");
        JSONObject latest = null;
        for (int index = 0; payments != null && index < payments.length(); index++) {
            JSONObject payment = payments.optJSONObject(index);
            if ("pending".equals(payment.optString("status")) && (latest == null || payment.optLong("id") > latest.optLong("id"))) {
                latest = payment;
            }
        }
        return latest;
    }

    private void startPayment(String provider, MaterialButton payButton) {
        payButton.setEnabled(false);
        setBusy(true);
        JSONObject body = new JSONObject();
        try {
            body.put("provider", provider)
                    .put("amount", booking.optString("total"))
                    .put("context", new JSONObject().put("channel", "passenger_android"));
        } catch (JSONException exception) {
            setBusy(false);
            payButton.setEnabled(true);
            return;
        }
        api.post("/bookings/" + bookingId + "/payments", body, Collections.singletonMap("Idempotency-Key", "android-" + UUID.randomUUID()), new ApiClient.Callback() {
            @Override
            public void onSuccess(JSONObject payment) {
                setBusy(false);
                if ("paid".equals(payment.optString("status"))) {
                    openTicket();
                    return;
                }
                // WhatsApp chats and gateway checkouts continue in another app or the browser.
                String redirectUrl = redirectUrl(payment);
                if (redirectUrl.startsWith("https://")) {
                    openUrl(redirectUrl);
                }
                load();
            }

            @Override
            public void onError(String message) {
                setBusy(false);
                payButton.setEnabled(true);
                showMessage(message);
            }
        });
    }

    private static String redirectUrl(JSONObject payment) {
        JSONObject payload = payment.optJSONObject("provider_payload");
        String url = payload == null ? "" : payload.optString("redirect_url", "");
        return "null".equals(url) ? "" : url;
    }

    private void renderPendingPayment(JSONObject payment) {
        JSONObject payload = payment.optJSONObject("provider_payload");
        String instructions = payload == null ? "" : payload.optString("instructions", "");
        String redirectUrl = redirectUrl(payment);
        boolean whatsapp = "whatsapp".equals(payment.optString("provider"));
        addCard(whatsapp ? "Waiting for the operator" : "Waiting for payment", "Payment pending",
                instructions.isEmpty() || "null".equals(instructions) ? "Complete your payment, then check back here." : instructions,
                "Reference: " + payment.optString("provider_reference"), null);
        if (redirectUrl.startsWith("https://")) {
            addButton(whatsapp ? "Open WhatsApp chat" : "Continue payment", view -> openUrl(redirectUrl));
        }
        addSecondaryButton("I've paid — check for my ticket", view -> load());
        addText("Never share your mobile-money PIN or one-time codes with anyone, including the operator.", com.google.android.material.R.attr.textAppearanceBodySmall);
    }

    private void openTicket() {
        startActivity(new Intent(this, TicketActivity.class).putExtra(TicketActivity.EXTRA_BOOKING_ID, bookingId));
        finish();
    }
}
