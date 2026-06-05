import type { Rule, RuleFinding } from "../types.js";
import {
  findCalls,
  calleeToString,
  matchMethodChain,
  lineOf,
  columnOf,
} from "../ast.js";

/**
 * STRIPE007: Unhandled SCA / PaymentIntent status.
 * Heuristic: a paymentIntents.create/confirm call exists, but the file never
 * inspects a PaymentIntent .status (requires_action / requires_confirmation /
 * succeeded), implying the result is assumed successful.
 */
export const stripe007: Rule = {
  id: "STRIPE007",
  title: "Unhandled SCA / PaymentIntent status",
  severity: "high",
  languages: ["js", "ts"],
  docs: "https://docs.stripe.com/payments/paymentintents/lifecycle",
  why: "A PaymentIntent is not necessarily 'succeeded' after create/confirm; it can be 'requires_action' (3DS needed). Treating create-without-error as 'paid' means SCA cards never complete, customers are not charged, and orders are wrongly fulfilled.",
  remediation:
    "Branch on paymentIntent.status. On requires_action / requires_confirmation, return client_secret to the client and complete authentication (handleNextAction / Payment Element); only treat 'succeeded' as paid.",
  check(ctx): RuleFinding[] {
    if (!ctx.ast) return [];

    // Find create/confirm calls on paymentIntents.
    const calls = findCalls(ctx.ast).filter((call) => {
      const callee = calleeToString(call.callee);
      return (
        matchMethodChain(callee, ["paymentIntents", "create"]) ||
        matchMethodChain(callee, ["paymentIntents", "confirm"])
      );
    });
    if (calls.length === 0) return [];

    // If the file inspects status anywhere, assume the flow is handled.
    const handlesStatus =
      /\.\s*status\b/.test(ctx.source) &&
      /(requires_action|requires_confirmation|requires_payment_method|succeeded|next_action)/.test(
        ctx.source
      );
    if (handlesStatus) return [];

    const first = calls[0]!;
    return [
      {
        line: lineOf(first),
        column: columnOf(first),
        message:
          "PaymentIntent created/confirmed but the file never checks .status (e.g. requires_action). Success is assumed; SCA cards will not complete.",
      },
    ];
  },
};
