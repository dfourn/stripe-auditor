import type { Rule, RuleFinding } from "../types.js";
import {
  verifiesSignature,
  appliesGlobalJsonParser,
  usesRawBody,
} from "./webhook-shared.js";

/**
 * STRIPE003: Webhook verified against the parsed (not raw) body.
 * Fires when a file verifies a webhook signature AND applies app-wide JSON
 * parsing without any raw-body carve-out, OR passes a re-serialized body
 * (JSON.stringify(req.body)) to constructEvent.
 */
export const stripe003: Rule = {
  id: "STRIPE003",
  title: "Webhook verified against parsed (not raw) body",
  severity: "critical",
  languages: ["js", "ts"],
  docs: "https://docs.stripe.com/webhooks#endpoint-instructions",
  why: "Signature verification hashes the exact raw request bytes. If JSON middleware already parsed and re-serialized the body, the bytes differ and constructEvent throws, verification fails for every legitimate event.",
  remediation:
    "Give the webhook route the raw body: app.post('/webhook', express.raw({type:'application/json'}), handler) and pass req.body (a Buffer) to constructEvent. Mount express.json() only on non-webhook routes.",
  check(ctx): RuleFinding[] {
    if (!verifiesSignature(ctx)) return [];
    const findings: RuleFinding[] = [];

    // Pattern A: re-serialized body passed to constructEvent.
    ctx.lines.forEach((line, idx) => {
      if (
        /constructEvent(Async)?\s*\(\s*JSON\s*\.\s*stringify/.test(line)
      ) {
        findings.push({
          line: idx + 1,
          column: 1,
          message:
            "constructEvent is called with JSON.stringify(...), a re-serialized body will not byte-match the signature. Pass the raw request body (Buffer).",
        });
      }
    });

    // Pattern B: global JSON parser, no raw carve-out anywhere in the file.
    if (appliesGlobalJsonParser(ctx) && !usesRawBody(ctx)) {
      const idx = ctx.lines.findIndex((l) =>
        /app\s*\.\s*use\s*\(\s*(express\s*\.\s*json|bodyParser\s*\.\s*json|json)\s*\(/.test(
          l
        )
      );
      findings.push({
        line: idx >= 0 ? idx + 1 : 1,
        column: 1,
        message:
          "express.json()/bodyParser.json() is applied app-wide with no raw-body carve-out for the webhook route. The parsed body breaks signature verification.",
      });
    }

    return findings;
  },
};
