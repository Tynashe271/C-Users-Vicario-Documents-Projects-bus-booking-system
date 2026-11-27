package com.busbooking.passenger;

import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.net.Uri;
import android.os.Bundle;
import android.text.InputType;
import android.util.TypedValue;
import android.view.MenuItem;
import android.view.View;
import android.widget.LinearLayout;
import android.widget.TextView;

import androidx.appcompat.app.AppCompatActivity;
import androidx.core.graphics.Insets;
import androidx.core.view.ViewCompat;
import androidx.core.view.WindowInsetsCompat;
import androidx.core.widget.TextViewCompat;

import com.busbooking.passenger.api.ApiClient;
import com.google.android.material.button.MaterialButton;
import com.google.android.material.progressindicator.LinearProgressIndicator;
import com.google.android.material.snackbar.Snackbar;
import com.google.android.material.textfield.TextInputEditText;
import com.google.android.material.textfield.TextInputLayout;

/** Shared screen scaffolding: a scrolling column of views, a busy indicator, and error display. */
public abstract class BaseActivity extends AppCompatActivity {

    protected ApiClient api;
    protected LinearLayout content;
    private LinearProgressIndicator progress;
    private int busyCount;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        setContentView(R.layout.activity_screen);
        setSupportActionBar(findViewById(R.id.toolbar));
        content = findViewById(R.id.content);
        progress = findViewById(R.id.progress);
        // Keep the last fields and buttons clear of the navigation bar and the on-screen keyboard.
        View scroll = findViewById(R.id.scroll);
        ViewCompat.setOnApplyWindowInsetsListener(scroll, (view, insets) -> {
            Insets bars = insets.getInsets(WindowInsetsCompat.Type.systemBars() | WindowInsetsCompat.Type.displayCutout() | WindowInsetsCompat.Type.ime());
            view.setPadding(bars.left, 0, bars.right, bars.bottom);
            return insets;
        });
        api = new ApiClient(this);
        if (getSupportActionBar() != null && showsUpButton()) {
            getSupportActionBar().setDisplayHomeAsUpEnabled(true);
        }
    }

    protected boolean showsUpButton() {
        return true;
    }

    @Override
    public boolean onOptionsItemSelected(MenuItem item) {
        if (item.getItemId() == android.R.id.home) {
            finish();
            return true;
        }
        return super.onOptionsItemSelected(item);
    }

    protected void setBusy(boolean busy) {
        busyCount = Math.max(0, busyCount + (busy ? 1 : -1));
        progress.setVisibility(busyCount > 0 ? View.VISIBLE : View.GONE);
    }

    protected void showMessage(String message) {
        Snackbar.make(content, message, Snackbar.LENGTH_LONG).show();
    }

    protected TextView addText(String text, int textAppearanceAttr) {
        TextView view = new TextView(this);
        view.setText(text);
        TextViewCompat.setTextAppearance(view, resolveStyle(textAppearanceAttr));
        view.setPadding(0, dp(4), 0, dp(8));
        content.addView(view);
        return view;
    }

    protected TextInputEditText addInput(String hint, int inputType) {
        TextInputLayout layout = new TextInputLayout(this, null, com.google.android.material.R.attr.textInputOutlinedStyle);
        layout.setHint(hint);
        if ((inputType & InputType.TYPE_TEXT_VARIATION_PASSWORD) == InputType.TYPE_TEXT_VARIATION_PASSWORD) {
            layout.setEndIconMode(TextInputLayout.END_ICON_PASSWORD_TOGGLE);
        }
        TextInputEditText input = new TextInputEditText(layout.getContext());
        input.setInputType(inputType);
        layout.addView(input);
        LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT);
        params.bottomMargin = dp(12);
        content.addView(layout, params);
        return input;
    }

    protected MaterialButton addButton(String label, View.OnClickListener onClick) {
        MaterialButton button = new MaterialButton(this);
        button.setText(label);
        button.setOnClickListener(onClick);
        LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT);
        params.topMargin = dp(8);
        content.addView(button, params);
        return button;
    }

    protected MaterialButton addSecondaryButton(String label, View.OnClickListener onClick) {
        MaterialButton button = new MaterialButton(this, null, com.google.android.material.R.attr.materialButtonOutlinedStyle);
        button.setText(label);
        button.setOnClickListener(onClick);
        LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(LinearLayout.LayoutParams.MATCH_PARENT, LinearLayout.LayoutParams.WRAP_CONTENT);
        params.topMargin = dp(4);
        content.addView(button, params);
        return button;
    }

    /** Adds a card; any of eyebrow or detail may be null. */
    protected View addCard(String eyebrow, String title, String subtitle, String detail, View.OnClickListener onClick) {
        View card = getLayoutInflater().inflate(R.layout.item_card, content, false);
        TextView eyebrowView = card.findViewById(R.id.card_eyebrow);
        TextView detailView = card.findViewById(R.id.card_detail);
        if (eyebrow != null) {
            eyebrowView.setText(eyebrow);
            eyebrowView.setVisibility(View.VISIBLE);
        }
        ((TextView) card.findViewById(R.id.card_title)).setText(title);
        ((TextView) card.findViewById(R.id.card_subtitle)).setText(subtitle);
        if (detail != null) {
            detailView.setText(detail);
            detailView.setVisibility(View.VISIBLE);
        }
        if (onClick != null) {
            card.setOnClickListener(onClick);
        }
        content.addView(card);
        return card;
    }

    protected void openUrl(String url) {
        try {
            startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(url)));
        } catch (ActivityNotFoundException exception) {
            showMessage("No app is available to open this link.");
        }
    }

    protected static String text(TextInputEditText input) {
        return input.getText() == null ? "" : input.getText().toString().trim();
    }

    protected int dp(int value) {
        return Math.round(value * getResources().getDisplayMetrics().density);
    }

    private int resolveStyle(int attr) {
        TypedValue value = new TypedValue();
        getTheme().resolveAttribute(attr, value, true);
        return value.resourceId;
    }
}
