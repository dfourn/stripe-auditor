# 03: Output & CI

Status: **draft**

## Goal
Define the output formats (terminal / JSON / SARIF), the GitHub Action contract,
and the exit-code / severity-threshold behavior that makes the tool usable in CI.

## CLI surface
```
stripe-auditor <path...> [options]

Arguments:
  <path...>                 Files or directories to scan (default: ".")

Options:
  --format <fmt>            terminal | json | sarif        (default: terminal)
  --threshold <sev>         min severity that fails CI:
                            critical | high | medium | low | info | none
                                                            (default: high)
  --config <file>           JSON config file
  --ignore <glob>           Glob to ignore (repeatable)
  --output <file>           Write report to a file instead of stdout
  --no-color                Disable ANSI colors
  --version                 Print version
  --help                    Print help
```

## Terminal format (default)
Human-readable, grouped by severity (critical first), colorized by severity.
Each finding shows `relPath:line:col`, the rule id + title, the specific
message, and a remediation hint. Ends with a summary line and (if any finding is
at/above threshold) a one-line CI verdict.

Sample (illustrative):
```
Stripe Integration Auditor: 7 findings in 4 files

CRITICAL (2)
  src/webhook.ts:14:3  STRIPE001  Webhook signature not verified
    This handler reads the request body and switches on event.type but never
    calls stripe.webhooks.constructEvent.
    Fix: verify with stripe.webhooks.constructEvent(rawBody, sig, secret).
    Docs: https://docs.stripe.com/webhooks#verify-events

  src/config.ts:3:18   STRIPE002  Secret API key exposed
    Hardcoded live secret key literal (sk_live_...). Roll this key now.
    Fix: load from process.env.STRIPE_SECRET_KEY.
    Docs: https://docs.stripe.com/keys#safe-keys

HIGH (3)
  ...

Summary: 2 critical, 3 high, 1 medium, 1 low
Threshold: high -> FAILED (5 findings at or above high)
```

Colors degrade gracefully: disabled with `--no-color`, when `NO_COLOR` is set,
or when stdout is not a TTY.

## JSON format
A single object, stable schema, suitable for piping into other tooling:
```jsonc
{
  "tool": "stripe-auditor",
  "version": "0.1.0",
  "scannedFiles": 42,
  "summary": { "critical": 2, "high": 3, "medium": 1, "low": 1, "info": 0, "total": 7 },
  "threshold": "high",
  "passed": false,
  "findings": [
    {
      "ruleId": "STRIPE001",
      "title": "Webhook signature not verified",
      "severity": "critical",
      "message": "This handler ... never calls stripe.webhooks.constructEvent.",
      "path": "/abs/src/webhook.ts",
      "relPath": "src/webhook.ts",
      "line": 14, "column": 3,
      "snippet": "switch (event.type) {",
      "remediation": "Verify with stripe.webhooks.constructEvent(...).",
      "docs": "https://docs.stripe.com/webhooks#verify-events"
    }
  ]
}
```

## SARIF format (shipped)
SARIF 2.1.0, so GitHub code scanning renders findings in the Security tab and
inline on PRs.
- One `run` with `tool.driver.name = "stripe-auditor"` and a `rules[]` array
  derived from the catalog (id, name, `shortDescription`, `fullDescription`,
  `helpUri = docs`, `defaultConfiguration.level`).
- Severity maps to SARIF `level`: critical/high -> `error`, medium -> `warning`,
  low/info -> `note`.
- Each finding -> a `result` with `ruleId`, `level`, `message.text`, and a
  `physicalLocation` (`artifactLocation.uri = relPath`, `region.startLine`,
  `region.startColumn`).

## Exit codes
| Code | Meaning |
|---|---|
| `0` | No findings at or above the threshold (CI passes). |
| `1` | One or more findings at or above the threshold (CI fails). |
| `2` | Usage error (bad flag, unreadable path). |

`--threshold none` makes the tool report-only (always exits 0 unless a usage
error). This is the "observe first, enforce later" rollout mode.

## GitHub Action contract (`action.yml`)
A composite/Node action that runs the CLI on the checked-out repo.

Inputs:
| Input | Default | Description |
|---|---|---|
| `path` | `.` | Path to scan. |
| `threshold` | `high` | Min severity that fails the job. |
| `format` | `sarif` | Output format the action produces. |
| `output` | `stripe-auditor.sarif` | File to write (for SARIF upload). |
| `config` | `""` | Optional config file. |

Outputs: `findings-count`, `passed`. The action sets a failing exit status when
findings reach the threshold (so the job fails), and writes a SARIF file the
workflow can hand to `github/codeql-action/upload-sarif`.

Recommended workflow snippet (lives in README):
```yaml
- uses: actions/checkout@v4
- uses: ./ # or owner/stripe-auditor@v0
  with:
    path: .
    threshold: high
- uses: github/codeql-action/upload-sarif@v3
  if: always()
  with:
    sarif_file: stripe-auditor.sarif
```

## Decisions
- **Default threshold `high`**, criticals and highs fail CI out of the box;
  mediums/lows inform without blocking. Teams tighten to `medium` or loosen to
  `none` as they mature.
- **SARIF default for the Action, terminal default for the CLI**, each matches
  its primary consumer (GitHub UI vs a human at a terminal).
- **Exit 2 reserved for usage errors** so CI can distinguish "tool broke" from
  "tool found problems."

## Open questions
- PR-comment / annotation output (`::error file=...,line=...::`) as an
  alternative to SARIF upload, nice-to-have, roadmap.

## Out of scope (v0)
- Baseline / suppression files for grandfathering existing findings (roadmap).
