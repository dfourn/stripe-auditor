package dev.dfourn.stripeauditor;

import com.fasterxml.jackson.databind.JsonNode;
import com.fasterxml.jackson.databind.ObjectMapper;
import dev.dfourn.stripeauditor.reporters.JsonReporter;
import dev.dfourn.stripeauditor.reporters.SarifReporter;
import dev.dfourn.stripeauditor.reporters.TerminalReporter;
import dev.dfourn.stripeauditor.rules.Rules;
import org.junit.jupiter.api.Test;

import java.nio.file.Path;
import java.nio.file.Paths;
import java.util.List;

import static org.junit.jupiter.api.Assertions.assertEquals;
import static org.junit.jupiter.api.Assertions.assertFalse;
import static org.junit.jupiter.api.Assertions.assertTrue;

class ReportersTest {

    private static final Path FIXTURES = Paths.get("src", "test", "resources", "fixtures");

    private AuditResult badResult() {
        AuditOptions opts = new AuditOptions(Severity.HIGH, List.of(), List.of(), FIXTURES);
        return new Engine(Rules.all()).audit(List.of(FIXTURES.resolve("bad")), opts);
    }

    @Test
    void jsonReporterIsValidAndStable() throws Exception {
        AuditResult r = badResult();
        String json = new JsonReporter().render(r, false);
        JsonNode root = new ObjectMapper().readTree(json);

        assertEquals("stripe-auditor-java", root.get("tool").asText());
        assertTrue(root.has("version"));
        assertEquals(r.total(), root.get("summary").get("total").asInt());
        assertFalse(root.get("passed").asBoolean(), "bad fixtures should fail at high");
        assertEquals(r.findings().size(), root.get("findings").size());
        assertEquals("high", root.get("threshold").asText());
    }

    @Test
    void sarifReporterIsSarif210() throws Exception {
        AuditResult r = badResult();
        String sarif = new SarifReporter().render(r, false);
        JsonNode root = new ObjectMapper().readTree(sarif);

        assertEquals("2.1.0", root.get("version").asText());
        JsonNode driver = root.get("runs").get(0).get("tool").get("driver");
        assertEquals("stripe-auditor-java", driver.get("name").asText());
        assertEquals("https://github.com/dfourn/stripe-auditor", driver.get("informationUri").asText());
        assertTrue(driver.get("rules").size() > 0);
        assertEquals(r.findings().size(), root.get("runs").get(0).get("results").size());
    }

    @Test
    void terminalReporterRendersVerdict() {
        AuditResult r = badResult();
        String out = new TerminalReporter().render(r, false);
        assertTrue(out.contains("Stripe Integration Auditor"));
        assertTrue(out.contains("FAILED"));
        assertFalse(out.contains("["), "no-color output must not contain ANSI codes");
    }

    @Test
    void terminalReporterReportsCleanRun() {
        AuditOptions opts = new AuditOptions(Severity.HIGH, List.of(), List.of(), FIXTURES);
        AuditResult clean = new Engine(Rules.all()).audit(List.of(FIXTURES.resolve("good")), opts);
        String out = new TerminalReporter().render(clean, false);
        assertTrue(out.contains("Clean."));
    }
}
