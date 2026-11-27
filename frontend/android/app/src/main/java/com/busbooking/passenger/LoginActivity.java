package com.busbooking.passenger;

import android.content.Intent;
import android.os.Build;
import android.os.Bundle;
import android.text.InputType;

import com.busbooking.passenger.api.ApiClient;
import com.google.android.material.button.MaterialButton;
import com.google.android.material.textfield.TextInputEditText;

import org.json.JSONException;
import org.json.JSONObject;

/** Sign in with email or phone number, including the two-factor step for protected accounts. */
public class LoginActivity extends BaseActivity {

    private TextInputEditText login;
    private TextInputEditText password;
    private MaterialButton signInButton;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        addText("Welcome back", com.google.android.material.R.attr.textAppearanceHeadlineSmall);
        addText("Sign in to book seats and keep your tickets on this phone.", com.google.android.material.R.attr.textAppearanceBodyMedium);
        login = addInput("Email or mobile number", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_EMAIL_ADDRESS);
        password = addInput("Password", InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_PASSWORD);
        signInButton = addButton("Sign in", view -> signIn());
        addSecondaryButton("Create an account", view -> {
            startActivity(new Intent(this, RegisterActivity.class));
            finish();
        });
        addSecondaryButton("Forgot password?", view -> openUrl(PlatformConfig.webPage("login")));
    }

    private void signIn() {
        if (text(login).isEmpty() || text(password).isEmpty()) {
            showMessage("Enter your email or mobile number and password.");
            return;
        }
        JSONObject body = new JSONObject();
        try {
            body.put("login", text(login)).put("password", text(password)).put("device_name", deviceName());
        } catch (JSONException exception) {
            return;
        }
        signInButton.setEnabled(false);
        setBusy(true);
        api.post("/auth/login", body, new ApiClient.Callback() {
            @Override
            public void onSuccess(JSONObject response) {
                setBusy(false);
                if (response.optBoolean("two_factor_required")) {
                    askForTwoFactorCode(response.optString("challenge_token"));
                    return;
                }
                finishSignIn(response);
            }

            @Override
            public void onError(String message) {
                setBusy(false);
                signInButton.setEnabled(true);
                showMessage(message);
            }
        });
    }

    private void askForTwoFactorCode(String challengeToken) {
        content.removeAllViews();
        addText("Two-step verification", com.google.android.material.R.attr.textAppearanceHeadlineSmall);
        addText("Enter the 6-digit code from your authenticator app, or a recovery code.", com.google.android.material.R.attr.textAppearanceBodyMedium);
        TextInputEditText code = addInput("Code", InputType.TYPE_CLASS_TEXT);
        MaterialButton verify = addButton("Verify", null);
        verify.setOnClickListener(view -> {
            JSONObject body = new JSONObject();
            try {
                body.put("challenge_token", challengeToken).put("code", text(code));
            } catch (JSONException exception) {
                return;
            }
            verify.setEnabled(false);
            setBusy(true);
            api.post("/auth/two-factor-challenge", body, new ApiClient.Callback() {
                @Override
                public void onSuccess(JSONObject response) {
                    setBusy(false);
                    finishSignIn(response);
                }

                @Override
                public void onError(String message) {
                    setBusy(false);
                    verify.setEnabled(true);
                    showMessage(message);
                }
            });
        });
    }

    private void finishSignIn(JSONObject response) {
        api.session().signIn(response);
        setResult(RESULT_OK);
        finish();
    }

    static String deviceName() {
        return ("Android " + Build.MANUFACTURER + " " + Build.MODEL).trim();
    }
}
