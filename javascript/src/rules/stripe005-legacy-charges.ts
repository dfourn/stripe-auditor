import type { Rule, RuleFinding } from "../types.js";
import { findCalls, calleeToString, matchMethodChain, lineOf, columnOf } from "../ast.js";

/**
 * STRIPE005: Legacy Charges API used for a new payment.
 */
export const stripe005: Rule = {
  id: "STRIPE005",
  title: "Legacy Charges API used for a new payment",
  severity: "high",
  languages: ["js", "ts"],
  docs: "https://docs.stripe.com/payments/payment-intents/migration/charges",
  why: "The Charges API does not support Strong Customer Authentication (SCA / 3D Secure). SCA-required cards (EEA/UK) are declined, and you lose dynamic authentication everywhere. Charges is legacy for new card payments.",
  remediation:
    "Use the Payment Intents API, which handles SCA/3DS and the full lifecycle: stripe.paymentIntents.create({ amount, currency, automatic_payment_methods: { enabled: true } }). Prefer Checkout / Payment Element on the client.",
  check(ctx): RuleFinding[] {
    if (!ctx.ast) return [];
    const findings: RuleFinding[] = [];
    for (const call of findCalls(ctx.ast)) {
      const callee = calleeToString(call.callee);
      if (matchMethodChain(callee, ["charges", "create"])) {
        findings.push({
          line: lineOf(call),
          column: columnOf(call),
          message:
            "charges.create uses the legacy Charges API, which does not support SCA / 3D Secure. Use paymentIntents.create instead.",
        });
      }
    }
    return findings;
  },
};
