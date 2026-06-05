package dev.dfourn.stripeauditor;

import java.util.List;

/**
 * A single Stripe footgun check. Pure: inspect one parsed file, return findings.
 * Mirrors the {@code Rule} interface in the TypeScript auditor's {@code types.ts}.
 */
public interface Rule {

    String id();

    String title();

    Severity severity();

    /** Canonical Stripe docs URL. */
    String docs();

    /** One-paragraph "why it matters". */
    String why();

    /** Concrete remediation guidance. */
    String remediation();

    /**
     * If true, the rule runs on every file regardless of whether it uses Stripe.
     * Default ({@code false}) gates the rule on {@link FileContext#usesStripe()}.
     */
    default boolean scanAllFiles() {
        return false;
    }

    List<RuleFinding> check(FileContext ctx);
}
