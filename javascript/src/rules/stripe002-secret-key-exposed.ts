import type { Rule, RuleFinding } from "../types.js";

const SECRET_KEY = /\b(sk|rk)_(live|test)_[A-Za-z0-9]{8,}/;

/**
 * STRIPE002: Secret API key exposed.
 * Scans ALL files (a leaked key is dangerous regardless of imports).
 */
export const stripe002: Rule = {
  id: "STRIPE002",
  title: "Secret API key exposed",
  severity: "critical",
  scanAllFiles: true,
  languages: ["js", "ts"],
  docs: "https://docs.stripe.com/keys#safe-keys",
  why: "A leaked sk_live_ key grants full access to your Stripe account (refunds, customer data, charges). In a client bundle it ships to every visitor. Committed keys must be rotated.",
  remediation:
    "Never hardcode secret keys. Load from an environment variable / secret manager: new Stripe(process.env.STRIPE_SECRET_KEY). If a key was committed, roll it in the Stripe Dashboard immediately. Browser code may only use the publishable key (pk_...).",
  check(ctx): RuleFinding[] {
    const findings: RuleFinding[] = [];
    ctx.lines.forEach((line, idx) => {
      const m = SECRET_KEY.exec(line);
      if (!m) return;
      const kind = m[1] === "rk" ? "restricted" : "secret";
      const env = m[2];
      const inBrowser = ctx.importsBrowserSdk;
      const message = inBrowser
        ? `Hardcoded ${env} ${kind} key in a file that imports @stripe/stripe-js (browser code). Secret/restricted keys must never reach the client.`
        : `Hardcoded ${env} ${kind} key literal (${m[1]}_${m[2]}_...). Move it to an environment variable and roll the key.`;
      findings.push({
        line: idx + 1,
        column: (m.index ?? 0) + 1,
        message,
        // Do not echo the full key into the report.
        snippet: line.replace(SECRET_KEY, `${m[1]}_${m[2]}_***`).trim(),
      });
    });
    return findings;
  },
};
