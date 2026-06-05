package dev.dfourn.stripeauditor;

import java.nio.file.Path;
import java.util.List;

/** Options controlling a scan. {@code threshold == null} means "none" (never fail). */
public record AuditOptions(
        Severity threshold,
        List<String> ignore,
        List<String> disable,
        Path cwd) {

    public boolean disabled(String ruleId) {
        return disable != null && disable.contains(ruleId);
    }
}
