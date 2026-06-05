# 02: Rule Catalog

Status: **draft**

## Goal
Define the full v0 rule catalog. This is the heart of the product. Every rule
must describe a **real** Stripe footgun with a **technically correct**
remediation and a canonical docs reference. Rules are ordered by severity.

## Severity model
| Severity | Meaning | Default in CI |
|---|---|---|
| `critical` | Can cause fraud, double-charge, money loss, or key compromise. | fails build |
| `high` | Likely to break payments or security under real conditions. | fails build (default threshold) |
| `medium` | Correctness/robustness risk; will bite eventually. | reported |
| `low` | Best-practice / hygiene. | reported |
| `info` | Informational signal. | reported |

Default CI threshold is `high` (findings at `high` and `critical` fail the
build). Configurable, see spec 03.

## Detection-confidence note
Rules marked **[heuristic]** are best-effort lexical/structural signals that can
have false positives or negatives (the absence of something is hard to prove
statically). They ship at a deliberately conservative severity and are
individually disableable. Rules marked **[precise]** match a concrete,
unambiguous pattern.

---

## STRIPE001: Webhook signature not verified
- **Severity:** critical · **[heuristic]**
- **Detects:** A file that looks like a Stripe webhook handler (references a
  Stripe webhook endpoint, reads `req.body`/a request body in a route, or
  references `event.type`/`type === "checkout.session..."`) but never calls
  `stripe.webhooks.constructEvent(...)` or `constructEventAsync(...)`, and never
  reads the `stripe-signature` header. We look for handler signals AND the
  absence of any verification call/header read in the same file.
- **Why it matters:** Without signature verification, *anyone* can POST a forged
  event to your endpoint and trigger fulfillment, credits, or account changes.
  The signature is the only thing that proves an event actually came from Stripe.
- **Remediation:** Verify every webhook:
  `const event = stripe.webhooks.constructEvent(rawBody, req.headers['stripe-signature'], endpointSecret);`
  Reject the request (HTTP 400) if it throws.
- **Docs:** https://docs.stripe.com/webhooks#verify-events

## STRIPE002: Secret API key exposed
- **Severity:** critical · **[precise]**
- **Detects:** A hardcoded live or test secret key literal in source, `sk_live_[A-Za-z0-9]+` or `sk_test_[A-Za-z0-9]+`, or a restricted key
  `rk_live_`/`rk_test_`. Also flags a secret key used in code that also imports
  `@stripe/stripe-js` (client-side bundle) as key-on-client confusion. Scans
  **all** files, not just Stripe-importing ones.
- **Why it matters:** A leaked `sk_live_` key grants full API access to your
  Stripe account, issuing refunds, reading customers, creating charges. Keys in
  a client bundle are shipped to every visitor. Committed keys must be rotated.
- **Remediation:** Never hardcode secret keys. Load from an environment variable
  / secret manager: `new Stripe(process.env.STRIPE_SECRET_KEY)`. If a key was
  committed, **roll it** in the Stripe Dashboard immediately. Browser code may
  only ever use the publishable key (`pk_...`).
- **Docs:** https://docs.stripe.com/keys#safe-keys

## STRIPE003: Webhook verified against the parsed (not raw) body
- **Severity:** critical · **[heuristic]**
- **Detects:** A file that calls `webhooks.constructEvent(...)` while also
  applying body-parsing middleware app-wide (`app.use(express.json())` /
  `bodyParser.json()`) without a `req.rawBody`/`raw`/`express.raw()` carve-out
  for the webhook route, OR passes an already-parsed object (e.g.
  `JSON.stringify(req.body)`, or `req.body` where `express.json()` is in effect)
  to `constructEvent`.
- **Why it matters:** Signature verification hashes the **exact raw bytes** of
  the request. If JSON middleware has already parsed and re-serialized the body,
  the bytes differ and `constructEvent` throws `No signatures found matching the
  expected signature`, verification fails for *every* legitimate event.
- **Remediation:** Give the webhook route the raw body. In Express:
  `app.post('/webhook', express.raw({type: 'application/json'}), handler)` and
  pass `req.body` (a Buffer) to `constructEvent`. Mount `express.json()` only on
  non-webhook routes, or after the webhook route.
- **Docs:** https://docs.stripe.com/webhooks#endpoint-instructions

## STRIPE004: Missing idempotency key on a create/mutating call
- **Severity:** high · **[precise]**
- **Detects:** Calls to mutating endpoints, `paymentIntents.create`, `charges.create`, `customers.create`,
  `subscriptions.create`, `refunds.create`, `transfers.create`,
  `payouts.create`, `checkout.sessions.create`, `setupIntents.create`,
  `invoices.create`, where the second argument (request options) is missing or
  lacks an `idempotencyKey` field.
- **Why it matters:** Network timeouts and client retries are routine. Without an
  idempotency key, a retried `paymentIntents.create`/`charges.create` creates a
  **second charge**, a double-charge incident. Idempotency keys make retries
  safe: Stripe returns the original result instead of repeating the operation.
- **Remediation:** Pass a stable idempotency key per logical operation:
  `stripe.paymentIntents.create(params, { idempotencyKey: orderId })`. Derive the
  key from your own request/order id so a retry reuses it.
- **Docs:** https://docs.stripe.com/api/idempotent_requests

## STRIPE005: Legacy Charges API used for a new payment
- **Severity:** high · **[precise]**
- **Detects:** Calls to `charges.create(...)` (or `stripe.charges.create`).
- **Why it matters:** The Charges API does **not** support Strong Customer
  Authentication (SCA / 3D Secure). In regulated regions (EEA/UK) SCA-required
  cards will be **declined**, and even elsewhere you lose dynamic authentication.
  Charges is effectively legacy for new card payments.
- **Remediation:** Use the **Payment Intents API**, which handles SCA/3DS and the
  full payment lifecycle: `stripe.paymentIntents.create({ amount, currency,
  automatic_payment_methods: { enabled: true } })`. Prefer Checkout / Payment
  Element on the client.
- **Docs:** https://docs.stripe.com/payments/payment-intents/migration/charges

## STRIPE006: No pinned Stripe API version
- **Severity:** high · **[precise]**
- **Detects:** `new Stripe(secret, ...)` constructed without an `apiVersion`
  option (no options object, or an options object lacking `apiVersion`).
- **Why it matters:** Without an explicit `apiVersion`, the SDK uses your Stripe
  **account's default** API version. If that default changes (e.g. an account
  upgrade), response shapes and behavior can change under your running code with
  no deploy, silent, hard-to-diagnose breakage. Pinning makes upgrades
  deliberate.
- **Remediation:** Pin the version explicitly:
  `new Stripe(process.env.STRIPE_SECRET_KEY, { apiVersion: '2024-06-20' })`
  (use a version you have tested against). Upgrade intentionally.
- **Docs:** https://docs.stripe.com/api/versioning

## STRIPE007: Unhandled SCA / PaymentIntent status
- **Severity:** high · **[heuristic]**
- **Detects:** Code that creates/confirms a PaymentIntent and then assumes
  success, i.e. uses the result without ever checking `.status` against
  `requires_action` / `requires_confirmation` / `requires_payment_method`. Signal:
  a `paymentIntents.create`/`.confirm` result is used (returned, marked paid)
  with no `status` comparison and no handling of `next_action`/`client_secret`
  for the action flow.
- **Why it matters:** A PaymentIntent is **not** necessarily `succeeded` after
  create/confirm. It can land in `requires_action` (3DS challenge needed). If you
  treat create-without-error as "paid," SCA cards never complete, customers are
  not charged, and orders are wrongly fulfilled.
- **Remediation:** Branch on `paymentIntent.status`. On `requires_action`
  (or `requires_confirmation`), return the `client_secret` to the client and let
  the SDK (`stripe.handleNextAction` / Payment Element) complete authentication;
  only treat `succeeded` as paid. Prefer `automatic_payment_methods`.
- **Docs:** https://docs.stripe.com/payments/paymentintents/lifecycle

## STRIPE008: Money handled as a float / zero-decimal currency bug
- **Severity:** high · **[heuristic]**
- **Detects:** Two patterns near an `amount`/amount-bearing field passed to a
  Stripe call: (a) a non-integer numeric literal used as an amount (e.g.
  `amount: 9.99`), or a `parseFloat(...)`/`* 100` conversion of a price; (b)
  `amount * 100` / `Math.round(price * 100)` with no awareness of zero-decimal
  currencies.
- **Why it matters:** Stripe amounts are in the **smallest currency unit** as an
  **integer**, cents for USD, but **whole units** for zero-decimal currencies
  like JPY and KRW. `9.99` is rejected/misread; multiplying a JPY price by 100
  overcharges **100x**. Floats also introduce rounding errors in money math.
- **Remediation:** Keep money as integer minor units everywhere. Convert to
  Stripe amounts with a currency-aware helper that does **not** multiply
  zero-decimal currencies by 100 (e.g. JPY 1000 -> amount `1000`, not `100000`).
  Never use floats for monetary values.
- **Docs:** https://docs.stripe.com/currencies#zero-decimal

## STRIPE009: Webhook handler not idempotent
- **Severity:** medium · **[heuristic]**
- **Detects:** A verified webhook handler (calls `constructEvent`) that processes
  events without any de-duplication keyed on `event.id`, no lookup/store of
  processed event ids, no "already processed" guard near the `switch
  (event.type)` / handling block.
- **Why it matters:** Stripe **guarantees at-least-once delivery** and will
  retry, and may occasionally send the same event more than once. A
  non-idempotent handler can fulfill an order twice, grant double credits, or
  send duplicate emails.
- **Remediation:** De-duplicate on `event.id`: record processed event ids
  (DB/cache) and skip an event you have already handled, ideally in the same
  transaction as the side effect.
- **Docs:** https://docs.stripe.com/webhooks#handle-duplicate-events

## STRIPE010: Stripe call without error handling
- **Severity:** medium · **[heuristic]**
- **Detects:** An `await stripe.<resource>.<method>(...)` call that is not inside
  a `try` block and is not chained with `.catch(...)`.
- **Why it matters:** Stripe calls fail in normal operation, card declines
  (`StripeCardError`), rate limits, network errors, idempotency conflicts. An
  unhandled rejection crashes the request (or the process), turning a recoverable
  decline into a 500 and a bad customer experience.
- **Remediation:** Wrap Stripe calls in `try/catch` (or `.catch`) and handle
  `err.type` (`StripeCardError` vs `StripeRateLimitError` vs
  `StripeInvalidRequestError`, etc.) with appropriate responses and retries.
- **Docs:** https://docs.stripe.com/error-handling

## STRIPE011: Possible raw card data handling (PCI)
- **Severity:** high · **[heuristic]**
- **Detects:** Source patterns suggesting raw PAN/CVC touch the server: object
  keys/variables like `cardNumber`, `card_number`, `pan`, `cvc`, `cvv`,
  `securityCode`, or passing a raw `{ number, exp_month, exp_year, cvc }` card
  object to a Stripe call; and logging of such fields.
- **Why it matters:** If raw card numbers/CVC ever touch your servers, you fall
  into the **most burdensome PCI DSS scope** (SAQ D) and risk leaking card data
  via logs. Stripe's entire client-side tokenization (Elements / Payment Element)
  exists so raw card data never reaches your backend.
- **Remediation:** Never send raw card numbers/CVC to your server or to the API
  from your server. Collect cards with **Stripe.js / Elements / Payment Element**
  on the client, which exchanges them for a token/PaymentMethod id; your server
  only ever sees `pm_...`/`tok_...`. Never log card fields.
- **Docs:** https://docs.stripe.com/security/guide#validating-pci-compliance

---

## Catalog summary
| ID | Title | Severity | Confidence |
|---|---|---|---|
| STRIPE001 | Webhook signature not verified | critical | heuristic |
| STRIPE002 | Secret API key exposed | critical | precise |
| STRIPE003 | Webhook verified against parsed (not raw) body | critical | heuristic |
| STRIPE004 | Missing idempotency key on create/mutating call | high | precise |
| STRIPE005 | Legacy Charges API for a new payment | high | precise |
| STRIPE006 | No pinned Stripe API version | high | precise |
| STRIPE007 | Unhandled SCA / PaymentIntent status | high | heuristic |
| STRIPE008 | Money as float / zero-decimal currency bug | high | heuristic |
| STRIPE009 | Webhook handler not idempotent | medium | heuristic |
| STRIPE010 | Stripe call without error handling | medium | heuristic |
| STRIPE011 | Possible raw card data handling (PCI) | high | heuristic |

## Decisions
- **Stable string IDs `STRIPENNN`**, never renumbered, they appear in JSON,
  SARIF, and disable directives, so they are a public contract.
- **Best-effort rules ship, but conservatively.** Absence is unprovable
  statically; we accept some false negatives to keep false positives low, mark
  them `[heuristic]`, and make each disableable.
- **STRIPE002 scans all files;** all others gate on `usesStripe`.

## Open questions
- Should STRIPE005 (Charges API) be `critical` rather than `high`? Kept at `high`:
  it is a strong recommendation, but a legacy integration using Charges is not
  *insecure*, just SCA-incompatible. (STRIPE001/002/003 are the criticals.)

## Out of scope (v0)
- Cross-file rules (raw-body middleware in a different file from the route).
- Rules requiring type information (e.g. proving a variable is a float).
