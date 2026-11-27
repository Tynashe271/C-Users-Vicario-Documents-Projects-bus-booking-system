package com.busbooking.passenger.util;

import java.math.BigDecimal;
import java.math.RoundingMode;
import java.time.Duration;
import java.time.OffsetDateTime;
import java.time.ZoneId;
import java.time.format.DateTimeFormatter;
import java.time.format.DateTimeParseException;
import java.util.Locale;

/** Display formatting shared by the screens. Times are shown in Zimbabwe time. */
public final class Formats {

    public static final ZoneId HARARE = ZoneId.of("Africa/Harare");
    private static final DateTimeFormatter TIME = DateTimeFormatter.ofPattern("HH:mm", Locale.ENGLISH);
    private static final DateTimeFormatter DAY = DateTimeFormatter.ofPattern("EEE d MMM yyyy", Locale.ENGLISH);

    private Formats() {
    }

    public static String money(String currency, String amount) {
        BigDecimal value;
        try {
            value = new BigDecimal(amount == null || amount.isEmpty() ? "0" : amount);
        } catch (NumberFormatException exception) {
            value = BigDecimal.ZERO;
        }
        return currency + " " + value.setScale(2, RoundingMode.HALF_UP).toPlainString();
    }

    public static String time(String isoDateTime) {
        OffsetDateTime parsed = parse(isoDateTime);
        return parsed == null ? "" : parsed.atZoneSameInstant(HARARE).format(TIME);
    }

    public static String day(String isoDateTime) {
        OffsetDateTime parsed = parse(isoDateTime);
        return parsed == null ? "" : parsed.atZoneSameInstant(HARARE).format(DAY);
    }

    public static String duration(String departsAt, String arrivesAt) {
        OffsetDateTime departs = parse(departsAt);
        OffsetDateTime arrives = parse(arrivesAt);
        if (departs == null || arrives == null) {
            return "";
        }
        long minutes = Duration.between(departs, arrives).toMinutes();
        return minutes / 60 + "h " + String.format(Locale.ENGLISH, "%02d", minutes % 60) + "m";
    }

    /** Booking statuses from the API, in words a passenger understands. */
    public static String bookingStatus(String status) {
        switch (status == null ? "" : status) {
            case "confirmed":
                return "Confirmed";
            case "pending_payment":
                return "Awaiting payment";
            case "payment_failed":
                return "Payment failed";
            case "expired":
                return "Expired";
            case "cancelled":
                return "Cancelled";
            case "partially_cancelled":
                return "Partly cancelled";
            case "completed":
                return "Completed";
            default:
                return status == null ? "" : status.replace('_', ' ');
        }
    }

    static OffsetDateTime parse(String isoDateTime) {
        if (isoDateTime == null || isoDateTime.isEmpty() || "null".equals(isoDateTime)) {
            return null;
        }
        try {
            return OffsetDateTime.parse(isoDateTime);
        } catch (DateTimeParseException exception) {
            return null;
        }
    }
}
