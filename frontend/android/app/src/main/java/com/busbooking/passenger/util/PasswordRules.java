package com.busbooking.passenger.util;

/** Mirrors the backend rule (10+ characters, upper and lower case, a number) so users get instant feedback. */
public final class PasswordRules {

    private PasswordRules() {
    }

    /** @return null when the password is acceptable, otherwise what is missing. */
    public static String problem(String password) {
        if (password == null || password.length() < 10) {
            return "Use at least 10 characters.";
        }
        if (password.chars().noneMatch(Character::isUpperCase) || password.chars().noneMatch(Character::isLowerCase)) {
            return "Use both upper and lower case letters.";
        }
        if (password.chars().noneMatch(Character::isDigit)) {
            return "Include at least one number.";
        }
        return null;
    }
}
