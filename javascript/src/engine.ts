import { readFileSync, readdirSync, statSync } from "node:fs";
import { join, relative, resolve, sep, extname, basename } from "node:path";
import type {
  AuditOptions,
  AuditResult,
  FileContext,
  Finding,
  ImportInfo,
  Language,
  Rule,
  RuleFinding,
  Severity,
} from "./types.js";
import { SEVERITY_ORDER } from "./types.js";
import { parseSource, linkParents, extractImports } from "./ast.js";
import { rules as allRules } from "./rules/index.js";

const SUPPORTED_EXT = new Set([
  ".js",
  ".jsx",
  ".ts",
  ".tsx",
  ".mjs",
  ".cjs",
  ".mts",
  ".cts",
]);

const TS_EXT = new Set([".ts", ".tsx", ".mts", ".cts"]);

const DEFAULT_IGNORE_DIRS = new Set([
  "node_modules",
  ".git",
  "dist",
  "build",
  "coverage",
  ".next",
  "out",
  ".turbo",
  ".cache",
]);

const DISABLE_DIRECTIVE = /stripe-auditor-disable-next-line\s+([A-Z0-9, ]+)/;

function languageFor(ext: string): Language {
  return TS_EXT.has(ext) ? "ts" : "js";
}

/** Recursively collect supported source files under a path. */
function collectFiles(target: string, ignore: string[]): string[] {
  const out: string[] = [];
  const stack: string[] = [resolve(target)];
  while (stack.length) {
    const current = stack.pop()!;
    let st;
    try {
      st = statSync(current);
    } catch {
      continue;
    }
    if (st.isDirectory()) {
      const name = basename(current);
      if (DEFAULT_IGNORE_DIRS.has(name)) continue;
      let entries: string[];
      try {
        entries = readdirSync(current);
      } catch {
        continue;
      }
      for (const entry of entries) {
        stack.push(join(current, entry));
      }
    } else if (st.isFile()) {
      if (SUPPORTED_EXT.has(extname(current)) && !isIgnored(current, ignore)) {
        out.push(current);
      }
    }
  }
  return out.sort();
}

/** Minimal glob match supporting **, * and literal segments. */
function isIgnored(absPath: string, patterns: string[]): boolean {
  if (patterns.length === 0) return false;
  const normalized = absPath.split(sep).join("/");
  return patterns.some((p) => globToRegExp(p).test(normalized));
}

function globToRegExp(glob: string): RegExp {
  let re = "";
  for (let i = 0; i < glob.length; i++) {
    const c = glob[i]!;
    if (c === "*") {
      if (glob[i + 1] === "*") {
        re += ".*";
        i++;
        if (glob[i + 1] === "/") i++;
      } else {
        re += "[^/]*";
      }
    } else if (c === "?") {
      re += "[^/]";
    } else if (".+^${}()|[]\\".includes(c)) {
      re += "\\" + c;
    } else {
      re += c;
    }
  }
  // Match anywhere in the path unless anchored.
  return new RegExp(re + "$");
}

/** Build a FileContext with memoized derived properties. */
function makeContext(
  path: string,
  root: string,
  source: string,
  language: Language
): FileContext {
  const ast = parseSource(source);
  if (ast) linkParents(ast);
  const lines = source.split("\n");
  const relPath = relative(root, path) || basename(path);

  let _imports: ImportInfo[] | undefined;
  let _usesStripe: boolean | undefined;
  let _hasClient: boolean | undefined;
  let _browser: boolean | undefined;

  const ctx: FileContext = {
    path,
    relPath: relPath.split(sep).join("/"),
    source,
    lines,
    language,
    ast,
    get imports() {
      if (_imports === undefined) {
        _imports = ast ? extractImports(ast) : importsFromText(source);
      }
      return _imports;
    },
    get importsBrowserSdk() {
      if (_browser === undefined) {
        _browser = this.imports.some((i) => i.source === "@stripe/stripe-js");
      }
      return _browser;
    },
    get hasStripeClient() {
      if (_hasClient === undefined) {
        _hasClient = /\bnew\s+Stripe\s*\(/.test(source);
      }
      return _hasClient;
    },
    get usesStripe() {
      if (_usesStripe === undefined) {
        const importsStripe = this.imports.some(
          (i) => i.source === "stripe" || i.source === "@stripe/stripe-js"
        );
        // Also catch `stripe.<resource>.<method>(` usage even without a
        // recognizable import (e.g. a client passed in / re-exported).
        const usesStripeCall =
          /\bstripe\.[a-zA-Z]+\.[a-zA-Z]+\s*\(/.test(source) ||
          /\bStripe\s*\(/.test(source);
        _usesStripe = importsStripe || this.hasStripeClient || usesStripeCall;
      }
      return _usesStripe;
    },
  };
  return ctx;
}

/** Fallback import extraction from raw text when the AST is unavailable. */
function importsFromText(source: string): ImportInfo[] {
  const out: ImportInfo[] = [];
  const importRe = /import\s+[^'"]*['"]([^'"]+)['"]/g;
  const requireRe = /require\s*\(\s*['"]([^'"]+)['"]\s*\)/g;
  let m: RegExpExecArray | null;
  while ((m = importRe.exec(source))) {
    out.push({ source: m[1]!, locals: [], kind: "import", line: 0 });
  }
  while ((m = requireRe.exec(source))) {
    out.push({ source: m[1]!, locals: [], kind: "require", line: 0 });
  }
  return out;
}

/** Lines that carry a disable directive for a given rule (the NEXT line). */
function disabledLines(lines: string[]): Map<number, Set<string>> {
  const map = new Map<number, Set<string>>();
  lines.forEach((line, idx) => {
    const m = DISABLE_DIRECTIVE.exec(line);
    if (m) {
      const ids = new Set(
        m[1]!
          .split(/[, ]+/)
          .map((s) => s.trim())
          .filter(Boolean)
      );
      // Applies to the following source line (1-based).
      map.set(idx + 2, ids);
    }
  });
  return map;
}

export interface EngineConfig extends AuditOptions {
  rules?: Rule[];
}

export function audit(
  targets: string[],
  options: EngineConfig = {}
): AuditResult {
  const root = resolve(options.cwd ?? process.cwd());
  const ignore = options.ignore ?? [];
  const disabled = new Set(options.disable ?? []);
  const threshold: Severity | "none" = options.threshold ?? "high";
  const activeRules = (options.rules ?? allRules).filter(
    (r) => !disabled.has(r.id)
  );

  // Resolve all files across all targets (dedupe).
  const fileSet = new Set<string>();
  for (const t of targets.length ? targets : ["."]) {
    const abs = resolve(root, t);
    let st;
    try {
      st = statSync(abs);
    } catch {
      continue;
    }
    if (st.isFile()) {
      if (SUPPORTED_EXT.has(extname(abs)) && !isIgnored(abs, ignore)) {
        fileSet.add(abs);
      }
    } else {
      for (const f of collectFiles(abs, ignore)) fileSet.add(f);
    }
  }
  const files = [...fileSet].sort();

  const findings: Finding[] = [];

  for (const file of files) {
    let source: string;
    try {
      source = readFileSync(file, "utf8");
    } catch {
      continue;
    }
    const lang = languageFor(extname(file));
    const ctx = makeContext(file, root, source, lang);
    const directives = disabledLines(ctx.lines);

    for (const rule of activeRules) {
      if (!rule.languages.includes(lang)) continue;
      if (!rule.scanAllFiles && !ctx.usesStripe) continue;

      let ruleFindings: RuleFinding[];
      try {
        ruleFindings = rule.check(ctx);
      } catch {
        // A rule must never crash the scan.
        continue;
      }
      for (const rf of ruleFindings) {
        const directive = directives.get(rf.line);
        if (directive && directive.has(rule.id)) continue;
        findings.push({
          ruleId: rule.id,
          title: rule.title,
          severity: rf.severity ?? rule.severity,
          message: rf.message,
          path: file,
          relPath: ctx.relPath,
          line: rf.line,
          column: rf.column,
          snippet: rf.snippet ?? ctx.lines[rf.line - 1]?.trim(),
          remediation: rule.remediation,
          docs: rule.docs,
        });
      }
    }
  }

  findings.sort((a, b) => {
    const sev = SEVERITY_ORDER[b.severity] - SEVERITY_ORDER[a.severity];
    if (sev !== 0) return sev;
    if (a.relPath !== b.relPath) return a.relPath < b.relPath ? -1 : 1;
    if (a.line !== b.line) return a.line - b.line;
    return a.ruleId < b.ruleId ? -1 : a.ruleId > b.ruleId ? 1 : 0;
  });

  const summary = {
    critical: 0,
    high: 0,
    medium: 0,
    low: 0,
    info: 0,
    total: findings.length,
  };
  for (const f of findings) summary[f.severity]++;

  const passed =
    threshold === "none"
      ? true
      : !findings.some(
          (f) => SEVERITY_ORDER[f.severity] >= SEVERITY_ORDER[threshold]
        );

  return {
    scannedFiles: files.length,
    findings,
    summary,
    threshold,
    passed,
  };
}
