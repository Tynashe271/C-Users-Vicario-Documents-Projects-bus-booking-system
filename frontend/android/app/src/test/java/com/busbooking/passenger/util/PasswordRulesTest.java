package com.busbooking.passenger.util;

import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertNull;

import org.junit.Test;

public class PasswordRulesTest {

    @Test
    public void acceptsPasswordsTheBackendAccepts() {
        assertNull(PasswordRules.problem("Harare2026Bus"));
    }

    @Test
    public void explainsWhatIsMissing() {
        assertEquals("Use at least 10 characters.", PasswordRules.problem("Short1A"));
        assertEquals("Use both upper and lower case letters.", PasswordRules.problem("harare2026bus"));
        assertEquals("Include at least one number.", PasswordRules.problem("HarareBusTrip"));
    }
}
