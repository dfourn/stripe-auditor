package dev.dfourn.stripeauditor;

import java.util.Locale;

/** Severity levels, mirroring the TypeScript auditor's ordering. */
public enum Severity {
    CRITICAL(5),
    HIGH(4),
    MEDIUM(3),
    LOW(2),
    INFO(1);

    /** Higher = more severe. Used for threshold gating and sorting. */
    public final int order;

    Severity(int order) {
        this.order = order;
    }

    /** Lower-case wire form, e.g. "critical", matches the JSON/SARIF output of the TS tool. */
    public String wire() {
        return name().toLowerCase(Locale.ROOT);
    }

    /** Parse a wire form ("critical", "high", ...). Throws on an unknown value. */
    public static Severity fromWire(String s) {
        return Severity.valueOf(s.trim().toUpperCase(Locale.ROOT));
    }
}
