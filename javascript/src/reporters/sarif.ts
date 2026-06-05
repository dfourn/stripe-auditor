import type { AuditResult, Severity } from "../types.js";
import { rules } from "../rules/index.js";
import { VERSION } from "../version.js";

/** SARIF 2.1.0 level mapping. */
function sarifLevel(sev: Severity): "error" | "warning" | "note" {
  if (sev === "critical" || sev === "high") return "error";
  if (sev === "medium") return "warning";
  return "note";
}

export function renderSarif(result: AuditResult): string {
  const driverRules = rules.map((r) => ({
    id: r.id,
    name: r.title.replace(/\s+/g, ""),
    shortDescription: { text: r.title },
    fullDescription: { text: r.why },
    helpUri: r.docs,
    help: {
      text: `${r.why}\n\nRemediation: ${r.remediation}`,
    },
    defaultConfiguration: { level: sarifLevel(r.severity) },
    properties: { severity: r.severity },
  }));

  const results = result.findings.map((f) => ({
    ruleId: f.ruleId,
    level: sarifLevel(f.severity),
    message: { text: f.message },
    locations: [
      {
        physicalLocation: {
          artifactLocation: { uri: f.relPath },
          region: {
            startLine: Math.max(1, f.line),
            startColumn: Math.max(1, f.column),
          },
        },
      },
    ],
    properties: { severity: f.severity, remediation: f.remediation },
  }));

  const sarif = {
    $schema:
      "https://raw.githubusercontent.com/oasis-tcs/sarif-spec/master/Schemata/sarif-schema-2.1.0.json",
    version: "2.1.0",
    runs: [
      {
        tool: {
          driver: {
            name: "stripe-auditor",
            informationUri: "https://github.com/dfourn/stripe-auditor",
            version: VERSION,
            rules: driverRules,
          },
        },
        results,
      },
    ],
  };

  return JSON.stringify(sarif, null, 2);
}
