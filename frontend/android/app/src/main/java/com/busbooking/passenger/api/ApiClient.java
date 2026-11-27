package com.busbooking.passenger.api;

import android.content.Context;
import android.os.Handler;
import android.os.Looper;

import com.busbooking.passenger.PlatformConfig;

import org.json.JSONArray;
import org.json.JSONException;
import org.json.JSONObject;

import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.util.Collections;
import java.util.Iterator;
import java.util.Map;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

/** Small JSON client for the Mufambi API. Work runs off the main thread; callbacks run on it. */
public final class ApiClient {

    public interface Callback {
        void onSuccess(JSONObject body);

        void onError(String message);
    }

    public interface TextCallback {
        void onSuccess(String body);

        void onError(String message);
    }

    private static final ExecutorService EXECUTOR = Executors.newFixedThreadPool(4);
    private static final Handler MAIN = new Handler(Looper.getMainLooper());

    private final Session session;

    public ApiClient(Context context) {
        this.session = new Session(context.getApplicationContext());
    }

    public Session session() {
        return session;
    }

    public void get(String path, Callback callback) {
        send("GET", path, null, Collections.emptyMap(), callback);
    }

    public void post(String path, JSONObject body, Callback callback) {
        send("POST", path, body, Collections.emptyMap(), callback);
    }

    public void post(String path, JSONObject body, Map<String, String> headers, Callback callback) {
        send("POST", path, body, headers, callback);
    }

    public void getText(String path, TextCallback callback) {
        EXECUTOR.execute(() -> {
            try {
                Response response = execute("GET", path, null, Collections.emptyMap(), "*/*");
                if (response.status >= 400) {
                    MAIN.post(() -> callback.onError(errorMessage(response)));
                } else {
                    MAIN.post(() -> callback.onSuccess(response.body));
                }
            } catch (IOException exception) {
                MAIN.post(() -> callback.onError(connectionMessage()));
            }
        });
    }

    private void send(String method, String path, JSONObject body, Map<String, String> headers, Callback callback) {
        EXECUTOR.execute(() -> {
            try {
                Response response = execute(method, path, body, headers, "application/json");
                if (response.status >= 400) {
                    MAIN.post(() -> callback.onError(errorMessage(response)));
                    return;
                }
                JSONObject json = response.body.isEmpty() ? new JSONObject() : new JSONObject(response.body);
                json.put("_status", response.status);
                MAIN.post(() -> callback.onSuccess(json));
            } catch (IOException exception) {
                MAIN.post(() -> callback.onError(connectionMessage()));
            } catch (JSONException exception) {
                MAIN.post(() -> callback.onError("The server sent an unexpected response. Please try again."));
            }
        });
    }

    private Response execute(String method, String path, JSONObject body, Map<String, String> headers, String accept) throws IOException {
        HttpURLConnection connection = (HttpURLConnection) new URL(PlatformConfig.API_URL + path).openConnection();
        try {
            connection.setRequestMethod(method);
            connection.setConnectTimeout(15000);
            connection.setReadTimeout(30000);
            connection.setRequestProperty("Accept", accept);
            String token = session.token();
            if (token != null) {
                connection.setRequestProperty("Authorization", "Bearer " + token);
            }
            for (Map.Entry<String, String> header : headers.entrySet()) {
                connection.setRequestProperty(header.getKey(), header.getValue());
            }
            if (body != null) {
                connection.setDoOutput(true);
                connection.setRequestProperty("Content-Type", "application/json");
                try (OutputStream output = connection.getOutputStream()) {
                    output.write(body.toString().getBytes(StandardCharsets.UTF_8));
                }
            }
            int status = connection.getResponseCode();
            InputStream stream = status >= 400 ? connection.getErrorStream() : connection.getInputStream();
            String text = stream == null ? "" : readFully(stream);
            if (status == 401) {
                session.clear();
            }
            return new Response(status, text);
        } finally {
            connection.disconnect();
        }
    }

    private static String readFully(InputStream stream) throws IOException {
        try (InputStream input = stream; ByteArrayOutputStream buffer = new ByteArrayOutputStream()) {
            byte[] chunk = new byte[8192];
            int read;
            while ((read = input.read(chunk)) != -1) {
                buffer.write(chunk, 0, read);
            }
            return buffer.toString(StandardCharsets.UTF_8.name());
        }
    }

    /** Uses the first Laravel validation error when there is one, so users see what to fix. */
    private static String errorMessage(Response response) {
        if (response.status == 401) {
            return "Your session has ended. Please sign in again.";
        }
        try {
            JSONObject json = new JSONObject(response.body);
            JSONObject errors = json.optJSONObject("errors");
            if (errors != null) {
                Iterator<String> fields = errors.keys();
                if (fields.hasNext()) {
                    JSONArray messages = errors.optJSONArray(fields.next());
                    if (messages != null && messages.length() > 0) {
                        return messages.optString(0);
                    }
                }
            }
            String message = json.optString("message", "");
            if (!message.isEmpty() && response.status < 500) {
                return message;
            }
        } catch (JSONException ignored) {
            // Not JSON: fall through to a generic message.
        }
        return response.status >= 500 ? "Something went wrong on our side. Please try again shortly." : "The request could not be completed.";
    }

    private static String connectionMessage() {
        return "Can't reach Mufambi. Check your internet connection and try again.";
    }

    private static final class Response {
        final int status;
        final String body;

        Response(int status, String body) {
            this.status = status;
            this.body = body;
        }
    }
}
