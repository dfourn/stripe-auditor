# stripe-auditor

[![license: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](./LICENSE)
[![node](https://img.shields.io/badge/node-%3E%3D18-brightgreen.svg)](https://nodejs.org)

A static analyzer for Stripe integrations. It scans your JS/TS code for the
specific, documented mistakes that cause real payment incidents, and tells you
exactly what's wrong, why it matters, and how to fix it. CLI and GitHub Action.
No LLM, no API key, no network calls.

## Why this exists

Most Stripe outages I've seen, read postmortems about, or helped untangle are
not exotic. They're the same short list, over and over:

- A webhook endpoint that never verifies the signature, so anyone who finds the
  URL can POST a forged `checkout.session.completed` and get an order fulfilled
  for free.
- A webhook that *does* verify, but `app.use(express.json())` already parsed the
  body, so `constructEvent` compares the signature against re-serialized bytes
  and rejects every legitimate event.
- Money stored or sent as a float. `amount: 9.99` gets rejected; a price
  multiplied by 100 overcharges a JPY customer by 100x because the yen is
  zero-decimal.
- A `paymentIntents.create` with no idempotency key, so a network retry quietly
  creates a second charge.
- An `sk_live_` key sitting in a source file, sometimes in a client bundle.

None of these are hard to get right. They're hard to *remember* to get right, on
every PR, across a team, forever. That's exactly the kind of knowledge that
should live in CI instead of in someone's head. So I encoded it into rules that
run in milliseconds and fail the build before the mistake ships.

Each rule maps to a real, citable Stripe footgun. When it fires, you get the
severity, a plain-English explanation of the blast radius, a concrete fix, and a
link to the relevant Stripe docs page. It is opinionated on purpose: it only
knows Stripe, and it tries hard not to cry wolf.

## Install

Not yet published to npm. Clone and build it, or use the [GitHub Action](#github-action):

```bash
git clone https://github.com/dfourn/stripe-auditor
cd stripe-auditor/javascript
npm install && npm run build
node dist/cli.js <path...> [options]
```

Requires Node 18+. (Once published, this becomes `npx stripe-auditor <path...>`.)

## Usage

```bash
stripe-auditor <path...> [options]
```

| Option | Default | Description |
|---|---|---|
| `--format <fmt>` | `terminal` | `terminal` \| `json` \| `sarif` |
| `--threshold <sev>` | `high` | Min severity that fails CI: `critical` \| `high` \| `medium` \| `low` \| `info` \| `none` |
| `--config <file>` | n/a | JSON config file |
| `--ignore <glob>` | n/a | Glob to ignore (repeatable) |
| `--disable <id>` | n/a | Rule id to disable, e.g. `STRIPE009` (repeatable) |
| `--output <file>` | stdout | Write the report to a file |
| `--no-color` | n/a | Disable ANSI colors |
| `--version`, `--help` | n/a | |

Exit codes: `0` clean (no findings at or above threshold) · `1` findings at or
above threshold (CI fails) · `2` usage error.

### Example

Run it against the bundled sample of intentionally-bad fixtures:

```bash
node dist/cli.js fixtures/bad --threshold high
```

```
Stripe Integration Auditor: 23 finding(s) in 8 file(s)

 CRITICAL (3)
  fixtures/bad/secret-key.ts:4:28  STRIPE002  Secret API key exposed
    Hardcoded live secret key literal (sk_live_...). Move it to an environment variable and roll the key.
    | const stripe = new Stripe("sk_live_***");
    Fix: Never hardcode secret keys. Load from an environment variable / secret manager.
    Docs: https://docs.stripe.com/keys#safe-keys

  fixtures/bad/webhook-no-verify.js:5:1  STRIPE001  Webhook signature not verified
    This file looks like a Stripe webhook handler but never calls constructEvent and never
    reads the stripe-signature header. Events are not authenticated.
    Docs: https://docs.stripe.com/webhooks#verify-events

  ...

 HIGH (13)
  fixtures/bad/legacy-charge.ts:10:24  STRIPE004  Missing idempotency key on create/mutating call
    charges.create has no idempotencyKey in its request options. A retry can duplicate this operation.
    Docs: https://docs.stripe.com/api/idempotent_requests

  ...

 MEDIUM (7)
  ...

Summary: 3 critical, 13 high, 7 medium
Threshold: high -> FAILED (16 finding(s) at or above high)
```

For machine-readable output use `--format json`; for GitHub code scanning use
`--format sarif`.

## Rule catalog

| ID | Title | Severity | Docs |
|---|---|---|---|
| STRIPE001 | Webhook signature not verified | critical | [verify events](https://docs.stripe.com/webhooks#verify-events) |
| STRIPE002 | Secret API key exposed | critical | [keys](https://docs.stripe.com/keys#safe-keys) |
| STRIPE003 | Webhook verified against parsed (not raw) body | critical | [endpoint setup](https://docs.stripe.com/webhooks#endpoint-instructions) |
| STRIPE004 | Missing idempotency key on create/mutating call | high | [idempotency](https://docs.stripe.com/api/idempotent_requests) |
| STRIPE005 | Legacy Charges API used for a new payment | high | [Charges to PaymentIntents](https://docs.stripe.com/payments/payment-intents/migration/charges) |
| STRIPE006 | No pinned Stripe API version | high | [versioning](https://docs.stripe.com/api/versioning) |
| STRIPE007 | Unhandled SCA / PaymentIntent status | high | [PI lifecycle](https://docs.stripe.com/payments/paymentintents/lifecycle) |
| STRIPE008 | Money as float / zero-decimal currency bug | high | [currencies](https://docs.stripe.com/currencies#zero-decimal) |
| STRIPE009 | Webhook handler not idempotent | medium | [duplicate events](https://docs.stripe.com/webhooks#handle-duplicate-events) |
| STRIPE010 | Stripe call without error handling | medium | [error handling](https://docs.stripe.com/error-handling) |
| STRIPE011 | Possible raw card data handling (PCI) | high | [PCI guide](https://docs.stripe.com/security/guide#validating-pci-compliance) |

Full rationale and remediation for each rule lives in
[`specs/02-rule-catalog.md`](specs/02-rule-catalog.md).

A note on confidence, since it matters for whether you trust a tool enough to
gate a build on it. Some rules match an unambiguous pattern (a hardcoded
`sk_live_` literal, a `charges.create` call, a `new Stripe()` with no
`apiVersion`). Others are heuristics: the absence of something (a handler that never
de-duplicates, say) can't be proven statically and is inferred
from signals. Heuristic rules ship at conservative severities, and every rule is
individually disableable. The catalog marks which is which.

### Suppressing a finding

Add a directive on the line above the code:

```ts
// stripe-auditor-disable-next-line STRIPE006
const stripe = new Stripe(key);
```

Or disable a rule project-wide with a config file:

```json
{
  "disable": ["STRIPE009"],
  "threshold": "high",
  "ignore": ["**/*.test.ts"]
}
```

```bash
stripe-auditor . --config stripe-auditor.json
```

## GitHub Action

```yaml
name: Stripe Audit
on: [pull_request]
jobs:
  stripe-audit:
    runs-on: ubuntu-latest
    permissions:
      contents: read
      security-events: write   # to upload SARIF
    steps:
      - uses: actions/checkout@v4
      - uses: dfourn/stripe-auditor/javascript@v0
        with:
          path: .
          threshold: high
      - uses: github/codeql-action/upload-sarif@v3
        if: always()
        with:
          sarif_file: stripe-auditor.sarif
```

The job fails if any finding reaches the threshold. The SARIF upload surfaces
findings in the repo's **Security** tab and inline on the PR diff.

## How it works

1. Walk the target path, collecting `.js/.jsx/.ts/.tsx/.mjs/.cjs/.mts/.cts`
   files and skipping the usual noise (`node_modules`, `dist`, `build`,
   `coverage`, `.next`, and friends).
2. Parse each file once to an ESTree AST
   (`@typescript-eslint/typescript-estree`). If a file fails to parse, the raw
   source is kept so the lexical rules still run.
3. Run each enabled rule over a shared per-file context. Structural rules walk
   the AST; lexical rules match against the source. A rule that throws is caught
   and skipped, so one odd file never crashes the scan.
4. Sort findings by severity, render through the chosen reporter, and exit
   non-zero if anything reaches the threshold.

Architecture and design decisions: [`specs/01-architecture.md`](specs/01-architecture.md).

## What it is NOT

- **Not a general-purpose linter.** It only knows Stripe. Keep using
  ESLint/TypeScript for everything else.
- **Not an LLM tool** (in v0). Zero keys, zero network during a scan, fully
  deterministic, the same code always yields the same findings.
- **Not a correctness guarantee.** A clean run means "none of the known
  footguns matched," not "your integration is provably correct." It catches the
  common mistakes, not every possible one.

## Develop

```bash
npm install
npm run build      # typecheck + emit dist/
npm test           # run the auditor against fixtures
npm run audit -- ./fixtures/bad --threshold none   # try it locally
```

Specs live in [`specs/`](specs/). The roadmap (Python coverage, autofix
suggestions, an opt-in LLM deep-mode) is in
[`specs/04-roadmap.md`](specs/04-roadmap.md). Issues and PRs that add a new
real-world footgun, ideally with a fixture and a docs link, are welcome.

## Author

Built by Daniel Patyński.

- GitHub: [github.com/dfourn](https://github.com/dfourn)
- LinkedIn: [linkedin.com/in/dpatynski](https://linkedin.com/in/dpatynski)
- Email: dpatynski@gmail.com

## License

MIT, see [LICENSE](./LICENSE).
