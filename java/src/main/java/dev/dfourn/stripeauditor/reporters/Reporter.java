package dev.dfourn.stripeauditor.reporters;

import dev.dfourn.stripeauditor.AuditResult;

/** Renders an {@link AuditResult} to a string for a given output format. */
public interface Reporter {
    String render(AuditResult result, boolean color);
}
