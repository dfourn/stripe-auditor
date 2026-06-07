# Config-file example

A project-wide config lets you set the failing threshold, turn off rules you've
deliberately accepted, and exclude paths once, instead of passing flags on every
run. Point the auditor at it with `--config`.

The file is plain JSON. All three implementations read the same three keys.

## The schema

See [`stripe-auditor.json`](./stripe-auditor.json) in this folder:

```json
{
  "threshold": "high",
  "disable": ["STRIPE009"],
  "ignore": ["**/*.test.*", "**/tests/**", "**/generated/**"]
}
```

| Key | Type | Meaning |
|---|---|---|
| `threshold` | string | Minimum severity that fails the run: `critical` \| `high` \| `medium` \| `low` \| `info` \| `none`. Findings below it are still reported, just non-fatal. Equivalent to `--threshold`. Default `high`. |
| `disable` | string[] | Rule IDs to turn off entirely, e.g. `STRIPE009`. The rule no longer runs and never appears in output. Equivalent to repeated `--disable`. |
| `ignore` | string[] | Glob patterns for files/directories to skip. Equivalent to repeated `--ignore`. |

Why these defaults in the sample:

- `threshold: "high"` matches the tool's own default: critical and high findings
  fail the build; medium and below are advisory.
- `disable: ["STRIPE009"]` (webhook handler not idempotent) is a heuristic,
  medium-severity rule. Disabling it is a reasonable choice if you de-duplicate
  events in a layer the single-file analyzer can't see. It is also `n/a` in the
  Java implementation, which simply ignores an unknown/unsupported ID, so the
  same config is safe to share across stacks.
- `ignore` keeps test files and generated code out of the scan, where footgun
  patterns are often intentional or machine-emitted.

A `--disable` / `--ignore` / `--threshold` flag passed on the command line is
additive with (or overrides, for `threshold`) the config file.

## Run it

Against the bundled bad fixtures (use a relative `--config` path that points at
this folder, or copy the JSON into your own repo root):

```bash
# JavaScript / TypeScript
node javascript/dist/cli.js javascript/fixtures/bad \
  --config examples/config-file/stripe-auditor.json

# Java
java -jar java/target/stripe-auditor-java.jar java/src/test/resources/fixtures/bad \
  --config examples/config-file/stripe-auditor.json

# PHP
php php/bin/stripe-auditor php/fixtures/bad \
  --config examples/config-file/stripe-auditor.json
```

## What to expect

With `threshold: "high"`, the bad fixtures still surface their critical and high
findings (unverified webhooks, exposed secret keys, missing idempotency keys,
float money, etc.) and the run **fails** (exit code `1`) because those reach the
threshold. STRIPE009 findings are suppressed by `disable`. To see everything
including the suppressed/medium findings without failing, override on the CLI:

```bash
node javascript/dist/cli.js javascript/fixtures/bad \
  --config examples/config-file/stripe-auditor.json --threshold none
```

That reports all findings and exits `0`.

## In your own project

Drop `stripe-auditor.json` at your repo root and either run
`... --config stripe-auditor.json` locally or wire it through the GitHub Action's
`config` input (see [`../ci`](../ci)).
