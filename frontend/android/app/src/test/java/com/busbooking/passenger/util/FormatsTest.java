package com.busbooking.passenger.util;

import static org.junit.Assert.assertEquals;

import org.junit.Test;

public class FormatsTest {

    @Test
    public void moneyAlwaysShowsTwoDecimals() {
        assertEquals("USD 25.00", Formats.money("USD", "25"));
        assertEquals("USD 12.50", Formats.money("USD", "12.5"));
        assertEquals("ZWG 0.00", Formats.money("ZWG", "not-a-number"));
    }

    @Test
    public void timesAreShownInHarareTime() {
        assertEquals("08:30", Formats.time("2026-12-01T06:30:00.000000Z"));
        assertEquals("Tue 1 Dec 2026", Formats.day("2026-12-01T06:30:00.000000Z"));
    }

    @Test
    public void durationIsHoursAndMinutes() {
        assertEquals("6h 05m", Formats.duration("2026-12-01T06:00:00Z", "2026-12-01T12:05:00Z"));
        assertEquals("", Formats.duration("null", "2026-12-01T12:05:00Z"));
    }

    @Test
    public void bookingStatusesReadNaturally() {
        assertEquals("Awaiting payment", Formats.bookingStatus("pending_payment"));
        assertEquals("Confirmed", Formats.bookingStatus("confirmed"));
        assertEquals("on hold", Formats.bookingStatus("on_hold"));
    }
}
