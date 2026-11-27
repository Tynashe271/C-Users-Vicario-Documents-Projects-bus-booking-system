package com.busbooking.passenger;

/** Backend addresses, set at build time through Gradle properties. */
public final class PlatformConfig {

    public static final String API_URL = BuildConfig.API_URL;
    public static final String WEB_URL = BuildConfig.WEB_URL;

    private PlatformConfig() {
    }

    public static String webPage(String path) {
        return WEB_URL.replaceAll("/+$", "") + "/" + path.replaceAll("^/+", "");
    }
}
