import type { Rule, RuleFinding } from "../types.js";
import { walk, lineOf, columnOf } from "../ast.js";
import type { TSESTree } from "@typescript-eslint/typescript-estree";

/**
 * STRIPE008: Money handled as a float / zero-decimal currency bug.
 * Two AST-level signals:
 *  (a) An `amount` property assigned a non-integer numeric literal (e.g. 9.99).
 *  (b) A `* 100` / `parseFloat` conversion used as an amount, which over-
 *      charges zero-decimal currencies (JPY, KRW) by 100x.
 */
export const stripe008: Rule = {
  id: "STRIPE008",
  title: "Money handled as float / zero-decimal currency bug",
  severity: "high",
  languages: ["js", "ts"],
  docs: "https://docs.stripe.com/currencies#zero-decimal",
  why: "Stripe amounts are integers in the smallest currency unit, cents for USD, but whole units for zero-decimal currencies like JPY/KRW. 9.99 is rejected; multiplying a JPY price by 100 overcharges 100x. Floats also cause rounding errors in money math.",
  remediation:
    "Keep money as integer minor units. Convert to Stripe amounts with a currency-aware helper that does NOT multiply zero-decimal currencies by 100. Never use floats for monetary values.",
  check(ctx): RuleFinding[] {
    if (!ctx.ast) return [];
    const findings: RuleFinding[] = [];

    walk(ctx.ast, (n) => {
      if (n.type !== "Property") return;
      const key = n.key;
      const isAmountKey =
        (key.type === "Identifier" &&
          (key.name === "amount" ||
            key.name === "unit_amount" ||
            key.name === "amount_total")) ||
        (key.type === "Literal" &&
          typeof key.value === "string" &&
          /amount/.test(key.value));
      if (!isAmountKey) return;

      const value = n.value;

      // (a) Non-integer numeric literal: amount: 9.99
      if (
        value.type === "Literal" &&
        typeof value.value === "number" &&
        !Number.isInteger(value.value)
      ) {
        findings.push({
          line: lineOf(n),
          column: columnOf(n),
          message: `'${propKeyName(n)}' is a non-integer (${value.value}). Stripe amounts must be integers in the smallest currency unit.`,
        });
        return;
      }

      // (b) A "* 100" conversion or parseFloat used directly as the amount.
      if (containsTimes100(value)) {
        findings.push({
          line: lineOf(n),
          column: columnOf(n),
          message: `'${propKeyName(n)}' multiplies by 100, which over-charges zero-decimal currencies (JPY, KRW) by 100x. Use a currency-aware conversion.`,
        });
        return;
      }
      if (containsParseFloat(value)) {
        findings.push({
          line: lineOf(n),
          column: columnOf(n),
          message: `'${propKeyName(n)}' is derived from parseFloat, introducing floating-point money. Keep amounts as integer minor units.`,
        });
      }
    });

    return findings;
  },
};

function propKeyName(p: TSESTree.Property): string {
  const k = p.key;
  if (k.type === "Identifier") return k.name;
  if (k.type === "Literal") return String(k.value);
  return "amount";
}

function containsTimes100(node: TSESTree.Node): boolean {
  let found = false;
  walk(node, (n) => {
    if (
      n.type === "BinaryExpression" &&
      n.operator === "*" &&
      ((n.right.type === "Literal" && n.right.value === 100) ||
        (n.left.type === "Literal" && n.left.value === 100))
    ) {
      found = true;
    }
  });
  return found;
}

function containsParseFloat(node: TSESTree.Node): boolean {
  let found = false;
  walk(node, (n) => {
    if (
      n.type === "CallExpression" &&
      n.callee.type === "Identifier" &&
      n.callee.name === "parseFloat"
    ) {
      found = true;
    }
  });
  return found;
}
