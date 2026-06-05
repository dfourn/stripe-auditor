package dev.dfourn.stripeauditor.reporters;

import com.fasterxml.jackson.core.util.DefaultIndenter;
import com.fasterxml.jackson.core.util.DefaultPrettyPrinter;
import com.fasterxml.jackson.databind.ObjectMapper;
import com.fasterxml.jackson.databind.node.ArrayNode;
import com.fasterxml.jackson.databind.node.ObjectNode;
import dev.dfourn.stripeauditor.AuditResult;
import dev.dfourn.stripeauditor.Finding;
import dev.dfourn.stripeauditor.Rule;
import dev.dfourn.stripeauditor.Severity;
import dev.dfourn.stripeauditor.Version;
import dev.dfourn.stripeauditor.rules.Rules;

/** SARIF 2.1.0 output for GitHub code scanning. Mirrors the TypeScript SARIF reporter. */
public final class SarifReporter implements Reporter {

    private final ObjectMapper mapper = new ObjectMapper();

    private static String level(Severity s) {
        return switch (s) {
            case CRITICAL, HIGH -> "error";
            case MEDIUM -> "warning";
            default -> "note";
        };
    }

    @Override
    public String render(AuditResult result, boolean color) {
        ObjectNode root = mapper.createObjectNode();
        root.put("$schema",
                "https://raw.githubusercontent.com/oasis-tcs/sarif-spec/master/Schemata/sarif-schema-2.1.0.json");
        root.put("version", "2.1.0");

        ArrayNode runs = root.putArray("runs");
        ObjectNode run = runs.addObject();

        ObjectNode driver = run.putObject("tool").putObject("driver");
        driver.put("name", "stripe-auditor-java");
        driver.put("informationUri", "https://github.com/dfourn/stripe-auditor");
        driver.put("version", Version.VERSION);

        ArrayNode driverRules = driver.putArray("rules");
        for (Rule r : Rules.all()) {
            ObjectNode rn = driverRules.addObject();
            rn.put("id", r.id());
            rn.put("name", r.title().replaceAll("\\s+", ""));
            rn.putObject("shortDescription").put("text", r.title());
            rn.putObject("fullDescription").put("text", r.why());
            rn.put("helpUri", r.docs());
            rn.putObject("help").put("text", r.why() + "\n\nRemediation: " + r.remediation());
            rn.putObject("defaultConfiguration").put("level", level(r.severity()));
            rn.putObject("properties").put("severity", r.severity().wire());
        }

        ArrayNode results = run.putArray("results");
        for (Finding f : result.findings()) {
            ObjectNode rn = results.addObject();
            rn.put("ruleId", f.ruleId());
            rn.put("level", level(f.severity()));
            rn.putObject("message").put("text", f.message());

            ObjectNode physical = rn.putArray("locations").addObject().putObject("physicalLocation");
            physical.putObject("artifactLocation").put("uri", f.relPath());
            ObjectNode reg = physical.putObject("region");
            reg.put("startLine", Math.max(1, f.line()));
            reg.put("startColumn", Math.max(1, f.column()));

            ObjectNode props = rn.putObject("properties");
            props.put("severity", f.severity().wire());
            props.put("remediation", f.remediation());
        }

        DefaultIndenter indenter = new DefaultIndenter("  ", "\n");
        DefaultPrettyPrinter pp = new DefaultPrettyPrinter()
                .withObjectIndenter(indenter)
                .withArrayIndenter(indenter);
        try {
            return mapper.writer(pp).writeValueAsString(root);
        } catch (com.fasterxml.jackson.core.JsonProcessingException e) {
            throw new RuntimeException(e);
        }
    }
}
