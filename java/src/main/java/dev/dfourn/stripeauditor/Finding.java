package dev.dfourn.stripeauditor;

/** A fully-resolved finding: rule metadata + location, ready to report. */
public record Finding(
        String ruleId,
        String title,
        Severity severity,
        String message,
        String path,
        String relPath,
        int line,
        int column,
        String snippet,
        String remediation,
        String docs) {
}
