import type { Rule, RuleFinding } from "../types.js";
import {
  walk,
  getObjectProperty,
  isObjectExpression,
  lineOf,
  columnOf,
} from "../ast.js";

/**
 * STRIPE006: No pinned Stripe API version.
 * Flags `new Stripe(secret, ...)` whose options object lacks apiVersion.
 */
export const stripe006: Rule = {
  id: "STRIPE006",
  title: "No pinned Stripe API version",
  severity: "high",
  languages: ["js", "ts"],
  docs: "https://docs.stripe.com/api/versioning",
  why: "Without an explicit apiVersion the SDK uses your account's default API version. If that default changes, response shapes and behavior can shift under running code with no deploy, silent, hard-to-diagnose breakage.",
  remediation:
    "Pin the version explicitly: new Stripe(process.env.STRIPE_SECRET_KEY, { apiVersion: '2024-06-20' }) (use a version you have tested). Upgrade intentionally.",
  check(ctx): RuleFinding[] {
    if (!ctx.ast) return [];
    const findings: RuleFinding[] = [];
    walk(ctx.ast, (n) => {
      if (n.type !== "NewExpression") return;
      const callee = n.callee;
      if (callee.type !== "Identifier" || callee.name !== "Stripe") return;
      const optionsArg = n.arguments[1];
      const hasApiVersion =
        !!optionsArg &&
        isObjectExpression(optionsArg) &&
        getObjectProperty(optionsArg, "apiVersion") !== null;
      if (!hasApiVersion) {
        findings.push({
          line: lineOf(n),
          column: columnOf(n),
          message:
            "new Stripe(...) does not pin an apiVersion. The SDK will follow the account default, which can change silently.",
        });
      }
    });
    return findings;
  },
};
