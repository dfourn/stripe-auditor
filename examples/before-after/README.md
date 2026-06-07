# Before / after

A tiny, concrete look at one footgun in each language: an unverified Stripe
webhook (**STRIPE001**, critical) and its corrected version. The auditor's
bundled fixtures already contain matched bad/good pairs, so these examples point
at the real fixture files rather than duplicating code. The "before" snippet is
what trips the rule; the "after" snippet is what passes.

The webhook case is the canonical Stripe footgun: a handler that switches on
`event.type` but never verifies the `Stripe-Signature` header means anyone who
finds the URL can POST a forged `checkout.session.completed` and have an order
fulfilled for free.

---

## JavaScript / TypeScript

**Before** — [`javascript/fixtures/bad/webhook-no-verify.js`](../../javascript/fixtures/bad/webhook-no-verify.js):
reads `req.body` (already parsed by `express.json()`) and acts on `event.type`
with no `constructEvent` call.

```js
app.post("/stripe/webhook", express.json(), (req, res) => {
  const event = req.body;                 // trusts the body blindly
  switch (event.type) {
    case "checkout.session.completed":
      fulfillOrder(event.data.object);     // forgeable
      break;
  }
  res.json({ received: true });
});
```

**After** — [`javascript/fixtures/good/webhook.ts`](../../javascript/fixtures/good/webhook.ts):
uses `express.raw(...)`, reads the `stripe-signature` header, verifies with
`stripe.webhooks.constructEvent(...)`, de-dupes on `event.id`, and pins
`apiVersion`.

```ts
const sig = req.headers["stripe-signature"] as string;
const event = stripe.webhooks.constructEvent(
  req.body, sig, process.env.STRIPE_WEBHOOK_SECRET as string
);
```

Audit each:

```bash
node javascript/dist/cli.js javascript/fixtures/bad/webhook-no-verify.js --threshold none
node javascript/dist/cli.js javascript/fixtures/good/webhook.ts --threshold none
```

The "before" file reports **STRIPE001** (and exits `1` at the default `high`
threshold, since STRIPE001 is critical). The "after" file reports **no
findings** and exits `0`.

---

## Java

**Before** — [`java/src/test/resources/fixtures/bad/UnverifiedWebhook.java`](../../java/src/test/resources/fixtures/bad/UnverifiedWebhook.java):
a Spring `@PostMapping` that takes `@RequestBody String payload` and parses it
with `Event.GSON.fromJson(...)` — no signature check.

```java
@PostMapping("/webhooks/stripe")
public String handle(@RequestBody String payload) {
    Event event = Event.GSON.fromJson(payload, Event.class); // trusts the body blindly
    return "ok " + event.getType();
}
```

**After** — [`java/src/test/resources/fixtures/good/GoodWebhook.java`](../../java/src/test/resources/fixtures/good/GoodWebhook.java):
takes the raw `String` body plus the `Stripe-Signature` header and verifies with
`Webhook.constructEvent(...)`.

```java
@PostMapping("/webhooks/stripe")
public String handle(@RequestBody String payload,
                     @RequestHeader("Stripe-Signature") String sig) throws Exception {
    Event event = Webhook.constructEvent(payload, sig, SECRET);
    return "ok " + event.getType();
}
```

Audit each:

```bash
java -jar java/target/stripe-auditor-java.jar java/src/test/resources/fixtures/bad/UnverifiedWebhook.java --threshold none
java -jar java/target/stripe-auditor-java.jar java/src/test/resources/fixtures/good/GoodWebhook.java --threshold none
```

The "before" file reports **STRIPE001**; the "after" file reports **no
findings**.

---

## PHP

**Before** — [`php/fixtures/bad/webhook-no-verify.php`](../../php/fixtures/bad/webhook-no-verify.php):
reads the raw input but immediately `json_decode`s it and switches on
`$event->type` with no verification.

```php
$payload = file_get_contents('php://input');
$event = json_decode($payload);              // trusts the body blindly
switch ($event->type) {
    case 'checkout.session.completed':
        provision_access($event->data->object);  // forgeable
        break;
}
```

**After** — [`php/fixtures/good/webhook.php`](../../php/fixtures/good/webhook.php):
verifies the raw body against the `Stripe-Signature` header with
`Webhook::constructEvent(...)`, de-dupes on `$event->id`, and handles errors.

```php
$payload = @file_get_contents('php://input');
$sigHeader = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';
$event = Webhook::constructEvent($payload, $sigHeader, getenv('STRIPE_WEBHOOK_SECRET'));
```

Audit each:

```bash
php php/bin/stripe-auditor php/fixtures/bad/webhook-no-verify.php --threshold none
php php/bin/stripe-auditor php/fixtures/good/webhook.php --threshold none
```

The "before" file reports **STRIPE001**; the "after" file reports **no
findings**.

---

## See the whole bad set

Each `bad/` directory contains one fixture per footgun (secret key, parsed body,
missing idempotency key, legacy Charges API, float money, PCI card data, …). Run
the auditor against the directory to see the full catalog fire at once:

```bash
node javascript/dist/cli.js javascript/fixtures/bad --threshold none
java -jar java/target/stripe-auditor-java.jar java/src/test/resources/fixtures/bad --threshold none
php php/bin/stripe-auditor php/fixtures/bad --threshold none
```

The README for each implementation shows representative terminal output for
these runs ([JS](../../javascript/README.md#example),
[PHP](../../php/README.md#example)).
