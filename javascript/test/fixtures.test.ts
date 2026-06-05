import { test } from "node:test";
import assert from "node:assert/strict";
import { fileURLToPath } from "node:url";
import { dirname, join } from "node:path";
import { audit } from "../src/engine.js";
import type { AuditResult } from "../src/types.js";

const __dirname = dirname(fileURLToPath(import.meta.url));
const fixturesRoot = join(__dirname, "..", "fixtures");
const badDir = join(fixturesRoot, "bad");
const goodDir = join(fixturesRoot, "good");

function scan(path: string): AuditResult {
  return audit([path], { threshold: "none" });
}

/** Rule ids present in a given fixture file. */
function ruleIdsFor(result: AuditResult, fileSubstr: string): Set<string> {
  return new Set(
    result.findings
      .filter((f) => f.relPath.includes(fileSubstr))
      .map((f) => f.ruleId)
  );
}

test("bad fixtures: expected rules fire", () => {
  const result = scan(badDir);

  const expectations: Record<string, string[]> = {
    "webhook-no-verify.js": ["STRIPE001"],
    "webhook-parsed-body.js": ["STRIPE003", "STRIPE009"],
    "secret-key.ts": ["STRIPE002", "STRIPE006"],
    "legacy-charge.ts": ["STRIPE005"],
    "no-api-version.ts": ["STRIPE006"],
    "sca-unhandled.ts": ["STRIPE007"],
    "money-float.ts": ["STRIPE008"],
    "pci-card-data.ts": ["STRIPE011"],
  };

  for (const [file, expected] of Object.entries(expectations)) {
    const fired = ruleIdsFor(result, file);
    for (const ruleId of expected) {
      assert.ok(
        fired.has(ruleId),
        `${file} should fire ${ruleId} (fired: ${[...fired].join(", ") || "none"})`
      );
    }
  }
});

test("bad fixtures: STRIPE004 missing-idempotency fires where expected", () => {
  const result = scan(badDir);
  // secret-key.ts customers.create, legacy-charge.ts charges.create,
  // sca-unhandled.ts paymentIntents.create all lack idempotencyKey.
  for (const file of ["secret-key.ts", "legacy-charge.ts", "sca-unhandled.ts"]) {
    assert.ok(
      ruleIdsFor(result, file).has("STRIPE004"),
      `${file} should fire STRIPE004`
    );
  }
});

test("bad fixtures: STRIPE010 missing-error-handling fires where expected", () => {
  const result = scan(badDir);
  for (const file of ["secret-key.ts", "legacy-charge.ts", "sca-unhandled.ts"]) {
    assert.ok(
      ruleIdsFor(result, file).has("STRIPE010"),
      `${file} should fire STRIPE010`
    );
  }
});

test("good fixtures: no findings at all", () => {
  const result = scan(goodDir);
  assert.equal(
    result.findings.length,
    0,
    `good fixtures should be clean, got:\n${result.findings
      .map((f) => `  ${f.relPath}:${f.line} ${f.ruleId} ${f.message}`)
      .join("\n")}`
  );
});

test("negative control: a non-Stripe webhook handler does not fire STRIPE001", () => {
  const result = scan(goodDir);
  assert.ok(
    !ruleIdsFor(result, "github-webhook.js").has("STRIPE001"),
    "a GitHub (non-Stripe) webhook handler must not be flagged"
  );
});

test("negative control: a generic { number, exp_year } object does not fire STRIPE011", () => {
  const result = scan(goodDir);
  assert.ok(
    !ruleIdsFor(result, "config-object.ts").has("STRIPE011"),
    "a non-card { number, exp_year } object must not be flagged as PCI card data"
  );
});

test("threshold gating: default high fails on critical/high, passes on medium-only", () => {
  const high = audit([join(badDir, "legacy-charge.ts")], { threshold: "high" });
  assert.equal(high.passed, false, "legacy-charge has high findings -> fail");

  const onlyMediumThreshold = audit([join(badDir, "legacy-charge.ts")], {
    threshold: "critical",
  });
  // legacy-charge has high (005/004) but no critical -> passes at critical threshold.
  assert.equal(
    onlyMediumThreshold.passed,
    true,
    "no critical findings -> passes at critical threshold"
  );
});

test("disable option removes a rule", () => {
  const withRule = audit([join(badDir, "no-api-version.ts")], {
    threshold: "none",
  });
  assert.ok(withRule.findings.some((f) => f.ruleId === "STRIPE006"));

  const without = audit([join(badDir, "no-api-version.ts")], {
    threshold: "none",
    disable: ["STRIPE006"],
  });
  assert.ok(!without.findings.some((f) => f.ruleId === "STRIPE006"));
});

test("STRIPE002 scans non-Stripe files too", () => {
  // A leaked key in a file that does not import the SDK must still fire.
  const result = scan(badDir);
  const secretFindings = result.findings.filter((f) => f.ruleId === "STRIPE002");
  assert.ok(secretFindings.length >= 1, "secret key should be detected");
  // The reported snippet must be redacted.
  for (const f of secretFindings) {
    assert.ok(
      !/sk_live_[A-Za-z0-9]{8,}/.test(f.snippet ?? ""),
      "snippet must not echo the full secret key"
    );
  }
});

test("summary counts match findings", () => {
  const result = scan(badDir);
  const recomputed =
    result.summary.critical +
    result.summary.high +
    result.summary.medium +
    result.summary.low +
    result.summary.info;
  assert.equal(recomputed, result.summary.total);
  assert.equal(result.summary.total, result.findings.length);
});
