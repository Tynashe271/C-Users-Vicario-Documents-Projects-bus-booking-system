package com.busbooking.passenger.util;

import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertFalse;
import static org.junit.Assert.assertTrue;

import java.util.ArrayList;
import java.util.Arrays;
import java.util.List;

import org.junit.Test;

public class SeatSelectionTest {

    @Test
    public void togglingSelectsThenDeselectsASeat() {
        SeatSelection selection = new SeatSelection();

        assertTrue(selection.toggle(7, "2B"));
        assertTrue(selection.isSelected(7));
        assertFalse(selection.toggle(7, "2B"));
        assertEquals(0, selection.size());
    }

    @Test
    public void selectionStopsAtTheBookingLimitButAllowsDeselecting() {
        SeatSelection selection = new SeatSelection();
        for (long seatId = 1; seatId <= SeatSelection.MAX_SEATS; seatId++) {
            selection.toggle(seatId, seatId + "A");
        }

        assertFalse(selection.toggle(99, "20A"));
        assertEquals(SeatSelection.MAX_SEATS, selection.size());
        assertFalse(selection.toggle(1, "1A"));
        assertTrue(selection.toggle(99, "20A"));
    }

    @Test
    public void seatsKeepTheOrderTheyWereChosen() {
        SeatSelection selection = new SeatSelection();
        selection.toggle(30, "3A");
        selection.toggle(10, "1A");

        assertEquals(Arrays.asList(30L, 10L), selection.seatIds());
        assertEquals(Arrays.asList("3A", "1A"), selection.seatNumbers());
    }

    @Test
    public void seatNumbersSortByRowThenLetter() {
        List<String> seats = new ArrayList<>(Arrays.asList("10A", "2B", "1B", "2A", "1A", "DRIVER"));
        seats.sort(SeatSelection.SEAT_ORDER);

        assertEquals(Arrays.asList("1A", "1B", "2A", "2B", "10A", "DRIVER"), seats);
    }
}
