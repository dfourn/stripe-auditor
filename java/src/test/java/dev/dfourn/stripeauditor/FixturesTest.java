package dev.dfourn.stripeauditor;

import dev.dfourn.stripeauditor.rules.Rules;
import org.junit.jupiter.api.Test;

import java.nio.file.Path;
import java.nio.file.Paths;
import java.util.List;
import java.util.Set;
import java.util.stream.Collectors;

import static org.junit.jupiter.api.Assertions.assertEquals;
import static org.junit.jupiter.api.Assertions.assertFalse;
import static org.junit.jupiter.api.Assertions.assertTrue;

class FixturesTest {

    private static final Path FIXTURES = Paths.get("src", "test", "resources", "fixtures");

    private AuditResult run(Path dir, Severity threshold, List<String> disable) {
        AuditOptions opts = new AuditOptions(
                threshold, List.of(), disable == null ? List.of() : disable, FIXTURES);
        return new Engine(Rules.all()).audit(List.of(dir), opts);
    }

    /** Rule IDs reported against a given fixture file name. */
    private Set<String> rulesFor(AuditResult r, String fileName) {
        return r.findings().stream()
                .filter(f -> f.relPath().endsWith(fileName))
                .map(Finding::ruleId)
                .collect(Collectors.toSet());
    }

    @Test
    void badFixturesFireExpectedRules() {
        AuditResult r = run(FIXTURES.resolve("bad"), null, null);

        assertTrue(rulesFor(r, "SecretKey.java").contains("STRIPE002"));
        assertTrue(rulesFor(r, "UnverifiedWebhook.java").contains("STRIPE001"));

        Set<String> parsed = rulesFor(r, "ParsedBodyWebhook.java");
        assertTrue(parsed.contains("STRIPE003"));
        assertFalse(parsed.contains("STRIPE001"), "verified file must not trip STRIPE001");

        Set<String> charge = rulesFor(r, "LegacyCharge.java");
        assertTrue(charge.contains("STRIPE005"));
        assertTrue(charge.contains("STRIPE004"));

        Set<String> missing = rulesFor(r, "MissingIdempotency.java");
        assertTrue(missing.contains("STRIPE004"));
        assertFalse(missing.contains("STRIPE007"), "getStatus() present should suppress STRIPE007");

        assertTrue(rulesFor(r, "MoneyFloat.java").contains("STRIPE008"));
        assertTrue(rulesFor(r, "SwallowedException.java").contains("STRIPE010"));
        assertTrue(rulesFor(r, "PciCardData.java").contains("STRIPE011"));
    }

    @Test
    void pciRuleDedupesPerIdentifier() {
        AuditResult r = run(FIXTURES.resolve("bad"), null, null);
        long pci = r.findings().stream()
                .filter(f -> f.relPath().endsWith("PciCardData.java") && f.ruleId().equals("STRIPE011"))
                .count();
        // cardNumber + cvc = two distinct identifiers, reported once each (expYear ignored).
        assertEquals(2, pci);
    }

    @Test
    void goodFixturesAreSilent() {
        AuditResult r = run(FIXTURES.resolve("good"), null, null);
        assertTrue(r.findings().isEmpty(),
                "good fixtures produced findings: " + r.findings());
    }

    @Test
    void nonStripeWebhookDoesNotTripStripe001() {
        AuditResult r = run(FIXTURES.resolve("good"), null, null);
        assertTrue(rulesFor(r, "GitHubWebhook.java").isEmpty());
    }

    @Test
    void idempotencyViaVariableIsNotFlagged() {
        AuditResult r = run(FIXTURES.resolve("good"), null, null);
        assertFalse(rulesFor(r, "IdempotentViaVariable.java").contains("STRIPE004"));
    }

    @Test
    void integerAmountMathIsNotFlagged() {
        AuditResult r = run(FIXTURES.resolve("good"), null, null);
        assertFalse(rulesFor(r, "IntegerAmount.java").contains("STRIPE008"),
                "(long)(long * long) is correct integer minor-unit math");
    }

    @Test
    void delegatedWebhookVerificationIsNotFlagged() {
        AuditResult r = run(FIXTURES.resolve("good"), null, null);
        assertFalse(rulesFor(r, "DelegatedWebhook.java").contains("STRIPE001"),
                "verification delegated to a verifier service must not fire STRIPE001");
    }

    @Test
    void nonStripeLookalikesAreNotFlagged() {
        // Product.create (domain), dialog.confirm(), cvcCount, non-Stripe setAmount with integer math.
        AuditResult r = run(FIXTURES.resolve("good"), null, null);
        assertTrue(rulesFor(r, "NonStripeApi.java").isEmpty(),
                "domain look-alikes must not be flagged: " + rulesFor(r, "NonStripeApi.java"));
    }

    @Test
    void thresholdGating() {
        // bad/ has criticals and highs -> fails at default high.
        assertFalse(run(FIXTURES.resolve("bad"), Severity.HIGH, null).passed());

        // A medium-only file passes at threshold=high but fails at threshold=medium.
        Path mediumOnly = FIXTURES.resolve("bad").resolve("SwallowedException.java");
        assertTrue(run(mediumOnly, Severity.HIGH, null).passed());
        assertFalse(run(mediumOnly, Severity.MEDIUM, null).passed());
    }

    @Test
    void disableRemovesARule() {
        AuditResult r = run(FIXTURES.resolve("bad"), null, List.of("STRIPE002"));
        assertTrue(r.findings().stream().noneMatch(f -> f.ruleId().equals("STRIPE002")));
    }

    @Test
    void thresholdNonePassesEvenWithFindings() {
        AuditResult r = run(FIXTURES.resolve("bad"), null, null);
        assertFalse(r.findings().isEmpty());
        assertTrue(r.passed(), "threshold=none must pass regardless of findings");
    }
}
