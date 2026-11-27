package com.busbooking.passenger;

import static org.junit.Assert.assertEquals;

import org.junit.Test;

public class PlatformConfigTest {

    @Test
    public void defaultEndpointsTargetTheEmulatorHost() {
        assertEquals("http://10.0.2.2/api/v1", PlatformConfig.API_URL);
        assertEquals("http://10.0.2.2", PlatformConfig.WEB_URL);
    }

    @Test
    public void webPageJoinsPathsWithASingleSlash() {
        assertEquals("http://10.0.2.2/privacy", PlatformConfig.webPage("privacy"));
        assertEquals("http://10.0.2.2/terms", PlatformConfig.webPage("/terms"));
    }
}
