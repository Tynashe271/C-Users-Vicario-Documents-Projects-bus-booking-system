package com.busbooking.passenger.util;

import java.util.ArrayList;
import java.util.Collections;
import java.util.Comparator;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;

/** The seats a passenger has picked, in the order picked, capped at the API's per-booking limit. */
public final class SeatSelection {

    public static final int MAX_SEATS = 10;

    /** Orders seat numbers like 1A, 1B, 2A, 10A by row then letter rather than alphabetically. */
    public static final Comparator<String> SEAT_ORDER = Comparator
            .comparingInt(SeatSelection::row)
            .thenComparing(SeatSelection::letters);

    private final Map<Long, String> seats = new LinkedHashMap<>();

    /** @return true when the seat ends up selected. */
    public boolean toggle(long seatId, String number) {
        if (seats.containsKey(seatId)) {
            seats.remove(seatId);
            return false;
        }
        if (seats.size() >= MAX_SEATS) {
            return false;
        }
        seats.put(seatId, number);
        return true;
    }

    public boolean isSelected(long seatId) {
        return seats.containsKey(seatId);
    }

    public int size() {
        return seats.size();
    }

    public boolean isFull() {
        return seats.size() >= MAX_SEATS;
    }

    public List<Long> seatIds() {
        return new ArrayList<>(seats.keySet());
    }

    public List<String> seatNumbers() {
        return Collections.unmodifiableList(new ArrayList<>(seats.values()));
    }

    static int row(String seatNumber) {
        String digits = seatNumber == null ? "" : seatNumber.replaceAll("\\D", "");
        try {
            return digits.isEmpty() ? Integer.MAX_VALUE : Integer.parseInt(digits);
        } catch (NumberFormatException exception) {
            return Integer.MAX_VALUE;
        }
    }

    static String letters(String seatNumber) {
        return seatNumber == null ? "" : seatNumber.replaceAll("\\d", "");
    }
}
