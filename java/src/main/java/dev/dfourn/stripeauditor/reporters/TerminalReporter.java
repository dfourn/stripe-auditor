package dev.dfourn.stripeauditor.reporters;

import dev.dfourn.stripeauditor.AuditResult;
import dev.dfourn.stripeauditor.Finding;
import dev.dfourn.stripeauditor.Severity;

import java.util.List;
import java.util.stream.Collectors;

/** Human-readable terminal output, grouped by severity, with a verdict line. */
public final class TerminalReporter implements Reporter {

    private static final String RESET = "[0m";
    private static final String BOLD = "[1m";
    private static final String DIM = "[2m";
    private static final String GREEN = "[32m";
    private static final String RED = "[31m";

    private static String sevColor(Severity s) {
        return switch (s) {
            case CRITICAL -> "[41m[97m"; // white on red bg
            case HIGH -> "[31m";               // red
            case MEDIUM -> "[33m";             // yellow
            case LOW -> "[36m";                // cyan
            case INFO -> "[90m";               // gray
        };
    }

    @Override
    public String render(AuditResult result, boolean color) {
        StringBuilder out = new StringBuilder();

        if (result.findings().isEmpty()) {
            return color(GREEN, "Stripe Integration Auditor: no findings in "
                    + result.scannedFiles() + " scanned file(s). Clean.", color);
        }

        long fileCount = result.findings().stream().map(Finding::relPath).distinct().count();
        out.append(color(BOLD, "Stripe Integration Auditor: " + result.findings().size()
                + " finding(s) in " + fileCount + " file(s)", color));
        out.append("\n\n");

        for (Severity sev : Severity.values()) {
            List<Finding> group = result.findings().stream()
                    .filter(f -> f.severity() == sev).toList();
            if (group.isEmpty()) {
                continue;
            }
            out.append(color(sevColor(sev), " " + sev.name() + " (" + group.size() + ") ", color));
            out.append("\n");
            for (Finding f : group) {
                out.append(renderFinding(f, color)).append("\n\n");
            }
        }

        out.append(renderSummary(result, color));
        return out.toString();
    }

    private String renderFinding(Finding f, boolean color) {
        String loc = color(BOLD, f.relPath() + ":" + f.line() + ":" + f.column(), color);
        String id = color(sevColor(f.severity()), f.ruleId(), color);
        StringBuilder b = new StringBuilder();
        b.append("  ").append(loc).append("  ").append(id).append("  ").append(f.title()).append("\n");
        b.append("    ").append(f.message());
        if (f.snippet() != null && !f.snippet().isBlank()) {
            b.append("\n").append(color(DIM, "    | " + f.snippet(), color));
        }
        b.append("\n").append(color(DIM, "    Fix: " + f.remediation(), color));
        b.append("\n").append(color(DIM, "    Docs: " + f.docs(), color));
        return b.toString();
    }

    private String renderSummary(AuditResult result, boolean color) {
        String parts = java.util.Arrays.stream(Severity.values())
                .filter(s -> result.summary().getOrDefault(s, 0) > 0)
                .map(s -> result.summary().get(s) + " " + s.wire())
                .collect(Collectors.joining(", "));
        if (parts.isEmpty()) {
            parts = "0 findings";
        }
        StringBuilder b = new StringBuilder("Summary: ").append(parts);

        if (result.threshold() == null) {
            b.append("\n").append(color(DIM, "Threshold: none -> report-only (exit 0)", color));
        } else if (result.passed()) {
            b.append("\n").append(color(GREEN, "Threshold: " + result.threshold().wire()
                    + " -> PASSED (no findings at or above " + result.threshold().wire() + ")", color));
        } else {
            long atOrAbove = result.findings().stream()
                    .filter(f -> f.severity().order >= result.threshold().order).count();
            b.append("\n").append(color(RED, "Threshold: " + result.threshold().wire()
                    + " -> FAILED (" + atOrAbove + " finding(s) at or above "
                    + result.threshold().wire() + ")", color));
        }
        return b.toString();
    }

    private static String color(String code, String text, boolean on) {
        return on ? code + text + RESET : text;
    }
}
