package dev.dfourn.stripeauditor.reporters;

import com.fasterxml.jackson.core.util.DefaultIndenter;
import com.fasterxml.jackson.core.util.DefaultPrettyPrinter;
import com.fasterxml.jackson.databind.ObjectMapper;
import com.fasterxml.jackson.databind.node.ArrayNode;
import com.fasterxml.jackson.databind.node.ObjectNode;
import dev.dfourn.stripeauditor.AuditResult;
import dev.dfourn.stripeauditor.Finding;
import dev.dfourn.stripeauditor.Severity;
import dev.dfourn.stripeauditor.Version;

/** Stable, machine-readable JSON. Shape matches the TypeScript auditor's JSON reporter. */
public final class JsonReporter implements Reporter {

    private final ObjectMapper mapper = new ObjectMapper();

    @Override
    public String render(AuditResult result, boolean color) {
        ObjectNode root = mapper.createObjectNode();
        root.put("tool", "stripe-auditor-java");
        root.put("version", Version.VERSION);
        root.put("scannedFiles", result.scannedFiles());

        ObjectNode summary = root.putObject("summary");
        for (Severity s : Severity.values()) {
            summary.put(s.wire(), result.summary().getOrDefault(s, 0));
        }
        summary.put("total", result.total());

        root.put("threshold", result.threshold() == null ? "none" : result.threshold().wire());
        root.put("passed", result.passed());

        ArrayNode findings = root.putArray("findings");
        for (Finding f : result.findings()) {
            ObjectNode n = findings.addObject();
            n.put("ruleId", f.ruleId());
            n.put("title", f.title());
            n.put("severity", f.severity().wire());
            n.put("message", f.message());
            n.put("path", f.path());
            n.put("relPath", f.relPath());
            n.put("line", f.line());
            n.put("column", f.column());
            n.put("snippet", f.snippet());
            n.put("remediation", f.remediation());
            n.put("docs", f.docs());
        }

        return write(root);
    }

    private String write(ObjectNode root) {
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
