# 01: Architecture

Status: **draft**

## Goal
Define the CLI flow, the rule-engine design (what a rule is, how files are
scanned, AST vs regex, language pluggability), the output formats, and the
CI/exit-code behavior.

## Stack (locked)
- **TypeScript end-to-end**, compiled to ESM, run on Node 18+.
- **Parsing:** `@typescript-eslint/typescript-estree` for an ESTree-compatible
  AST of JS/TS (handles TS syntax and JSX without extra config). Rules that are
  more naturally expressed over text use robust regex against the source. Both
  are available to every rule, the engine does not force a choice.
- **CLI:** a thin `bin` entry that parses args (zero heavy deps; a tiny hand-
  rolled parser) and calls the library API.
- **No runtime dependency on the Stripe SDK**, we analyze code that *uses* it;
  we never import or call it.

## Repository layout
```
stripe-auditor/
  specs/                 these documents
  src/
    index.ts             library API: audit(paths, options) -> Result
    cli.ts               arg parsing + reporter selection + exit code
    engine.ts            walk files, parse once per file, run rules, collect findings
    types.ts             Rule, Finding, Severity, FileContext, AuditResult
    ast.ts               parse + small AST helpers (walk, callee matching)
    rules/
      index.ts           the rule registry (ordered by severity)
      <rule-id>.ts       one file per rule
    reporters/
      terminal.ts        pretty grouped report (ANSI, no deps)
      json.ts            machine-readable JSON
      sarif.ts           SARIF 2.1.0 for GitHub code scanning (stretch -> shipped)
  fixtures/
    bad/                 intentionally-vulnerable samples (rules MUST fire)
    good/                correct samples (rules MUST stay quiet)
  test/                  runs the auditor over fixtures, asserts findings
  action.yml             GitHub Action wrapper
  README.md              portfolio-quality usage + sample report
  package.json tsconfig.json
```

## What a rule is
A rule is a plain object implementing the `Rule` interface:

```ts
interface Rule {
  id: string;            // stable, e.g. "STRIPE001"
  title: string;
  severity: Severity;    // critical | high | medium | low | info
  docs: string;          // canonical Stripe docs URL
  why: string;           // one-paragraph "why it matters"
  remediation: string;   // concrete fix
  languages: Language[]; // ["js","ts"] for v0
  // Pure function: inspect one parsed file, return findings.
  check(ctx: FileContext): Finding[];
}
```

`FileContext` gives a rule everything it needs about one file, parsed once:
```ts
interface FileContext {
  path: string;          // absolute path
  relPath: string;       // path relative to scan root (for reports)
  source: string;        // raw text
  lines: string[];       // source split on \n (1-indexed access via line-1)
  language: Language;    // js | ts
  ast: Program | null;   // ESTree AST, or null if parse failed
  // Helpers (memoized per file):
  imports: ImportInfo[];        // resolved import/require records
  usesStripe: boolean;          // file imports/requires "stripe" or constructs a client
  hasStripeClient: boolean;     // `new Stripe(...)` present
}
```

A `Finding` carries the location and the human-facing payload:
```ts
interface Finding {
  ruleId: string;
  severity: Severity;
  message: string;       // specific to this occurrence
  path: string; relPath: string;
  line: number; column: number;
  snippet?: string;      // the offending source line, trimmed
}
```

## The scan flow (end to end)
```
stripe-auditor <path> [--format ...] [--threshold ...] [--config ...]
  1. Resolve target paths -> a list of files (walk dirs, honor ignores).
  2. Filter to supported extensions: .js .jsx .ts .tsx .mjs .cjs .mts .cts
  3. For each file: read source, parse ONCE to an ESTree AST (tolerant; on
     parse error keep source so regex rules still run, ast = null).
  4. Build FileContext (compute imports/usesStripe lazily, memoized).
  5. For each enabled rule whose language matches: rule.check(ctx) -> findings.
  6. Aggregate, sort (severity desc, then path, then line).
  7. Hand to the selected reporter; compute exit code from the threshold.
```

Files are read and parsed **once** and shared across all rules, rules are pure
and never re-parse. This keeps a full scan in the millisecond-to-low-second
range even on large trees.

### File walking & ignores
- Default ignores: `node_modules`, `.git`, `dist`, `build`, `coverage`,
  `.next`, `out`, and dotfolders. Overridable via `--ignore <glob>` (repeatable).
- Respects an explicit file argument (scan a single file) or a directory
  (recursive walk).

### Gating relevance: only scan Stripe code
Most rules are cheap, but to avoid noise we gate file-level rules on
`ctx.usesStripe` (file imports `stripe`, `@stripe/stripe-js`, or constructs a
client / references `stripe.*` calls). The hardcoded-secret-key rule is the
exception, it scans **every** file, since a leaked `sk_live_...` is dangerous
regardless of whether that file imports the SDK.

## AST vs regex: the policy
- **Prefer AST** when the rule reasons about call expressions, arguments, or
  structure: e.g. "`paymentIntents.create(...)` called with an options object
  that lacks an `idempotencyKey` field", or "`new Stripe(...)` whose second arg
  has no `apiVersion`". AST avoids false positives from comments/strings.
- **Use regex** when the signal is lexical and AST adds nothing: e.g. a
  hardcoded `sk_live_[A-Za-z0-9]+` literal, or scanning for `express.json()`
  applied app-wide. Regex rules still receive `ctx.source`/`ctx.lines`.
- A single rule may use both (find candidate call via AST, refine via text).

## Language pluggability
`Rule.languages` and `FileContext.language` are the seam. The engine maps a file
extension to a `Language` and a parser. Adding Python later means: a new
`Language` value, a Python parser producing a comparable AST/`FileContext`, and
rules tagged `["py"]`. JS/TS rules are untouched. v0 implements JS/TS fully and
ships the seam unused by other languages.

## Configuration
- `--config <file>` loads JSON: `{ "disable": ["STRIPE003"], "threshold":
  "high", "ignore": ["**/*.test.ts"] }`. CLI flags override config-file values.
- Per-rule disable also supported inline via a `// stripe-auditor-disable-next-line
  STRIPE004` comment on the line above a finding (engine drops findings whose
  line is immediately preceded by a matching directive).

## Decisions
- **`typescript-estree` over `ts-morph`**, lighter, gives a standard ESTree we
  can walk with a tiny visitor, and parses JS+TS+JSX uniformly. `ts-morph` is
  heavier than v0 needs.
- **Hand-rolled arg parser, hand-rolled AST walker, hand-rolled ANSI**, keeps
  the dependency surface tiny (only the parser), which matters for a tool people
  drop into CI and for auditability of a security-adjacent tool.
- **Parse once, rules are pure**, performance and testability.
- **SARIF promoted from stretch to shipped**, it is small given the JSON
  reporter and unlocks the GitHub "Security" tab, a strong portfolio signal.

## Open questions
- Cross-file reasoning (e.g. raw-body middleware defined in one file, route in
  another) is hard in a single-file-context model. v0 keeps rules file-local and
  uses in-file heuristics; cross-file dataflow is roadmap (spec 04).

## Out of scope (v0)
- Type-checking-based analysis (we parse, we do not type-check).
- Following imports across files / whole-program dataflow.
