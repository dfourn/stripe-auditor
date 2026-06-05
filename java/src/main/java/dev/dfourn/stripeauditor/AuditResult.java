package dev.dfourn.stripeauditor;

import java.util.EnumMap;
import java.util.List;
import java.util.Map;

/** The outcome of a scan: findings + summary + pass/fail against the threshold. */
public record AuditResult(
        int scannedFiles,
        List<Finding> findings,
        Map<Severity, Integer> summary,
        int total,
        Severity threshold,
        boolean passed) {

    /** Build a result from raw findings, computing the summary and pass/fail gate. */
    public static AuditResult of(int scannedFiles, List<Finding> findings, Severity threshold) {
        Map<Severity, Integer> summary = new EnumMap<>(Severity.class);
        for (Severity s : Severity.values()) {
            summary.put(s, 0);
        }
        for (Finding f : findings) {
            summary.merge(f.severity(), 1, Integer::sum);
        }
        boolean passed = threshold == null
                || findings.stream().noneMatch(f -> f.severity().order >= threshold.order);
        return new AuditResult(scannedFiles, findings, summary, findings.size(), threshold, passed);
    }
}
