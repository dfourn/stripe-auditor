# Stripe Integration Auditor: Java

A deterministic, rule-based static analyzer, **CLI + GitHub Action**, that scans a **Java**
codebase for common **Stripe-integration footguns** and reports each with a severity, an
explanation of **why it matters**, and a **concrete fix**.

It's the Java sibling of the [JavaScript/TypeScript auditor](../javascript). Same catalog,
same severities, same exit codes, but the rules speak Java: the Stripe Java SDK, checked
`StripeException`, Spring webhook handlers, `long` minor-unit amounts.

- **Fast & free.** Pure static analysis with [JavaParser](https://javaparser.org/), no LLM,
  no API key, no network.
- **Deterministic.** Same code in, same findings out. Safe to gate a build on.
- **Specific.** Every rule is a real Stripe footgun with a docs citation and a correct fix, not generic lint.

## Why this one is its own tool

You can't sensibly audit Java by parsing it with a JavaScript tool. A static analyzer needs
a real parser for the language it's reading. So this is a proper Java project: JavaParser for
the AST, a rule engine that mirrors the TS design, and the same terminal / JSON / SARIF
reporters. Writing it in Java also let the rules reflect how Stripe bugs actually look on the
JVM (see STRIPE010 below).

## Install & run

Requires **Java 17+**.

```bash
# build the runnable jar
mvn -B -DskipTests package        # -> target/stripe-auditor-java.jar

# scan
java -jar target/stripe-auditor-java.jar <path...> [options]
```

```bash
java -jar target/stripe-auditor-java.jar ./src/main/java --threshold high
```

| Option | Default | Description |
|---|---|---|
| `--format <fmt>` | `terminal` | `terminal` \| `json` \| `sarif` |
| `--threshold <sev>` | `high` | Min severity that fails CI: `critical` \| `high` \| `medium` \| `low` \| `info` \| `none` |
| `--config <file>` | n/a | JSON config file (`disable`, `ignore`, `threshold`) |
| `--ignore <glob>` | n/a | Glob to ignore (repeatable) |
| `--output <file>` | stdout | Write the report to a file |
| `--no-color` | n/a | Disable ANSI colors |
| `--version`, `--help` | n/a | |

Exit codes: `0` clean · `1` findings at/above threshold (CI fails) · `2` usage error.

## Rule catalog

| ID | Title | Severity | Docs |
|---|---|---|---|
| STRIPE001 | Webhook signature not verified | critical | [verify events](https://docs.stripe.com/webhooks#verify-events) |
| STRIPE002 | Secret API key exposed | critical | [keys](https://docs.stripe.com/keys#safe-keys) |
| STRIPE003 | Webhook verified against parsed (not raw) body | critical | [endpoint setup](https://docs.stripe.com/webhooks#endpoint-instructions) |
| STRIPE004 | Missing idempotency key on create | high | [idempotency](https://docs.stripe.com/api/idempotent_requests) |
| STRIPE005 | Legacy Charges API used for a new payment | high | [Charges → PaymentIntents](https://docs.stripe.com/payments/payment-intents/migration/charges) |
| STRIPE007 | Unhandled SCA / PaymentIntent status | high | [PI lifecycle](https://docs.stripe.com/payments/paymentintents/lifecycle) |
| STRIPE008 | Money as float / zero-decimal currency bug | high | [currencies](https://docs.stripe.com/currencies#zero-decimal) |
| STRIPE010 | Stripe call error swallowed | medium | [error handling](https://docs.stripe.com/error-handling) |
| STRIPE011 | Possible raw card data handling (PCI) | high | [PCI guide](https://docs.stripe.com/security/guide#validating-pci-compliance) |

Two rules from the catalog are intentionally handled differently here:

- **STRIPE006 (API version not pinned)** is omitted: the Stripe Java SDK pins the API version
  per release, so there's no per-call version to forget. (A future check may verify the SDK is
  pinned to a fixed version in `pom.xml` rather than a range.)
- **STRIPE010** is reframed. In TypeScript the footgun is a Stripe call with no error handling
  at all. In Java the compiler already forces you to handle the checked `StripeException`, so
  the real bug is **swallowing** it: an empty catch, or one that only logs and lets execution
  continue as if the call succeeded.
- **STRIPE009 (webhook handler not idempotent)** is on the roadmap.

Rules are tuned to minimize false positives: STRIPE001 won't fire on a non-Stripe webhook
handler, STRIPE004/005/007 only fire when the resource type (`Charge`, `PaymentIntent`, …) is
actually imported from `com.stripe` (so a domain class of the same name is ignored), STRIPE008
only flags a genuine floating-point literal in a Stripe `setAmount(...)`, and STRIPE011 matches
exact card-field names (`cvc`, `cardNumber`, …) rather than substrings like `cvcCount`.

**Known limitations (v0), by design:** detection is single-file and matches the static-call
style (`PaymentIntent.create(...)`). The fluent `StripeClient` style
(`client.paymentIntents().create(...)`) and verification delegated to a helper in another file
aren't tracked yet, and `STRIPE007`'s status check is detected file-wide. These are deliberate
trade-offs to keep false positives near zero; widening them is on the roadmap.

## Disabling rules

Via a JSON config file:

```json
{
  "disable": ["STRIPE010"],
  "threshold": "high",
  "ignore": ["**/generated/**"]
}
```

```bash
java -jar target/stripe-auditor-java.jar . --config stripe-auditor.json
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
      - uses: dfourn/stripe-auditor/java@v0
        with:
          path: .
          threshold: high
      - uses: github/codeql-action/upload-sarif@v3
        if: always()
        with:
          sarif_file: stripe-auditor.sarif
```

## How it works

1. Walk the target path, collecting `.java` files (skipping `target`, `build`, `node_modules`, etc.).
2. Parse each file once to a JavaParser AST. On a parse error, lexical rules (e.g. the secret-key
   scan) still run over the raw source.
3. Run each enabled rule; rules gate on whether the file uses the Stripe SDK unless they're
   explicitly file-wide (secret keys, unverified webhooks).
4. Sort findings by severity, render via the chosen reporter, and exit non-zero if any finding
   reaches the threshold.

## What it is NOT

- **Not a general-purpose linter.** It only knows Stripe; use Checkstyle / SpotBugs for the rest.
- **Not an LLM tool.** Zero keys, zero network during a scan.
- **Not a correctness guarantee.** A clean run means "none of the known footguns matched."

## Develop

```bash
mvn -B verify     # compile + run the JUnit fixture tests
mvn -B package    # build target/stripe-auditor-java.jar
```

Rules live in `src/main/java/dev/dfourn/stripeauditor/rules/`; fixtures (good, bad, and
negative-control cases) live in `src/test/resources/fixtures/`.

## License

MIT, see [../LICENSE](../LICENSE).
