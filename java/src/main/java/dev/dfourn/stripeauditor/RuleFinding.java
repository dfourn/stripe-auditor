package dev.dfourn.stripeauditor;

/**
 * What a rule returns: a location + message (+ optional snippet and severity override).
 * The engine enriches it with the rule's static fields into a {@link Finding}.
 */
public record RuleFinding(int line, int column, String message, String snippet, Severity severityOverride) {

    public RuleFinding(int line, int column, String message) {
        this(line, column, message, null, null);
    }

    public RuleFinding(int line, int column, String message, String snippet) {
        this(line, column, message, snippet, null);
    }
}
