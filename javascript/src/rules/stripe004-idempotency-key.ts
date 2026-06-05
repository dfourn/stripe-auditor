import type { Rule, RuleFinding } from "../types.js";
import {
  findCalls,
  calleeToString,
  matchMethodChain,
  getObjectProperty,
  lineOf,
  columnOf,
} from "../ast.js";

/** Mutating create-style calls that should carry an idempotency key. */
const MUTATING_CHAINS: string[][] = [
  ["paymentIntents", "create"],
  ["charges", "create"],
  ["customers", "create"],
  ["subscriptions", "create"],
  ["refunds", "create"],
  ["transfers", "create"],
  ["payouts", "create"],
  ["sessions", "create"], // checkout.sessions.create / billingPortal.sessions.create
  ["setupIntents", "create"],
  ["invoices", "create"],
];

/**
 * STRIPE004: Missing idempotency key on a create/mutating call.
 *
 * The Stripe SDK takes idempotencyKey in the request-options object, which is
 * the SECOND argument (params, options). We flag a create call whose options
 * argument is missing or lacks idempotencyKey.
 */
export const stripe004: Rule = {
  id: "STRIPE004",
  title: "Missing idempotency key on create/mutating call",
  severity: "high",
  languages: ["js", "ts"],
  docs: "https://docs.stripe.com/api/idempotent_requests",
  why: "Network timeouts and retries are routine. Without an idempotency key, a retried create call (e.g. paymentIntents.create) creates a second charge, a double-charge incident. Idempotency keys make retries safe by returning the original result.",
  remediation:
    "Pass a stable idempotency key per logical operation: stripe.paymentIntents.create(params, { idempotencyKey: orderId }). Derive the key from your own request/order id so a retry reuses it.",
  check(ctx): RuleFinding[] {
    if (!ctx.ast) return [];
    const findings: RuleFinding[] = [];
    for (const call of findCalls(ctx.ast)) {
      const callee = calleeToString(call.callee);
      const matched = MUTATING_CHAINS.find((chain) =>
        matchMethodChain(callee, chain)
      );
      if (!matched) continue;

      // The options object is the second argument.
      const optionsArg = call.arguments[1];
      const hasKey =
        optionsArg && getObjectProperty(optionsArg, "idempotencyKey") !== null;

      if (!hasKey) {
        const method = matched.join(".");
        findings.push({
          line: lineOf(call),
          column: columnOf(call),
          message: `${method} has no idempotencyKey in its request options. A retry can duplicate this operation.`,
        });
      }
    }
    return findings;
  },
};
