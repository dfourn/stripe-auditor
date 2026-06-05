import type { Rule, RuleFinding } from "../types.js";
import {
  looksLikeWebhookHandler,
  isStripeAssociated,
  verifiesSignature,
  readsSignatureHeader,
  firstHandlerLine,
} from "./webhook-shared.js";

/**
 * STRIPE001: Webhook signature not verified.
 * Fires when a file looks like a webhook handler but neither verifies the
 * signature nor reads the Stripe-Signature header.
 */
export const stripe001: Rule = {
  id: "STRIPE001",
  title: "Webhook signature not verified",
  severity: "critical",
  // Scan all files: an unverified webhook handler often has no SDK import at all.
  scanAllFiles: true,
  languages: ["js", "ts"],
  docs: "https://docs.stripe.com/webhooks#verify-events",
  why: "Without signature verification, anyone can POST a forged event to your endpoint and trigger fulfillment, credits, or account changes. The signature is the only proof an event actually came from Stripe.",
  remediation:
    "Verify every webhook: const event = stripe.webhooks.constructEvent(rawBody, req.headers['stripe-signature'], endpointSecret); Reject with HTTP 400 if it throws.",
  check(ctx): RuleFinding[] {
    if (!looksLikeWebhookHandler(ctx)) return [];
    if (!isStripeAssociated(ctx)) return []; // not Stripe (e.g. a GitHub webhook), not our concern
    if (verifiesSignature(ctx)) return [];
    if (readsSignatureHeader(ctx)) return []; // verifying manually, give benefit of doubt

    const line = firstHandlerLine(ctx);
    return [
      {
        line,
        column: 1,
        message:
          "This file looks like a Stripe webhook handler but never calls stripe.webhooks.constructEvent and never reads the stripe-signature header. Events are not authenticated.",
      },
    ];
  },
};
