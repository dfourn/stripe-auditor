import type { AuditResult } from "../types.js";
import { VERSION } from "../version.js";

export function renderJson(result: AuditResult): string {
  return JSON.stringify(
    {
      tool: "stripe-auditor",
      version: VERSION,
      scannedFiles: result.scannedFiles,
      summary: result.summary,
      threshold: result.threshold,
      passed: result.passed,
      findings: result.findings.map((f) => ({
        ruleId: f.ruleId,
        title: f.title,
        severity: f.severity,
        message: f.message,
        path: f.path,
        relPath: f.relPath,
        line: f.line,
        column: f.column,
        snippet: f.snippet,
        remediation: f.remediation,
        docs: f.docs,
      })),
    },
    null,
    2
  );
}
