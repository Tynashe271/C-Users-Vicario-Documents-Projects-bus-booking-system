package com.busbooking.passenger;

import android.content.Intent;
import android.content.res.ColorStateList;
import android.os.Bundle;
import android.widget.GridLayout;
import android.widget.LinearLayout;
import android.widget.TextView;

import com.busbooking.passenger.api.ApiClient;
import com.busbooking.passenger.util.Formats;
import com.busbooking.passenger.util.SeatSelection;
import com.google.android.material.button.MaterialButton;
import com.google.android.material.color.MaterialColors;

import org.json.JSONArray;
import org.json.JSONObject;

import java.util.ArrayList;
import java.util.List;

/** Seat map for one trip. Choosing seats places a short hold on them before passenger details. */
public class SeatSelectionActivity extends BaseActivity {

    public static final String EXTRA_TRIP_ID = "trip_id";

    private final SeatSelection selection = new SeatSelection();
    private JSONObject trip;
    private TextView summary;
    private MaterialButton continueButton;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setBusy(true);
        api.get("/trips/" + getIntent().getLongExtra(EXTRA_TRIP_ID, 0), new ApiClient.Callback() {
            @Override
            public void onSuccess(JSONObject body) {
                setBusy(false);
                trip = body;
                render();
            }

            @Override
            public void onError(String message) {
                setBusy(false);
                addText(message, com.google.android.material.R.attr.textAppearanceBodyLarge);
            }
        });
    }

    private void render() {
        JSONObject company = trip.optJSONObject("company");
        addText(company == null ? "" : company.optString("name"), com.google.android.material.R.attr.textAppearanceTitleLarge);
        addText(Formats.day(trip.optString("departs_at")) + ", departs " + Formats.time(trip.optString("departs_at"))
                + "\n" + Formats.money(trip.optString("currency"), trip.optString("base_fare")) + " per adult", com.google.android.material.R.attr.textAppearanceBodyLarge);
        addText("Tap seats to choose them (up to " + SeatSelection.MAX_SEATS + "). Grey seats are taken.", com.google.android.material.R.attr.textAppearanceBodyMedium);

        JSONObject bus = trip.optJSONObject("bus");
        JSONArray seats = bus == null ? null : bus.optJSONArray("seats");
        int columns = bus == null || bus.optJSONObject("seat_layout") == null ? 4 : bus.optJSONObject("seat_layout").optInt("columns", 4);
        content.addView(seatGrid(sortedSeats(seats), columns));

        summary = addText("No seats chosen yet.", com.google.android.material.R.attr.textAppearanceTitleMedium);
        continueButton = addButton("", view -> holdSeats());
        continueButton.setEnabled(false);
        updateContinueLabel();
    }

    private void updateContinueLabel() {
        if (continueButton != null) {
            continueButton.setText(api.session().isSignedIn() ? "Continue" : "Sign in to continue");
        }
    }

    private static List<JSONObject> sortedSeats(JSONArray seats) {
        List<JSONObject> list = new ArrayList<>();
        for (int index = 0; seats != null && index < seats.length(); index++) {
            list.add(seats.optJSONObject(index));
        }
        list.sort((first, second) -> SeatSelection.SEAT_ORDER.compare(first.optString("number"), second.optString("number")));
        return list;
    }

    /** Lays seats out row by row with an aisle gap in the middle of each row. */
    private GridLayout seatGrid(List<JSONObject> seats, int columns) {
        int aisleAfter = columns / 2;
        GridLayout grid = new GridLayout(this);
        grid.setColumnCount(columns + 1);
        LinearLayout.LayoutParams gridParams = new LinearLayout.LayoutParams(LinearLayout.LayoutParams.WRAP_CONTENT, LinearLayout.LayoutParams.WRAP_CONTENT);
        gridParams.gravity = android.view.Gravity.CENTER_HORIZONTAL;
        gridParams.topMargin = dp(8);
        gridParams.bottomMargin = dp(16);
        grid.setLayoutParams(gridParams);

        int cell = 0;
        for (JSONObject seat : seats) {
            if (cell % (columns + 1) == aisleAfter) {
                grid.addView(spacer());
                cell++;
            }
            grid.addView(seatButton(seat));
            cell++;
        }
        return grid;
    }

    private android.view.View spacer() {
        android.view.View view = new android.view.View(this);
        view.setLayoutParams(new GridLayout.LayoutParams(new android.view.ViewGroup.LayoutParams(dp(20), dp(48))));
        return view;
    }

    private MaterialButton seatButton(JSONObject seat) {
        MaterialButton button = new MaterialButton(this, null, com.google.android.material.R.attr.materialButtonOutlinedStyle);
        button.setText(seat.optString("number"));
        button.setInsetTop(0);
        button.setInsetBottom(0);
        button.setPadding(0, 0, 0, 0);
        button.setMinWidth(0);
        button.setMinimumWidth(0);
        GridLayout.LayoutParams params = new GridLayout.LayoutParams(new android.view.ViewGroup.LayoutParams(dp(60), dp(48)));
        params.setMargins(dp(3), dp(3), dp(3), dp(3));
        button.setLayoutParams(params);
        boolean available = "available".equals(seat.optString("availability"));
        button.setEnabled(available);
        button.setContentDescription("Seat " + seat.optString("number") + (available ? ", available" : ", taken"));
        long seatId = seat.optLong("id");
        button.setOnClickListener(view -> {
            boolean selected = selection.toggle(seatId, seat.optString("number"));
            if (!selected && !selection.isSelected(seatId) && selection.isFull()) {
                showMessage("You can book up to " + SeatSelection.MAX_SEATS + " seats at a time.");
            }
            styleSeat(button, selection.isSelected(seatId));
            updateSummary();
        });
        return button;
    }

    private void styleSeat(MaterialButton button, boolean selected) {
        int primary = MaterialColors.getColor(button, androidx.appcompat.R.attr.colorPrimary);
        int onPrimary = MaterialColors.getColor(button, com.google.android.material.R.attr.colorOnPrimary);
        button.setBackgroundTintList(selected ? ColorStateList.valueOf(primary) : null);
        button.setTextColor(selected ? onPrimary : primary);
    }

    private void updateSummary() {
        if (selection.size() == 0) {
            summary.setText("No seats chosen yet.");
        } else {
            summary.setText(selection.size() + (selection.size() == 1 ? " seat: " : " seats: ") + String.join(", ", selection.seatNumbers()));
        }
        continueButton.setEnabled(selection.size() > 0);
    }

    @Override
    protected void onResume() {
        super.onResume();
        updateContinueLabel();
    }

    private void holdSeats() {
        if (!api.session().isSignedIn()) {
            startActivity(new Intent(this, LoginActivity.class));
            return;
        }
        JSONObject body = new JSONObject();
        try {
            body.put("seat_ids", new JSONArray(selection.seatIds()));
        } catch (org.json.JSONException exception) {
            showMessage("Could not prepare your seats. Please try again.");
            return;
        }
        continueButton.setEnabled(false);
        setBusy(true);
        api.post("/trips/" + trip.optLong("id") + "/seat-locks", body, new ApiClient.Callback() {
            @Override
            public void onSuccess(JSONObject lock) {
                setBusy(false);
                continueButton.setEnabled(true);
                Intent intent = new Intent(SeatSelectionActivity.this, PassengerDetailsActivity.class)
                        .putExtra(PassengerDetailsActivity.EXTRA_TRIP, trip.toString())
                        .putExtra(PassengerDetailsActivity.EXTRA_LOCK_TOKEN, lock.optString("token"))
                        .putExtra(PassengerDetailsActivity.EXTRA_SEAT_IDS, toArray(selection.seatIds()))
                        .putExtra(PassengerDetailsActivity.EXTRA_SEAT_NUMBERS, selection.seatNumbers().toArray(new String[0]));
                startActivity(intent);
            }

            @Override
            public void onError(String message) {
                setBusy(false);
                continueButton.setEnabled(true);
                showMessage(message + " Choose different seats or refresh.");
            }
        });
    }

    private static long[] toArray(List<Long> values) {
        long[] array = new long[values.size()];
        for (int index = 0; index < values.size(); index++) {
            array[index] = values.get(index);
        }
        return array;
    }
}
