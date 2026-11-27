package com.busbooking.passenger;

import android.content.Intent;
import android.os.Bundle;
import android.text.InputType;
import android.text.method.LinkMovementMethod;
import android.widget.ArrayAdapter;
import android.widget.AutoCompleteTextView;
import android.widget.LinearLayout;

import androidx.core.text.HtmlCompat;

import com.busbooking.passenger.api.ApiClient;
import com.google.android.material.button.MaterialButton;
import com.google.android.material.checkbox.MaterialCheckBox;
import com.google.android.material.textfield.MaterialAutoCompleteTextView;
import com.google.android.material.textfield.TextInputEditText;
import com.google.android.material.textfield.TextInputLayout;

import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

import java.util.ArrayList;
import java.util.List;

/** Contact and per-seat passenger details, then creates the booking. */
public class PassengerDetailsActivity extends BaseActivity {

    public static final String EXTRA_TRIP = "trip";
    public static final String EXTRA_LOCK_TOKEN = "lock_token";
    public static final String EXTRA_SEAT_IDS = "seat_ids";
    public static final String EXTRA_SEAT_NUMBERS = "seat_numbers";

    private static final String[] PASSENGER_TYPES = {"adult", "child", "student", "senior"};
    private static final String[] PASSENGER_TYPE_LABELS = {"Adult", "Child", "Student", "Senior"};

    private JSONObject trip;
    private TextInputEditText contactName;
    private TextInputEditText contactEmail;
    private TextInputEditText contactPhone;
    private final List<TextInputEditText> passengerNames = new ArrayList<>();
    private final List<AutoCompleteTextView> passengerTypes = new ArrayList<>();
    private MaterialCheckBox termsAccepted;
    private MaterialButton bookButton;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        try {
            trip = new JSONObject(getIntent().getStringExtra(EXTRA_TRIP));
        } catch (JSONException | NullPointerException exception) {
            finish();
            return;
        }
        addText("Who is travelling?", com.google.android.material.R.attr.textAppearanceTitleLarge);
        addText("Your seats are held for a few minutes while you finish.", com.google.android.material.R.attr.textAppearanceBodyMedium);

        addText("Contact details", com.google.android.material.R.attr.textAppearanceTitleMedium);
        contactName = addInput("Full name", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_PERSON_NAME | InputType.TYPE_TEXT_FLAG_CAP_WORDS);
        contactEmail = addInput("Email", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_EMAIL_ADDRESS);
        contactPhone = addInput("Mobile number", InputType.TYPE_CLASS_PHONE);
        contactName.setText(api.session().name());
        contactEmail.setText(api.session().email());
        contactPhone.setText(api.session().phone());

        String[] seatNumbers = getIntent().getStringArrayExtra(EXTRA_SEAT_NUMBERS);
        for (int index = 0; seatNumbers != null && index < seatNumbers.length; index++) {
            addText("Seat " + seatNumbers[index], com.google.android.material.R.attr.textAppearanceTitleMedium);
            TextInputEditText name = addInput("Passenger full name (as on ID)", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_PERSON_NAME | InputType.TYPE_TEXT_FLAG_CAP_WORDS);
            if (index == 0) {
                name.setText(api.session().name());
            }
            passengerNames.add(name);
            passengerTypes.add(addTypeDropdown());
        }

        termsAccepted = new MaterialCheckBox(this);
        termsAccepted.setText(HtmlCompat.fromHtml("I accept the <a href=\"" + PlatformConfig.webPage("terms") + "\">terms and conditions</a>, the operator's fare and luggage rules, and I have read the <a href=\"" + PlatformConfig.webPage("privacy") + "\">privacy policy</a>.", HtmlCompat.FROM_HTML_MODE_LEGACY));
        termsAccepted.setMovementMethod(LinkMovementMethod.getInstance());
        content.addView(termsAccepted);

        bookButton = addButton("Reserve seats", view -> book());
    }

    private AutoCompleteTextView addTypeDropdown() {
        TextInputLayout layout = new TextInputLayout(this, null, com.google.android.material.R.attr.textInputOutlinedExposedDropdownMenuStyle);
        layout.setHint("Passenger type");
        MaterialAutoCompleteTextView field = new MaterialAutoCompleteTextView(layout.getContext());
        field.setInputType(InputType.TYPE_NULL);
        field.setAdapter(new ArrayAdapter<>(this, android.R.layout.simple_list_item_1, PASSENGER_TYPE_LABELS));
        field.setText(PASSENGER_TYPE_LABELS[0], false);
        layout.addView(field);
        LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT);
        params.bottomMargin = dp(12);
        content.addView(layout, params);
        return field;
    }

    private static String typeValue(String label) {
        for (int index = 0; index < PASSENGER_TYPE_LABELS.length; index++) {
            if (PASSENGER_TYPE_LABELS[index].equals(label)) {
                return PASSENGER_TYPES[index];
            }
        }
        return "adult";
    }

    private void book() {
        if (text(contactName).isEmpty() || text(contactEmail).isEmpty() || text(contactPhone).isEmpty()) {
            showMessage("Fill in your name, email and mobile number.");
            return;
        }
        for (TextInputEditText name : passengerNames) {
            if (text(name).isEmpty()) {
                showMessage("Enter a name for every seat.");
                return;
            }
        }
        if (!termsAccepted.isChecked()) {
            showMessage("Please accept the terms to continue.");
            return;
        }

        JSONObject body = new JSONObject();
        try {
            long[] seatIds = getIntent().getLongArrayExtra(EXTRA_SEAT_IDS);
            JSONArray passengers = new JSONArray();
            for (int index = 0; seatIds != null && index < seatIds.length; index++) {
                passengers.put(new JSONObject()
                        .put("seat_id", seatIds[index])
                        .put("full_name", text(passengerNames.get(index)))
                        .put("type", typeValue(passengerTypes.get(index).getText().toString()))
                        .put("phone", text(contactPhone))
                        .put("email", text(contactEmail)));
            }
            body.put("lock_token", getIntent().getStringExtra(EXTRA_LOCK_TOKEN))
                    .put("contact_name", text(contactName))
                    .put("contact_email", text(contactEmail))
                    .put("contact_phone", text(contactPhone))
                    .put("source", "mobile")
                    .put("booking_terms_accepted", true)
                    .put("passengers", passengers);
        } catch (JSONException exception) {
            showMessage("Could not prepare your booking. Please try again.");
            return;
        }

        bookButton.setEnabled(false);
        setBusy(true);
        api.post("/trips/" + trip.optLong("id") + "/bookings", body, new ApiClient.Callback() {
            @Override
            public void onSuccess(JSONObject booking) {
                setBusy(false);
                Intent intent = new Intent(PassengerDetailsActivity.this, PaymentActivity.class)
                        .putExtra(PaymentActivity.EXTRA_BOOKING_ID, booking.optLong("id"));
                startActivity(intent);
                finish();
            }

            @Override
            public void onError(String message) {
                setBusy(false);
                bookButton.setEnabled(true);
                showMessage(message);
            }
        });
    }
}
