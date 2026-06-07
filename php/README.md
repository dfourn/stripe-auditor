# stripe-auditor (PHP)

[![license: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](../LICENSE)
[![php](https://img.shields.io/badge/php-%3E%3D8.1-777bb4.svg)](https://www.php.net)

A static analyzer for Stripe integrations. It scans your PHP code for the
specific, documented mistakes that cause real payment incidents, and tells you
exactly what's wrong, why it matters, and how to fix it. CLI and GitHub Action.
No LLM, no API key, no network calls.

This is the PHP sibling of the [JavaScript/TypeScript](../javascript) and
[Java](../java) auditors — same rule catalog, same output formats, same exit-code
behavior, adapted to the [`stripe/stripe-php`](https://github.com/stripe/stripe-php)
SDK and common PHP/framework request idioms.

## Why this exists

Most Stripe outages are not exotic. They're the same short list, over and over:

- A webhook endpoint that never verifies the signature, so anyone who finds the
  URL can POST a forged `checkout.session.completed` and get an order fulfilled
  for free.
- A webhook that *does* verify, but the body was already parsed (a framework
  request array, `json_decode`), so `Webhook::constructEvent` compares the
  signature against re-serialized bytes and rejects every legitimate event.
- Money stored or sent as a float. `'amount' => 9.99` gets rejected; a price
  multiplied by 100 overcharges a JPY customer 100x because the yen is
  zero-decimal.
- A `PaymentIntent::create` with no idempotency key, so a network retry quietly
  creates a second charge.
- An `sk_live_` key sitting in a source file.

None of these are hard to get right. They're hard to *remember* to get right, on
every PR, across a team, forever. So this encodes them into rules that run in
milliseconds and fail the build before the mistake ships.

## Install

Not yet published to Packagist. Clone and install, or use the [GitHub Action](#github-action):

```bash
git clone https://github.com/dfourn/stripe-auditor
cd stripe-auditor/php
composer install
bin/stripe-auditor <path...> [options]
```

Requires PHP 8.1+. A single-file PHAR is attached to each
[release](https://github.com/dfourn/stripe-auditor/releases):

```bash
php stripe-auditor.phar <path...> [options]
```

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
bin/stripe-auditor fixtures/bad --threshold high
```

```
Stripe Integration Auditor: 20 finding(s) in 8 file(s)

 CRITICAL (3)
  fixtures/bad/secret-key.php:8:29  STRIPE002  Secret API key exposed
    Hardcoded live secret key literal (sk_live_***). Move it to an environment variable and roll the key.
    | $stripe = new StripeClient('sk_live_***');
    Fix: Never hardcode secret keys. Load from an environment variable / secret manager: getenv('STRIPE_SECRET_KEY').
    Docs: https://docs.stripe.com/keys#safe-keys

  fixtures/bad/webhook-no-verify.php:9:1  STRIPE001  Webhook signature not verified
    This file looks like a Stripe webhook handler but never calls \Stripe\Webhook::constructEvent
    and never reads the Stripe-Signature header. Events are not authenticated.
    Docs: https://docs.stripe.com/webhooks#verify-events

  ...

 HIGH (12)
  fixtures/bad/legacy-charge.php:12:11  STRIPE004  Missing idempotency key on create/mutating call
    Charge::create has no idempotency_key in its request options. A retry can duplicate this operation.
    Docs: https://docs.stripe.com/api/idempotent_requests

  ...

 MEDIUM (5)
  ...

Summary: 3 critical, 12 high, 5 medium
Threshold: high -> FAILED (15 finding(s) at or above high)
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

Full rationale and remediation for each rule lives in the
[shared rule catalog](../javascript/specs/02-rule-catalog.md).

Some rules match an unambiguous pattern (a hardcoded `sk_live_` literal, a
`Charge::create` call, a `new StripeClient` with no `stripe_version`). Others are
heuristics: the absence of something (a handler that never de-duplicates) can't
be proven statically and is inferred from signals. Heuristic rules ship at
conservative severities, and every rule is individually disableable.

### Suppressing a finding

Add a directive on the line above the code:

```php
// stripe-auditor-disable-next-line STRIPE006
$stripe = new StripeClient($key);
```

Or disable a rule project-wide with a config file:

```json
{
  "disable": ["STRIPE009"],
  "threshold": "high",
  "ignore": ["**/tests/**"]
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
      - uses: dfourn/stripe-auditor/php@v0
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

1. Walk the target path, collecting `.php`/`.phtml` files and skipping the usual
   noise (`vendor`, `node_modules`, `storage`, `cache`, and friends).
2. Parse each file once with [nikic/php-parser](https://github.com/nikic/PHP-Parser).
   If a file fails to parse, the raw source is kept so the lexical rules still run.
3. Run each enabled rule over a shared per-file context. Structural rules walk
   the AST; lexical rules match against the source. A rule that throws is caught
   and skipped, so one odd file never crashes the scan.
4. Sort findings by severity, render through the chosen reporter, and exit
   non-zero if anything reaches the threshold.

Architecture and design decisions: [shared architecture spec](../javascript/specs/01-architecture.md).

## What it is NOT

- **Not a general-purpose linter.** It only knows Stripe. Keep using
  PHPStan/Psalm/PHP_CodeSniffer for everything else.
- **Not an LLM tool.** Zero keys, zero network during a scan, fully
  deterministic — the same code always yields the same findings.
- **Not a correctness guarantee.** A clean run means "none of the known
  footguns matched," not "your integration is provably correct."

## Develop

```bash
composer install
vendor/bin/phpunit                                   # run the auditor against fixtures
bin/stripe-auditor ./fixtures/bad --threshold none   # try it locally

# Build the single-file distributable:
composer install --no-dev --optimize-autoloader
php -d phar.readonly=0 build/build-phar.php          # -> dist/stripe-auditor.phar
```

Issues and PRs that add a new real-world footgun, ideally with a fixture and a
docs link, are welcome.

## Author

Built by Daniel Patyński.

- GitHub: [github.com/dfourn](https://github.com/dfourn)
- LinkedIn: [linkedin.com/in/dpatynski](https://linkedin.com/in/dpatynski)
- Email: dpatynski@gmail.com

## License

MIT, see [LICENSE](../LICENSE).
