package com.busbooking.passenger;

import android.app.DatePickerDialog;
import android.content.Intent;
import android.os.Bundle;
import android.view.Menu;
import android.view.MenuItem;
import android.widget.ArrayAdapter;
import android.widget.AutoCompleteTextView;
import android.widget.LinearLayout;

import com.busbooking.passenger.util.Formats;
import com.google.android.material.button.MaterialButton;
import com.google.android.material.textfield.TextInputLayout;

import org.json.JSONArray;
import org.json.JSONObject;

import java.time.LocalDate;
import java.time.format.DateTimeFormatter;
import java.util.ArrayList;
import java.util.List;
import java.util.Locale;

/** Trip search: pick where from, where to, and when. */
public class MainActivity extends BaseActivity {

    private final List<JSONObject> terminals = new ArrayList<>();
    private AutoCompleteTextView origin;
    private AutoCompleteTextView destination;
    private MaterialButton dateButton;
    private LocalDate travelDate = LocalDate.now(Formats.HARARE);

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        addText(getString(R.string.tagline), com.google.android.material.R.attr.textAppearanceHeadlineMedium);
        addText("Book seats with Zimbabwe's bus operators and pay on WhatsApp, by bank transfer, or in cash.", com.google.android.material.R.attr.textAppearanceBodyLarge);
        origin = addDropdown("From");
        destination = addDropdown("To");
        dateButton = addSecondaryButton("", view -> pickDate());
        showDate();
        addButton("Search trips", view -> search());
        loadTerminals();
    }

    @Override
    protected boolean showsUpButton() {
        return false;
    }

    @Override
    protected void onResume() {
        super.onResume();
        invalidateOptionsMenu();
    }

    @Override
    public boolean onCreateOptionsMenu(Menu menu) {
        getMenuInflater().inflate(R.menu.main_menu, menu);
        return true;
    }

    @Override
    public boolean onPrepareOptionsMenu(Menu menu) {
        menu.findItem(R.id.menu_account).setTitle(api.session().isSignedIn() ? R.string.title_sign_out : R.string.title_sign_in);
        return super.onPrepareOptionsMenu(menu);
    }

    @Override
    public boolean onOptionsItemSelected(MenuItem item) {
        int id = item.getItemId();
        if (id == R.id.menu_my_tickets) {
            startActivity(new Intent(this, MyTicketsActivity.class));
        } else if (id == R.id.menu_account) {
            if (api.session().isSignedIn()) {
                api.post("/auth/logout", new JSONObject(), new com.busbooking.passenger.api.ApiClient.Callback() {
                    @Override
                    public void onSuccess(JSONObject body) {
                    }

                    @Override
                    public void onError(String message) {
                    }
                });
                api.session().clear();
                invalidateOptionsMenu();
                showMessage("You are signed out.");
            } else {
                startActivity(new Intent(this, LoginActivity.class));
            }
        } else if (id == R.id.menu_terms) {
            openUrl(PlatformConfig.webPage("terms"));
        } else if (id == R.id.menu_privacy) {
            openUrl(PlatformConfig.webPage("privacy"));
        } else {
            return super.onOptionsItemSelected(item);
        }
        return true;
    }

    private AutoCompleteTextView addDropdown(String hint) {
        TextInputLayout layout = new TextInputLayout(this, null, com.google.android.material.R.attr.textInputOutlinedExposedDropdownMenuStyle);
        layout.setHint(hint);
        AutoCompleteTextView field = new com.google.android.material.textfield.MaterialAutoCompleteTextView(layout.getContext());
        field.setInputType(android.text.InputType.TYPE_NULL);
        layout.addView(field);
        LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT);
        params.bottomMargin = dp(12);
        content.addView(layout, params);
        return field;
    }

    private void loadTerminals() {
        setBusy(true);
        api.get("/terminals?country=ZW", new com.busbooking.passenger.api.ApiClient.Callback() {
            @Override
            public void onSuccess(JSONObject body) {
                setBusy(false);
                terminals.clear();
                JSONArray data = body.optJSONArray("data");
                List<String> labels = new ArrayList<>();
                for (int index = 0; data != null && index < data.length(); index++) {
                    JSONObject terminal = data.optJSONObject(index);
                    terminals.add(terminal);
                    labels.add(terminalLabel(terminal));
                }
                ArrayAdapter<String> adapter = new ArrayAdapter<>(MainActivity.this, android.R.layout.simple_list_item_1, labels);
                origin.setAdapter(adapter);
                destination.setAdapter(adapter);
                if (labels.isEmpty()) {
                    showMessage("No bus terminals are available yet.");
                }
            }

            @Override
            public void onError(String message) {
                setBusy(false);
                showMessage(message);
            }
        });
    }

    private static String terminalLabel(JSONObject terminal) {
        String name = terminal.optString("name");
        String city = terminal.optString("city");
        return name.equalsIgnoreCase(city) || city.isEmpty() ? name : name + ", " + city;
    }

    private JSONObject selectedTerminal(AutoCompleteTextView field) {
        String label = field.getText().toString();
        for (JSONObject terminal : terminals) {
            if (terminalLabel(terminal).equals(label)) {
                return terminal;
            }
        }
        return null;
    }

    private void pickDate() {
        DatePickerDialog dialog = new DatePickerDialog(this, (picker, year, month, day) -> {
            travelDate = LocalDate.of(year, month + 1, day);
            showDate();
        }, travelDate.getYear(), travelDate.getMonthValue() - 1, travelDate.getDayOfMonth());
        dialog.getDatePicker().setMinDate(System.currentTimeMillis() - 1000);
        dialog.show();
    }

    private void showDate() {
        dateButton.setText("Travel date: " + travelDate.format(DateTimeFormatter.ofPattern("EEE d MMM yyyy", Locale.ENGLISH)));
    }

    private void search() {
        JSONObject from = selectedTerminal(origin);
        JSONObject to = selectedTerminal(destination);
        if (from == null || to == null) {
            showMessage("Choose where you are leaving from and going to.");
            return;
        }
        if (from.optLong("id") == to.optLong("id")) {
            showMessage("Choose two different terminals.");
            return;
        }
        Intent intent = new Intent(this, TripResultsActivity.class)
                .putExtra(TripResultsActivity.EXTRA_ORIGIN_ID, from.optLong("id"))
                .putExtra(TripResultsActivity.EXTRA_DESTINATION_ID, to.optLong("id"))
                .putExtra(TripResultsActivity.EXTRA_DATE, travelDate.toString())
                .putExtra(TripResultsActivity.EXTRA_ROUTE_LABEL, terminalLabel(from) + " → " + terminalLabel(to));
        startActivity(intent);
    }
}
