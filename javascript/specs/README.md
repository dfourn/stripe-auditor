# Stripe Integration Auditor: Specs

Spec-driven development, mirroring the sibling `sekwoja/specs/` and
`ai-assistant/specs/` convention: we write and agree on **specs before code**.
The root `../README.md` is the user-facing brief; these docs turn it into
decisions.

## Process
1. Each spec states **Goal → Decisions → Open questions → Out of scope**.
2. Open questions get resolved explicitly (don't let them rot into assumptions).
3. Specs are numbered by dependency order, earlier ones constrain later ones.

## What it is, in one line
A deterministic, rule-based static analyzer (CLI + GitHub Action) that scans a
codebase for common **Stripe-integration footguns** and reports them with
severity, an explanation of why it matters, and a concrete remediation.

## Spec index
| # | Spec | Status |
|---|------|--------|
| 00 | [Vision](00-vision.md) | draft |
| 01 | [Architecture](01-architecture.md) | draft |
| 02 | [Rule catalog](02-rule-catalog.md) | draft |
| 03 | [Output & CI](03-output-and-ci.md) | draft |
| 04 | [Roadmap](04-roadmap.md) | draft |

## Status legend
`stub` → structure only · `draft` → fleshed out, needs review · `agreed` → locked
