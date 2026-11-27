package com.busbooking.passenger.api;

import android.content.Context;
import android.content.SharedPreferences;

import org.json.JSONObject;

/** The signed-in passenger's API token and contact details, kept in app-private storage. */
public final class Session {

    private static final String PREFERENCES = "mufambi_session";

    private final SharedPreferences preferences;

    public Session(Context context) {
        this.preferences = context.getSharedPreferences(PREFERENCES, Context.MODE_PRIVATE);
    }

    public boolean isSignedIn() {
        return token() != null;
    }

    public String token() {
        return preferences.getString("token", null);
    }

    public String name() {
        return preferences.getString("name", "");
    }

    public String email() {
        return preferences.getString("email", "");
    }

    public String phone() {
        return preferences.getString("phone", "");
    }

    /** Stores the token and profile returned by the login and register endpoints. */
    public void signIn(JSONObject authResponse) {
        JSONObject user = authResponse.optJSONObject("user");
        preferences.edit()
                .putString("token", authResponse.optString("token"))
                .putString("name", user == null ? "" : user.optString("name"))
                .putString("email", user == null ? "" : user.optString("email"))
                .putString("phone", user == null ? "" : user.optString("phone"))
                .apply();
    }

    public void clear() {
        preferences.edit().clear().apply();
    }
}
