import type { Rule, RuleFinding } from "../types.js";
import { walk, getObjectProperty, lineOf, columnOf } from "../ast.js";

/**
 * STRIPE011: Possible raw card data handling (PCI).
 * Heuristic: object keys / identifiers suggesting raw PAN/CVC on the server,
 * or a raw card object ({ number, exp_month, exp_year, cvc }) passed to Stripe.
 */
export const stripe011: Rule = {
  id: "STRIPE011",
  title: "Possible raw card data handling (PCI)",
  severity: "high",
  languages: ["js", "ts"],
  docs: "https://docs.stripe.com/security/guide#validating-pci-compliance",
  why: "If raw card numbers/CVC touch your servers, you fall into the most burdensome PCI DSS scope (SAQ D) and risk leaking card data via logs. Stripe's client-side tokenization exists so raw card data never reaches your backend.",
  remediation:
    "Never send raw card numbers/CVC to your server or to the API from your server. Collect cards with Stripe.js / Elements / Payment Element on the client; your server only sees pm_.../tok_.... Never log card fields.",
  check(ctx): RuleFinding[] {
    // Gated on ctx.usesStripe by the engine (no scanAllFiles), so this only runs in Stripe code.
    if (!ctx.ast) return [];
    const findings: RuleFinding[] = [];
    const seenNames = new Set<string>(); // dedupe per identifier, not per line
    const seenObjectLines = new Set<number>(); // one finding per distinct card object

    walk(ctx.ast, (n) => {
      // (a) a raw card object. Require number + (cvc, or BOTH exp_month and exp_year) so a
      // generic { number, exp_year } config/pagination object does not trip the rule.
      if (n.type === "ObjectExpression") {
        const hasNumber = getObjectProperty(n, "number") !== null;
        const hasCvc =
          getObjectProperty(n, "cvc") !== null ||
          getObjectProperty(n, "cvv") !== null;
        const hasExpMonth = getObjectProperty(n, "exp_month") !== null;
        const hasExpYear = getObjectProperty(n, "exp_year") !== null;
        const line = lineOf(n);
        if (
          hasNumber &&
          (hasCvc || (hasExpMonth && hasExpYear)) &&
          !seenObjectLines.has(line)
        ) {
          seenObjectLines.add(line);
          findings.push({
            line,
            column: columnOf(n),
            message:
              "A raw card object (number + cvc/expiry) is constructed in server code. Raw card data must be tokenized client-side via Stripe.js, never assembled on the server.",
          });
        }
      }

      // (b) identifiers / property keys that name raw card fields, once per distinct name.
      if (n.type === "Identifier" && isRawCardName(n.name) && !seenNames.has(n.name)) {
        seenNames.add(n.name);
        findings.push({
          line: lineOf(n),
          column: columnOf(n),
          message: `Variable/field '${n.name}' suggests raw card data on the server. Collect cards client-side with Stripe.js and never store/log PAN or CVC.`,
        });
      }
    });

    return findings;
  },
};

const RAW_CARD_NAMES = new Set([
  "cardNumber",
  "card_number",
  "cardNo",
  "pan",
  "cvc",
  "cvv",
  "cvv2",
  "securityCode",
  "cardCvc",
]);

function isRawCardName(name: string): boolean {
  return RAW_CARD_NAMES.has(name);
}
