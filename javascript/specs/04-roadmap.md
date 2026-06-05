# 04: Roadmap

Status: **draft**

## Goal
Capture what is deliberately deferred past v0, in rough priority order, so the
v0 scope stays honest and the growth path is legible to a reviewer.

## Near-term (fast-follow)
- **Python coverage.** Implement the language seam for the `stripe` Python SDK:
  a Python parser producing a comparable `FileContext`, and Python variants of
  STRIPE001–011 (`stripe.Webhook.construct_event`, `stripe.PaymentIntent.create`,
  `idempotency_key=`, `api_version`, etc.). The engine and reporters are already
  language-agnostic; this is additive.
- **PR annotations.** Emit `::error file=...,line=...::` workflow commands so the
  Action can annotate PRs inline without a SARIF upload step.
- **Baseline / suppression file.** Grandfather existing findings so a team can
  adopt the tool on a legacy codebase and only gate on *new* issues.
- **More rules.** Candidates, all real footguns:
  - Webhook endpoint not returning 2xx fast / doing heavy work inline before
    acknowledging (Stripe retries on slow responses).
  - Listing without auto-pagination (`.list()` without `autoPagingEachItem`),
    silently processing only the first page.
  - Using `payment_intent.succeeded`/client-side success as fulfillment signal
    instead of the webhook (fulfill on `checkout.session.completed` /
    `payment_intent.succeeded` server-side).
  - Missing `expand` causing N+1 API calls; or over-expanding.
  - Currency/amount mismatch between PaymentIntent and Checkout.
  - Test vs live key/object mixing (`pk_test_` with `sk_live_`).
  - Not setting `stripe.setAppInfo` for platform/plugin attribution.

## Mid-term
- **Cross-file dataflow.** Resolve imports so rules can reason across files, e.g. raw-body middleware defined in one module and the webhook route in
  another (today STRIPE003 is file-local). Enables far fewer false negatives.
- **Autofix / codemods.** Safe, opt-in `--fix` for mechanical rules: add
  `apiVersion`, add an `idempotencyKey` scaffold, swap `express.json()` for a
  raw-body carve-out on the webhook route.
- **Config presets.** `--preset strict|recommended|minimal` bundling
  threshold + disabled-rule sets.
- **Editor integration.** An LSP/ESLint-plugin shim so findings show inline in
  the editor, not just CI.

## Longer-term / explicitly out of v0
- **LLM "deep mode" (opt-in).** A flag that, *only when the user supplies their
  own key*, sends flagged regions to a model for deeper review (e.g. confirming a
  heuristic, explaining a finding in context, drafting a fix). Strictly additive
  and off by default, the deterministic core never depends on it. Kept out of v0
  on purpose: the deterministic rules are the credibility, and v0 must run with
  zero keys and zero network. (Note: confidentiality, never route sensitive
  third-party code to an external model without explicit opt-in.)
- **Other SDKs.** Ruby, Go, PHP, .NET, Java Stripe SDKs via the same seam.
- **Framework awareness.** Next.js route handlers, Remix, Fastify, NestJS,
  Cloudflare Workers body-handling specifics.

## Non-goals (still)
- Becoming a general-purpose linter. Stay Stripe-specific; defer generic code
  quality to ESLint/TypeScript.
- Runtime/dynamic analysis or making live Stripe API calls during a scan.
