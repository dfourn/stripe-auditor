# Stripe Integration Auditor

Most Stripe production incidents I've seen (and read about, and helped clean up) aren't
exotic. They're the same handful of mistakes, shipped over and over: a webhook that nobody
verifies, a signature check quietly broken by a body parser, money rounded through a float,
a `create` call with no idempotency key that double-charges on a retry, a live secret key
sitting in source.

These are *known* mistakes. They're in the docs. And they still ship, because nothing
fails the build when they do. This project fixes that: a small, deterministic auditor that
encodes those footguns as rules and catches them on every PR, before they reach production.

There are two of them, because real teams don't all live in one language:

- **[`javascript/`](./javascript)**: audits JavaScript / TypeScript (Node SDK, Stripe.js,
  Express). Distributed via npm and a GitHub Action.
- **[`java/`](./java)**: audits Java (the Stripe Java SDK, Spring webhooks). Distributed as
  a runnable jar and a GitHub Action.

Same idea, same severities and exit codes, and nearly the same catalog. Two rules differ by
language (see the table below). You install only the one for your stack; they're independent
tools that happen to share a brain.

> **Why two languages?** Because that's where Stripe customers actually are. The integration
> surface is overwhelmingly TypeScript on the front end and Node/Java/Ruby/Python on the
> back. A tool that only knows one of them only catches half the problem.

## One catalog, two languages

Every rule maps to a real, documented Stripe footgun. Some apply identically in both
languages; a few genuinely differ, and *understanding why they differ* is the interesting
part.

| ID | Footgun | JS / TS | Java | Notes |
|---|---|:---:|:---:|---|
| STRIPE001 | Webhook signature not verified | ✅ | ✅ | |
| STRIPE002 | Secret API key exposed | ✅ | ✅ | |
| STRIPE003 | Signature verified against parsed (not raw) body | ✅ | ✅ | JS: `express.json()` ate the raw body. Java: `@RequestBody Event` instead of raw `String`. |
| STRIPE004 | Missing idempotency key on create | ✅ | ✅ | |
| STRIPE005 | Legacy Charges API for a new payment | ✅ | ✅ | |
| STRIPE006 | API version not pinned | ✅ | n/a | **N/A in Java**: the Stripe Java SDK pins the API version per release, so there's no per-call version to forget. |
| STRIPE007 | Unhandled SCA / PaymentIntent status | ✅ | ✅ | |
| STRIPE008 | Money handled as a float | ✅ | ✅ | |
| STRIPE009 | Webhook handler not idempotent | ✅ | roadmap | |
| STRIPE010 | Stripe call error not handled | ✅ | ✅ | Reframed in Java: the compiler already forces you to handle checked `StripeException`, so the real bug is **swallowing** it (empty catch / log-and-continue). |
| STRIPE011 | Possible raw card data (PCI) | ✅ | ✅ | |

The differences aren't gaps. They're the rules being honest about each ecosystem. Pinning
the API version is a live concern in Node and a non-issue in Java. "Did you handle the
error?" is a real question in TypeScript and a *compiler-enforced* one in Java, which moves
the footgun from "forgot to try/catch" to "caught it and did nothing." Encoding that
faithfully is the whole point.

## What it is NOT

- **Not a general-purpose linter.** It only knows Stripe. Keep using ESLint / Checkstyle for
  everything else.
- **Not an LLM tool.** Zero API keys, zero network during a scan. Same code in, same findings
  out, so it is safe to gate a build on.
- **Not a correctness guarantee.** A clean run means "none of the known footguns matched,"
  not "your integration is provably correct."

## Repository layout

```
stripe-auditor/
  javascript/   # TypeScript auditor (see javascript/README.md)
  java/         # Java auditor (see java/README.md)
  .github/      # CI for both, plus the example workflow
```

Each subproject has its own README with install, usage, the full rule catalog, and the
GitHub Action snippet.

## Author

Built by **Daniel Patyński**.

- GitHub: [github.com/dfourn](https://github.com/dfourn)
- LinkedIn: [linkedin.com/in/dpatynski](https://linkedin.com/in/dpatynski)
- Email: dpatynski@gmail.com

## License

MIT. See [LICENSE](./LICENSE).
