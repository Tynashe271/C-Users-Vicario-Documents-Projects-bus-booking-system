package com.busbooking.passenger;

import android.os.Bundle;
import android.text.InputType;
import android.text.method.LinkMovementMethod;

import androidx.core.text.HtmlCompat;

import com.busbooking.passenger.api.ApiClient;
import com.busbooking.passenger.util.PasswordRules;
import com.google.android.material.button.MaterialButton;
import com.google.android.material.checkbox.MaterialCheckBox;
import com.google.android.material.textfield.TextInputEditText;

import org.json.JSONException;
import org.json.JSONObject;

/** Creates a passenger account after the user accepts the terms and privacy policy. */
public class RegisterActivity extends BaseActivity {

    private TextInputEditText name;
    private TextInputEditText email;
    private TextInputEditText phone;
    private TextInputEditText password;
    private TextInputEditText passwordConfirmation;
    private MaterialCheckBox termsAccepted;
    private MaterialButton createButton;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        addText("Create your account", com.google.android.material.R.attr.textAppearanceHeadlineSmall);
        name = addInput("Full name", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_PERSON_NAME | InputType.TYPE_TEXT_FLAG_CAP_WORDS);
        email = addInput("Email", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_EMAIL_ADDRESS);
        phone = addInput("Mobile number, e.g. +263 77 123 4567", InputType.TYPE_CLASS_PHONE);
        password = addInput("Password (10+ characters, upper and lower case, a number)", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_PASSWORD);
        passwordConfirmation = addInput("Confirm password", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_PASSWORD);

        termsAccepted = new MaterialCheckBox(this);
        termsAccepted.setText(HtmlCompat.fromHtml("I am 18 or older and accept the <a href=\"" + PlatformConfig.webPage("terms") + "\">terms and conditions</a> and <a href=\"" + PlatformConfig.webPage("privacy") + "\">privacy policy</a>.", HtmlCompat.FROM_HTML_MODE_LEGACY));
        termsAccepted.setMovementMethod(LinkMovementMethod.getInstance());
        content.addView(termsAccepted);

        createButton = addButton("Create account", view -> register());
    }

    private void register() {
        if (text(name).isEmpty() || text(email).isEmpty() || text(phone).isEmpty()) {
            showMessage("Fill in your name, email and mobile number.");
            return;
        }
        String passwordProblem = PasswordRules.problem(text(password));
        if (passwordProblem != null) {
            showMessage(passwordProblem);
            return;
        }
        if (!text(password).equals(text(passwordConfirmation))) {
            showMessage("The passwords do not match.");
            return;
        }
        if (!termsAccepted.isChecked()) {
            showMessage("Please accept the terms and privacy policy.");
            return;
        }
        JSONObject body = new JSONObject();
        try {
            body.put("name", text(name)).put("email", text(email)).put("phone", text(phone))
                    .put("password", text(password)).put("password_confirmation", text(passwordConfirmation))
                    .put("terms_accepted", true).put("device_name", LoginActivity.deviceName());
        } catch (JSONException exception) {
            return;
        }
        createButton.setEnabled(false);
        setBusy(true);
        api.post("/auth/register", body, new ApiClient.Callback() {
            @Override
            public void onSuccess(JSONObject response) {
                setBusy(false);
                api.session().signIn(response);
                finish();
            }

            @Override
            public void onError(String message) {
                setBusy(false);
                createButton.setEnabled(true);
                showMessage(message);
            }
        });
    }
}
