# Stripe Integration Auditor

Most Stripe production incidents I've seen (and read about, and helped clean up) aren't
exotic. They're the same handful of mistakes, shipped over and over: a webhook that nobody
verifies, a signature check quietly broken by a body parser, money rounded through a float,
a `create` call with no idempotency key that double-charges on a retry, a live secret key
sitting in source.

These are *known* mistakes. They're in the docs. And they still ship, because nothing
fails the build when they do. This project fixes that: a small, deterministic auditor that
encodes those footguns as rules and catches them on every PR, before they reach production.

There are three of them, because real teams don't all live in one language:

- **[`javascript/`](./javascript)**: audits JavaScript / TypeScript (Node SDK, Stripe.js,
  Express). Distributed via npm and a GitHub Action.
- **[`java/`](./java)**: audits Java (the Stripe Java SDK, Spring webhooks). Distributed as
  a runnable jar and a GitHub Action.
- **[`php/`](./php)**: audits PHP (the `stripe/stripe-php` SDK, Laravel/Symfony webhooks).
  Distributed as a single-file PHAR and a GitHub Action.

Same idea, same severities and exit codes, and nearly the same catalog. A couple of rules
differ by language (see the table below). You install only the one for your stack; they're
independent tools that happen to share a brain.

> **Why three languages?** Because that's where Stripe customers actually are. The integration
> surface is overwhelmingly TypeScript on the front end and Node/Java/PHP/Ruby/Python on the
> back. A tool that only knows one of them only catches a fraction of the problem.

## One catalog, three languages

Every rule maps to a real, documented Stripe footgun. Most apply identically across all
three languages; a few genuinely differ, and *understanding why they differ* is the
interesting part.

| ID | Footgun | JS / TS | Java | PHP | Notes |
|---|---|:---:|:---:|:---:|---|
| STRIPE001 | Webhook signature not verified | ✅ | ✅ | ✅ | |
| STRIPE002 | Secret API key exposed | ✅ | ✅ | ✅ | |
| STRIPE003 | Signature verified against parsed (not raw) body | ✅ | ✅ | ✅ | JS: `express.json()` ate the raw body. Java: `@RequestBody Event` instead of raw `String`. PHP: `json_encode($request->all())` instead of `php://input`. |
| STRIPE004 | Missing idempotency key on create | ✅ | ✅ | ✅ | |
| STRIPE005 | Legacy Charges API for a new payment | ✅ | ✅ | ✅ | |
| STRIPE006 | API version not pinned | ✅ | n/a | ✅ | **N/A in Java**: the Stripe Java SDK pins the API version per release. In Node and PHP it's a live per-client concern (`apiVersion` / `stripe_version`). |
| STRIPE007 | Unhandled SCA / PaymentIntent status | ✅ | ✅ | ✅ | |
| STRIPE008 | Money handled as a float | ✅ | ✅ | ✅ | |
| STRIPE009 | Webhook handler not idempotent | ✅ | roadmap | ✅ | |
| STRIPE010 | Stripe call error not handled | ✅ | ✅ | ✅ | Reframed in Java: the compiler forces you to handle checked `StripeException`, so the real bug is **swallowing** it. JS and PHP use unchecked exceptions, so there the footgun is the missing `try/catch`. |
| STRIPE011 | Possible raw card data (PCI) | ✅ | ✅ | ✅ | |

The differences aren't gaps. They're the rules being honest about each ecosystem. Pinning
the API version is a live concern in Node and PHP and a non-issue in Java. "Did you handle
the error?" is a real question in TypeScript and PHP and a *compiler-enforced* one in Java,
which moves the footgun from "forgot to try/catch" to "caught it and did nothing." Encoding
that faithfully is the whole point.

## What it is NOT

- **Not a general-purpose linter.** It only knows Stripe. Keep using ESLint / Checkstyle /
  PHPStan for everything else.
- **Not an LLM tool.** Zero API keys, zero network during a scan. Same code in, same findings
  out, so it is safe to gate a build on.
- **Not a correctness guarantee.** A clean run means "none of the known footguns matched,"
  not "your integration is provably correct."

## Repository layout

```
stripe-auditor/
  javascript/   # TypeScript auditor (see javascript/README.md)
  java/         # Java auditor (see java/README.md)
  php/          # PHP auditor (see php/README.md)
  examples/     # config, CI, and before/after usage examples
  .github/      # CI for all three, plus the example workflow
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
