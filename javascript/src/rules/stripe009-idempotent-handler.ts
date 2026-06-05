import type { Rule, RuleFinding } from "../types.js";
import {
  verifiesSignature,
  dedupesOnEventId,
  firstHandlerLine,
} from "./webhook-shared.js";

/**
 * STRIPE009: Webhook handler not idempotent.
 * Fires on a verified webhook handler that shows no event.id de-duplication.
 */
export const stripe009: Rule = {
  id: "STRIPE009",
  title: "Webhook handler not idempotent",
  severity: "medium",
  languages: ["js", "ts"],
  docs: "https://docs.stripe.com/webhooks#handle-duplicate-events",
  why: "Stripe guarantees at-least-once delivery and retries, and may send the same event more than once. A non-idempotent handler can fulfill an order twice, grant double credits, or send duplicate emails.",
  remediation:
    "De-duplicate on event.id: record processed event ids (DB/cache) and skip events you have already handled, ideally in the same transaction as the side effect.",
  check(ctx): RuleFinding[] {
    // Only meaningful for handlers that actually verify+process events.
    if (!verifiesSignature(ctx)) return [];
    if (dedupesOnEventId(ctx)) return [];

    return [
      {
        line: firstHandlerLine(ctx),
        column: 1,
        message:
          "This verified webhook handler processes events without de-duplicating on event.id. Stripe may deliver the same event more than once.",
      },
    ];
  },
};
