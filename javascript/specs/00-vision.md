# 00: Vision

Status: **draft**

## Goal
Define what the **Stripe Integration Auditor** is, who it is for, and why it
matters, including its second job as a portfolio artifact for a **Stripe
Solutions Architect** application.

## The one-liner
`stripe-auditor` statically scans a JavaScript/TypeScript codebase for common
Stripe-integration mistakes ("footguns") and reports each with a severity, an
explanation of **why it matters**, and a **concrete remediation**, fast, free,
and with no API key.

## Who it is for
- **Engineers shipping Stripe integrations** who want a fast safety check before
  going live (and in CI on every PR).
- **Solutions Architects / DevRel / support** who review customer integrations
  and want a repeatable, credible checklist encoded as tooling.
- **The author**, as an application artifact: the rule catalog itself is the
  demonstration of Stripe domain expertise. Polished output and accurate
  remediations are the point, not an afterthought.

## Why it matters (the Stripe SA framing)
Most Stripe production incidents are not exotic, they are the same handful of
mistakes: webhooks whose signatures are never verified, signature checks that
fail because `express.json()` already ate the raw body, money handled as floats,
missing idempotency keys that double-charge on retry, secret keys committed to
source. A Solutions Architect's value is *knowing these cold and preventing them
systematically*. Encoding that knowledge as a deterministic linter is the most
credible possible demonstration of it.

## The stance: deterministic, not an LLM
The auditor is **rule-based static analysis**, no LLM, no API key, no network.
This is a deliberate product decision, not a limitation:
- **Fast & free**, runs in milliseconds in CI, costs nothing, leaks nothing.
- **Deterministic**, the same code always yields the same findings; no flaky
  model output, no prompt drift. Trustworthy enough to gate a build on.
- **Proves concrete expertise**, every rule is a precise, defensible statement
  about Stripe behavior with a docs citation. An LLM "deep mode" would hide the
  expertise behind a model. (It is on the roadmap, spec 04, explicitly out of v0.)

## What it is NOT
- **Not a general-purpose linter.** It only knows Stripe. ESLint/TypeScript
  already cover generic code quality; we do not duplicate them.
- **Not an LLM tool in v0.** No `ANTHROPIC_API_KEY`, no `OPENAI_API_KEY`, no
  network egress whatsoever during a scan.
- **Not a guarantee of correctness.** A clean run means "none of the known
  footguns matched," not "your integration is provably correct." Findings are
  high-signal heuristics; some rules are best-effort (clearly marked).
- **Not a runtime/dynamic analyzer.** It reads source files; it never executes
  the target code or calls the Stripe API.

## Decisions
- **TypeScript end-to-end, Node.** Distributable as an npm CLI (`stripe-auditor`)
  and a GitHub Action (`action.yml`).
- **JavaScript/TypeScript Stripe SDK coverage first**, the most common surface.
  Python is a roadmap stretch goal; the engine is designed language-pluggable.
- **The rule catalog is the heart of the product.** Breadth and accuracy of
  rules win over engine cleverness.

## Open questions
- How aggressive should best-effort heuristic rules (idempotency-of-handler,
  raw-card-data) be by default? Resolved in spec 02: they ship at lower severity
  and are individually disableable.

## Out of scope (v0)
- LLM "deep mode."
- Python / Ruby / Go / PHP SDK coverage (roadmap).
- Autofix / codemods (roadmap).
- Runtime/dynamic analysis or live Stripe API calls.
