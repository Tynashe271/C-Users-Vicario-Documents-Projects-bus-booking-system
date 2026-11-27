package com.busbooking.passenger;

import android.content.Intent;
import android.os.Bundle;

import com.busbooking.passenger.api.ApiClient;
import com.busbooking.passenger.util.Formats;

import org.json.JSONArray;
import org.json.JSONObject;

/** Lists departures for the chosen route and day. */
public class TripResultsActivity extends BaseActivity {

    public static final String EXTRA_ORIGIN_ID = "origin_id";
    public static final String EXTRA_DESTINATION_ID = "destination_id";
    public static final String EXTRA_DATE = "date";
    public static final String EXTRA_ROUTE_LABEL = "route_label";

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        Intent intent = getIntent();
        addText(intent.getStringExtra(EXTRA_ROUTE_LABEL), com.google.android.material.R.attr.textAppearanceTitleLarge);
        addText(java.time.LocalDate.parse(intent.getStringExtra(EXTRA_DATE)).format(java.time.format.DateTimeFormatter.ofPattern("EEEE d MMMM yyyy", java.util.Locale.ENGLISH)),
                com.google.android.material.R.attr.textAppearanceBodyMedium);

        String path = "/trips?origin_terminal_id=" + intent.getLongExtra(EXTRA_ORIGIN_ID, 0)
                + "&destination_terminal_id=" + intent.getLongExtra(EXTRA_DESTINATION_ID, 0)
                + "&date=" + intent.getStringExtra(EXTRA_DATE)
                + "&sort=departure_asc&per_page=50";
        setBusy(true);
        api.get(path, new ApiClient.Callback() {
            @Override
            public void onSuccess(JSONObject body) {
                setBusy(false);
                showTrips(body.optJSONArray("data"));
            }

            @Override
            public void onError(String message) {
                setBusy(false);
                addText(message, com.google.android.material.R.attr.textAppearanceBodyLarge);
            }
        });
    }

    private void showTrips(JSONArray trips) {
        if (trips == null || trips.length() == 0) {
            addText("No buses on this day. Try another date.", com.google.android.material.R.attr.textAppearanceBodyLarge);
            return;
        }
        for (int index = 0; index < trips.length(); index++) {
            JSONObject trip = trips.optJSONObject(index);
            JSONObject company = trip.optJSONObject("company");
            int seatsLeft = trip.optInt("available_seats");
            String times = Formats.time(trip.optString("departs_at")) + " → " + Formats.time(trip.optString("arrives_at"))
                    + "  ·  " + Formats.duration(trip.optString("departs_at"), trip.optString("arrives_at"));
            String detail = Formats.money(trip.optString("currency"), trip.optString("base_fare"))
                    + "  ·  " + (seatsLeft == 0 ? "Full" : seatsLeft + " seats left");
            addCard(company == null ? null : company.optString("name"), times, trip.optJSONObject("route") == null ? "" : trip.optJSONObject("route").optString("name"), detail,
                    seatsLeft == 0 ? null : view -> startActivity(new Intent(this, SeatSelectionActivity.class).putExtra(SeatSelectionActivity.EXTRA_TRIP_ID, trip.optLong("id"))));
        }
    }
}
