import { test } from "node:test";
import assert from "node:assert/strict";
import { fileURLToPath } from "node:url";
import { dirname, join } from "node:path";
import { audit } from "../src/engine.js";
import { renderJson } from "../src/reporters/json.js";
import { renderSarif } from "../src/reporters/sarif.js";
import { renderTerminal } from "../src/reporters/terminal.js";

const __dirname = dirname(fileURLToPath(import.meta.url));
const badDir = join(__dirname, "..", "fixtures", "bad");

test("JSON reporter emits valid, stable-shaped JSON", () => {
  const result = audit([badDir], { threshold: "high" });
  const json = JSON.parse(renderJson(result));
  assert.equal(json.tool, "stripe-auditor");
  assert.equal(typeof json.version, "string");
  assert.equal(json.passed, false);
  assert.ok(Array.isArray(json.findings));
  assert.equal(json.findings.length, json.summary.total);
  const f = json.findings[0];
  for (const key of [
    "ruleId",
    "title",
    "severity",
    "message",
    "line",
    "column",
    "remediation",
    "docs",
  ]) {
    assert.ok(key in f, `finding should have '${key}'`);
  }
});

test("SARIF reporter emits SARIF 2.1.0 with rules and results", () => {
  const result = audit([badDir], { threshold: "high" });
  const sarif = JSON.parse(renderSarif(result));
  assert.equal(sarif.version, "2.1.0");
  const run = sarif.runs[0];
  assert.equal(run.tool.driver.name, "stripe-auditor");
  assert.ok(run.tool.driver.rules.length >= 11, "all rules declared");
  assert.equal(run.results.length, result.findings.length);
  const r = run.results[0];
  assert.ok(["error", "warning", "note"].includes(r.level));
  assert.ok(r.locations[0].physicalLocation.region.startLine >= 1);
});

test("terminal reporter renders without color and includes a verdict", () => {
  const result = audit([badDir], { threshold: "high" });
  const text = renderTerminal(result, { color: false });
  assert.match(text, /Stripe Integration Auditor/);
  assert.match(text, /STRIPE/);
  assert.match(text, /Threshold: high -> FAILED/);
  // No ANSI escape codes when color is off.
  assert.ok(!text.includes("\x1b["), "no ANSI codes when color disabled");
});

test("terminal reporter reports a clean run", () => {
  const goodDir = join(__dirname, "..", "fixtures", "good");
  const result = audit([goodDir], { threshold: "high" });
  const text = renderTerminal(result, { color: false });
  assert.match(text, /no findings/);
});
