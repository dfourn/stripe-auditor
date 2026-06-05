import type { AuditResult, Finding, Severity } from "../types.js";

interface TerminalOptions {
  color: boolean;
}

const RESET = "\x1b[0m";
const BOLD = "\x1b[1m";
const DIM = "\x1b[2m";

const SEV_COLOR: Record<Severity, string> = {
  critical: "\x1b[41m\x1b[97m", // white on red bg
  high: "\x1b[31m", // red
  medium: "\x1b[33m", // yellow
  low: "\x1b[36m", // cyan
  info: "\x1b[90m", // gray
};

const SEV_LABEL: Record<Severity, string> = {
  critical: "CRITICAL",
  high: "HIGH",
  medium: "MEDIUM",
  low: "LOW",
  info: "INFO",
};

const ORDER: Severity[] = ["critical", "high", "medium", "low", "info"];

export function renderTerminal(
  result: AuditResult,
  opts: TerminalOptions
): string {
  const c = (code: string, text: string) =>
    opts.color ? `${code}${text}${RESET}` : text;

  const out: string[] = [];
  const fileCount = new Set(result.findings.map((f) => f.relPath)).size;

  if (result.findings.length === 0) {
    out.push(
      c(
        "\x1b[32m",
        `Stripe Integration Auditor: no findings in ${result.scannedFiles} scanned file(s). Clean.`
      )
    );
    return out.join("\n");
  }

  out.push(
    c(
      BOLD,
      `Stripe Integration Auditor: ${result.findings.length} finding(s) in ${fileCount} file(s)`
    )
  );
  out.push("");

  for (const sev of ORDER) {
    const group = result.findings.filter((f) => f.severity === sev);
    if (group.length === 0) continue;
    out.push(c(SEV_COLOR[sev], ` ${SEV_LABEL[sev]} (${group.length}) `));
    for (const f of group) {
      out.push(renderFinding(f, c));
      out.push("");
    }
  }

  out.push(renderSummary(result, c));
  return out.join("\n");
}

function renderFinding(
  f: Finding,
  c: (code: string, text: string) => string
): string {
  const loc = c(BOLD, `${f.relPath}:${f.line}:${f.column}`);
  const id = c(SEV_COLOR[f.severity], f.ruleId);
  const lines: string[] = [];
  lines.push(`  ${loc}  ${id}  ${f.title}`);
  lines.push(`    ${f.message}`);
  if (f.snippet) {
    lines.push(c(DIM, `    | ${f.snippet}`));
  }
  lines.push(c(DIM, `    Fix: ${f.remediation}`));
  lines.push(c(DIM, `    Docs: ${f.docs}`));
  return lines.join("\n");
}

function renderSummary(
  result: AuditResult,
  c: (code: string, text: string) => string
): string {
  const s = result.summary;
  const parts: string[] = [];
  for (const sev of ORDER) {
    if (s[sev] > 0) parts.push(`${s[sev]} ${sev}`);
  }
  const summaryLine = `Summary: ${parts.join(", ") || "0 findings"}`;
  const lines = [summaryLine];

  if (result.threshold === "none") {
    lines.push(c(DIM, "Threshold: none -> report-only (exit 0)"));
  } else if (result.passed) {
    lines.push(
      c(
        "\x1b[32m",
        `Threshold: ${result.threshold} -> PASSED (no findings at or above ${result.threshold})`
      )
    );
  } else {
    const atOrAbove = countAtOrAbove(result);
    lines.push(
      c(
        "\x1b[31m",
        `Threshold: ${result.threshold} -> FAILED (${atOrAbove} finding(s) at or above ${result.threshold})`
      )
    );
  }
  return lines.join("\n");
}

function countAtOrAbove(result: AuditResult): number {
  const orderIndex = ORDER.indexOf(result.threshold as Severity);
  if (orderIndex < 0) return 0;
  const allowed = new Set(ORDER.slice(0, orderIndex + 1));
  return result.findings.filter((f) => allowed.has(f.severity)).length;
}
