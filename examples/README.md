# Examples

Working, copy-pasteable examples for the Stripe Integration Auditor. Everything
here runs against the auditor's own bundled fixtures, so you can reproduce each
command without writing any code of your own first.

The auditor ships three sibling implementations, one per stack:
[`javascript/`](../javascript) (JS/TS), [`java/`](../java), and
[`php/`](../php). They share a rule catalog (STRIPE001–STRIPE011), the same
severities and exit codes, and the same `--format` / `--threshold` / `--config`
/ `--ignore` / `--disable` flags. These examples cover all three.

## What's in here

| Example | What it shows |
|---|---|
| [`config-file/`](./config-file) | A documented `stripe-auditor.json` config (the real `disable` / `threshold` / `ignore` schema) and the exact command to run it in each language. |
| [`ci/`](./ci) | Ready-to-copy GitHub Actions workflow snippets for downstream consumers, one per language, including the SARIF upload to code scanning. |
| [`before-after/`](./before-after) | Tiny footgun-vs-fixed snippets per language, the command to audit them, and the findings to expect. |
| [`run-all.sh`](./run-all.sh) | A shell script that runs all three auditors against the bundled fixtures, so "working" is demonstrable in one command. |

## Prerequisites

Each language's auditor must be built/installed before you can run it. From the
repo root:

```bash
# JavaScript / TypeScript
cd javascript && npm install && npm run build      # produces dist/cli.js

# Java
cd java && mvn -B -DskipTests package              # produces target/stripe-auditor-java.jar

# PHP
cd php && composer install                         # populates vendor/, enables bin/stripe-auditor
```

The canonical invocations are:

| Language | Command |
|---|---|
| JS / TS | `node javascript/dist/cli.js <path...> [options]` |
| Java | `java -jar java/target/stripe-auditor-java.jar <path...> [options]` |
| PHP | `php php/bin/stripe-auditor <path...> [options]` |

Exit codes are identical across all three: `0` clean, `1` findings at or above
the threshold (CI fails), `2` usage error.

## Quick start

Run the JS auditor against its intentionally-bad fixtures with a non-failing
threshold so you can see every finding without the process exiting non-zero:

```bash
node javascript/dist/cli.js javascript/fixtures/bad --threshold none
```

Swap in `java -jar java/target/stripe-auditor-java.jar java/src/test/resources/fixtures/bad`
or `php php/bin/stripe-auditor php/fixtures/bad` for the other two stacks. To do
all three at once, run [`run-all.sh`](./run-all.sh) from the repo root:

```bash
bash examples/run-all.sh        # scans the bad fixtures (threshold=none)
bash examples/run-all.sh good   # scans the clean fixtures
```

It resolves paths relative to itself, skips any implementation that isn't built
yet (with a note), and never exits non-zero, so it's safe to run as a demo.

## Notes on the fixtures

The auditor bundles `bad/` (intentionally footgun-laden) and `good/` (clean)
fixtures with each implementation. The examples here reference those rather than
inventing new code, so you can always compare a flagged file to its corrected
sibling:

| Language | Bad fixtures | Good fixtures |
|---|---|---|
| JS / TS | `javascript/fixtures/bad` | `javascript/fixtures/good` |
| Java | `java/src/test/resources/fixtures/bad` | `java/src/test/resources/fixtures/good` |
| PHP | `php/fixtures/bad` | `php/fixtures/good` |

## License

MIT, see [../LICENSE](../LICENSE). Built by Daniel Patyński.
