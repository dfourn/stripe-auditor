import type { Rule, RuleFinding } from "../types.js";
import {
  findCalls,
  calleeToString,
  isInsideTry,
  lineOf,
  columnOf,
} from "../ast.js";
import type { TSESTree } from "@typescript-eslint/typescript-estree";

/**
 * STRIPE010: Stripe call without error handling.
 * An `await stripe.<resource>.<method>(...)` not inside a try block and not
 * chained with .catch(...).
 */
export const stripe010: Rule = {
  id: "STRIPE010",
  title: "Stripe call without error handling",
  severity: "medium",
  languages: ["js", "ts"],
  docs: "https://docs.stripe.com/error-handling",
  why: "Stripe calls fail in normal operation, card declines, rate limits, network errors, idempotency conflicts. An unhandled rejection turns a recoverable decline into a 500 (or crashes the process).",
  remediation:
    "Wrap Stripe calls in try/catch (or .catch) and handle err.type (StripeCardError vs StripeRateLimitError vs StripeInvalidRequestError, etc.) with appropriate responses and retries.",
  check(ctx): RuleFinding[] {
    if (!ctx.ast) return [];
    const findings: RuleFinding[] = [];

    for (const call of findCalls(ctx.ast)) {
      const callee = calleeToString(call.callee);
      if (!isStripeMethodCall(callee)) continue;

      // Follow any .then/.catch/.finally promise chain to its outermost call,
      // noting whether a rejection handler appears anywhere along it.
      const chain = analyzeChain(call);

      // A .catch(...) or .then(onFulfilled, onRejected) handles the rejection.
      if (chain.hasRejectionHandler) continue;

      // Only flag awaited chains (an un-awaited floating promise is a different
      // smell). The await wraps the OUTERMOST call, so test the chain top.
      if (!isAwaited(chain.top)) continue;

      if (isInsideTry(chain.top)) continue;

      findings.push({
        line: lineOf(call),
        column: columnOf(call),
        message: `${callee} is awaited without try/catch or .catch. A Stripe error (decline, rate limit, network) will reject unhandled.`,
      });
    }

    return findings;
  },
};

/** stripe.<resource>.<method>(...), a 3+ segment chain rooted at "stripe". */
function isStripeMethodCall(callee: string | null): boolean {
  if (!callee) return false;
  const parts = callee.split(".");
  if (parts.length < 3) return false;
  // The receiver must be rooted at a stripe client: `stripe.x.y(...)` or
  // `this.stripe.x.y(...)`. Requiring the root (not merely a segment named
  // "stripe" anywhere) avoids flagging unrelated chains like
  // `config.stripe.apiKey.trim()`.
  const root = parts[0]!.toLowerCase();
  if (root === "stripe") return true;
  return parts[0] === "this" && parts[1]?.toLowerCase() === "stripe";
}

function isAwaited(node: TSESTree.Node): boolean {
  const parent = (node as { parent?: TSESTree.Node }).parent;
  return parent?.type === "AwaitExpression";
}

interface ChainInfo {
  /** Outermost call in the .then/.catch/.finally chain (the create call if none). */
  top: TSESTree.CallExpression;
  /** A .catch(...) or .then(onFulfilled, onRejected) was found in the chain. */
  hasRejectionHandler: boolean;
}

/**
 * Walk up a promise chain rooted at `call`, e.g.
 * `stripe.x.create(...).then(a).catch(b)`, returning the outermost call and
 * whether any link handles rejection. A single-argument `.then(onFulfilled)`
 * does NOT handle rejection.
 */
function analyzeChain(call: TSESTree.CallExpression): ChainInfo {
  let top: TSESTree.CallExpression = call;
  let hasRejectionHandler = false;

  for (;;) {
    const member = (top as { parent?: TSESTree.Node }).parent;
    if (
      member?.type !== "MemberExpression" ||
      member.property.type !== "Identifier"
    ) {
      break;
    }
    const outer = (member as { parent?: TSESTree.Node }).parent;
    // The member must be the callee of a call: `<top>.then(...)`.
    if (outer?.type !== "CallExpression" || outer.callee !== member) break;

    const method = member.property.name;
    if (method === "catch") {
      hasRejectionHandler = true;
    } else if (method === "then") {
      if (outer.arguments.length >= 2) hasRejectionHandler = true;
    } else if (method !== "finally") {
      // Not a promise-chain method (e.g. .toString()); stop.
      break;
    }
    top = outer;
  }

  return { top, hasRejectionHandler };
}
