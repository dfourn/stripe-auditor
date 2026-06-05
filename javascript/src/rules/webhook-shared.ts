import type { FileContext } from "../types.js";

/**
 * Shared heuristics for the webhook rules (STRIPE001, STRIPE003, STRIPE009).
 * All file-local; cross-file dataflow is out of scope for v0.
 */

/** Does this file call stripe.webhooks.constructEvent / constructEventAsync? */
export function verifiesSignature(ctx: FileContext): boolean {
  return /\.webhooks\s*\.\s*constructEvent(Async)?\s*\(/.test(ctx.source);
}

/** Does the file read the Stripe-Signature header? */
export function readsSignatureHeader(ctx: FileContext): boolean {
  return /stripe-signature|Stripe-Signature/.test(ctx.source);
}

/**
 * Heuristic: does this file look like a Stripe webhook handler?
 *
 * To stay high-signal (this rule scans every file), we require either a
 * STRONG Stripe-webhook signal on its own, or the generic event.type pattern
 * combined with an HTTP-handler context. This avoids firing on unrelated DOM
 * `event.type` code.
 */
export function looksLikeWebhookHandler(ctx: FileContext): boolean {
  const s = ctx.source;

  // Strong, Stripe-specific signals, any one is enough on its own.
  const strongStripe = [
    /constructEvent/,
    /Stripe-Signature|stripe-signature/,
    /['"`](payment_intent|checkout\.session|invoice|charge|customer|subscription|setup_intent|payout)\.[a-z_.]+['"`]/,
  ];
  if (strongStripe.some((re) => re.test(s))) return true;

  // Weaker signals (a "webhook" route string, or a generic event.type) only count inside an
  // HTTP-handler context. The "webhook" match is anchored to a single quoted string (no newline)
  // so it does not span unrelated lines or trip on the word in a comment elsewhere in the file.
  const httpContext =
    /\b(req|request|res|response)\b/.test(s) &&
    /\.(post|put|patch|use)\s*\(|res\s*\.\s*(json|send|status)|@PostMapping|RequestMapping/.test(
      s
    );
  if (!httpContext) return false;

  const webhookRoute = /['"`][^'"`\n]*webhook[^'"`\n]*['"`]/i.test(s);
  const eventType = /\bevent\s*\.\s*type\b/.test(s);
  return webhookRoute || eventType;
}

/**
 * Is this file actually associated with Stripe? Guards the webhook rules from firing on
 * unrelated webhook handlers (e.g. a GitHub webhook), which was a false-positive source.
 */
export function isStripeAssociated(ctx: FileContext): boolean {
  const s = ctx.source;
  return (
    ctx.usesStripe ||
    verifiesSignature(ctx) ||
    /Stripe-Signature|stripe-signature/.test(s) ||
    // a quoted route/string with "stripe" as a whole word (e.g. "/stripe/webhook"), not a
    // comment, and not substrings like "striped-table" / "pinstripe"
    /['"`][^'"`\n]*\bstripe\b[^'"`\n]*['"`]/i.test(s) ||
    /['"`](payment_intent|checkout\.session|invoice|charge|customer|subscription|setup_intent|payout)\.[a-z_.]+['"`]/.test(
      s
    )
  );
}

/**
 * Heuristic: does the file de-duplicate webhook events on event.id?
 * Signals: any reference to event.id near a store/lookup, or a generic
 * "already processed / seen / duplicate / idempot" marker around handling.
 */
export function dedupesOnEventId(ctx: FileContext): boolean {
  const s = ctx.source;
  const usesEventId = /\bevent\s*\.\s*id\b/.test(s);
  const dedupeMarker =
    /already[_\s]?(processed|handled|seen)|isDuplicate|duplicate|processedEvents|seenEvents|idempoten|hasProcessed|wasProcessed/i.test(
      s
    );
  // Strong signal: event.id is used together with a dedupe marker.
  if (usesEventId && dedupeMarker) return true;
  // Weaker: event.id is stored/queried (find/insert/get/set/exists) nearby.
  if (
    usesEventId &&
    /(findOne|findUnique|insert|create|get|set|exists|has|save|upsert|SELECT|INSERT)/.test(
      s
    )
  ) {
    return true;
  }
  return false;
}

/**
 * Heuristic: is JSON body-parsing middleware applied app-wide in this file?
 * (express.json() / bodyParser.json() via app.use, without a raw carve-out.)
 */
export function appliesGlobalJsonParser(ctx: FileContext): boolean {
  const s = ctx.source;
  const globalJson =
    /app\s*\.\s*use\s*\(\s*(express\s*\.\s*json|bodyParser\s*\.\s*json|json)\s*\(/.test(
      s
    );
  return globalJson;
}

/** Does the file use a raw-body carve-out for the webhook route? */
export function usesRawBody(ctx: FileContext): boolean {
  const s = ctx.source;
  return (
    /express\s*\.\s*raw\s*\(/.test(s) ||
    /bodyParser\s*\.\s*raw\s*\(/.test(s) ||
    /\.\s*rawBody\b/.test(s) ||
    /req\s*\.\s*rawBody\b/.test(s) ||
    /verify\s*:/.test(s) // express.json({ verify }) capturing the raw buffer
  );
}

/** The line number of the first webhook-handler signal, for reporting. */
export function firstHandlerLine(ctx: FileContext): number {
  const patterns = [
    /switch\s*\(\s*event\s*\.\s*type\s*\)/,
    /\bevent\s*\.\s*type\b/,
    /['"`][^'"`]*webhook[^'"`]*['"`]/i,
    /['"`](payment_intent|checkout\.session|invoice|charge|customer|subscription|setup_intent|payout)\.[a-z_.]+['"`]/,
    /constructEvent/,
  ];
  for (let i = 0; i < ctx.lines.length; i++) {
    const line = ctx.lines[i]!;
    if (patterns.some((re) => re.test(line))) return i + 1;
  }
  return 1;
}
