import type { TSESTree } from "@typescript-eslint/typescript-estree";

export type Severity = "critical" | "high" | "medium" | "low" | "info";

export const SEVERITY_ORDER: Record<Severity, number> = {
  critical: 5,
  high: 4,
  medium: 3,
  low: 2,
  info: 1,
};

export type Language = "js" | "ts";

export interface ImportInfo {
  /** Module specifier, e.g. "stripe" or "@stripe/stripe-js". */
  source: string;
  /** Local binding names introduced (default + named + namespace). */
  locals: string[];
  /** import statement vs require() call. */
  kind: "import" | "require";
  line: number;
}

/**
 * Everything a rule needs about a single file, parsed once and shared.
 * Derived properties are computed lazily and memoized.
 */
export interface FileContext {
  /** Absolute path. */
  path: string;
  /** Path relative to the scan root, for reports. */
  relPath: string;
  /** Raw source text. */
  source: string;
  /** Source split on \n; line N is lines[N - 1]. */
  lines: string[];
  language: Language;
  /** ESTree AST, or null if the file failed to parse. */
  ast: TSESTree.Program | null;

  /** Resolved import/require records. */
  readonly imports: ImportInfo[];
  /** True if the file imports a Stripe SDK or references a stripe client. */
  readonly usesStripe: boolean;
  /** True if the file constructs `new Stripe(...)`. */
  readonly hasStripeClient: boolean;
  /** True if the file imports the browser SDK "@stripe/stripe-js". */
  readonly importsBrowserSdk: boolean;
}

export interface Finding {
  ruleId: string;
  title: string;
  severity: Severity;
  message: string;
  path: string;
  relPath: string;
  line: number;
  column: number;
  snippet?: string;
  remediation: string;
  docs: string;
}

export interface Rule {
  id: string;
  title: string;
  severity: Severity;
  /** Canonical Stripe docs URL. */
  docs: string;
  /** One-paragraph "why it matters". */
  why: string;
  /** Concrete remediation guidance. */
  remediation: string;
  languages: Language[];
  /**
   * If true, the rule runs on every file regardless of usesStripe.
   * Default (false) gates the rule on ctx.usesStripe.
   */
  scanAllFiles?: boolean;
  /** Pure: inspect one parsed file, return findings. */
  check(ctx: FileContext): RuleFinding[];
}

/**
 * What a rule returns: location + message. The engine enriches it with the
 * rule's static fields (title, severity, remediation, docs) into a Finding.
 */
export interface RuleFinding {
  line: number;
  column: number;
  message: string;
  snippet?: string;
  /** Override the rule's default severity for this specific finding. */
  severity?: Severity;
}

export interface AuditOptions {
  threshold?: Severity | "none";
  ignore?: string[];
  disable?: string[];
  cwd?: string;
}

export interface AuditResult {
  scannedFiles: number;
  findings: Finding[];
  summary: Record<Severity, number> & { total: number };
  threshold: Severity | "none";
  passed: boolean;
}
