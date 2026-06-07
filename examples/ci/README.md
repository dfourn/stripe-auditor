# CI integration examples

Copy-paste GitHub Actions workflows that wire the auditor into a downstream
consumer's repository. Pick the file for your stack, drop it in
`.github/workflows/`, and adjust `path`.

| Stack | Workflow | Action ref |
|---|---|---|
| JavaScript / TypeScript | [`stripe-audit-javascript.yml`](./stripe-audit-javascript.yml) | `dfourn/stripe-auditor/javascript@v0` |
| Java | [`stripe-audit-java.yml`](./stripe-audit-java.yml) | `dfourn/stripe-auditor/java@v0` |
| PHP | [`stripe-audit-php.yml`](./stripe-audit-php.yml) | `dfourn/stripe-auditor/php@v0` |

The action builds/installs the auditor for you (Node, Maven, or Composer
respectively), runs the scan, and writes SARIF that the
`github/codeql-action/upload-sarif` step publishes to code scanning. The audit
job fails when any finding reaches `threshold`; `if: always()` ensures the SARIF
is still uploaded on a failing run so the findings show up on the PR.

## Action inputs

All three actions accept the same inputs:

| Input | Default | Description |
|---|---|---|
| `path` | `.` | Path to scan. |
| `threshold` | `high` | Minimum severity that fails the job: `critical` \| `high` \| `medium` \| `low` \| `info` \| `none`. |
| `format` | `sarif` | Output format: `terminal` \| `json` \| `sarif`. Use `sarif` for code scanning. |
| `output` | `stripe-auditor.sarif` | File to write the report to (the file the upload step consumes). |
| `config` | `""` | Optional JSON config file (see [`../config-file`](../config-file)). |

Outputs `findings-count` (total findings) and `passed` (`true` if nothing
reached the threshold) are also available on the step if you want to branch on
them.

## Notes

- These snippets are documentation templates for consumers; they reference the
  published action at `@v0`. They are not run inside this repository. For the
  in-repo CI that exercises the action against the bundled fixtures, see
  [`.github/workflows/example-usage.yml`](../../.github/workflows/example-usage.yml).
- If you run multiple language audits in one repo, give each upload step a
  distinct `category` (as the snippets do) so code scanning keeps the result
  sets separate.
- To audit without failing the build (e.g. while adopting the tool), set
  `threshold: none` and rely on the code-scanning surface for visibility.
