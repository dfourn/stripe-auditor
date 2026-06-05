#!/usr/bin/env node
import { readFileSync, writeFileSync } from "node:fs";
import { audit, type EngineConfig } from "./engine.js";
import { renderTerminal } from "./reporters/terminal.js";
import { renderJson } from "./reporters/json.js";
import { renderSarif } from "./reporters/sarif.js";
import { VERSION } from "./version.js";
import type { Severity } from "./types.js";

type Format = "terminal" | "json" | "sarif";

interface CliArgs {
  paths: string[];
  format: Format;
  threshold: Severity | "none";
  thresholdSet: boolean;
  config?: string;
  ignore: string[];
  disable: string[];
  output?: string;
  color: boolean;
  help: boolean;
  version: boolean;
}

const VALID_SEVERITIES: ReadonlySet<string> = new Set([
  "critical",
  "high",
  "medium",
  "low",
  "info",
  "none",
]);

const USAGE = `stripe-auditor v${VERSION}
Deterministic static analysis for common Stripe-integration footguns.

Usage:
  stripe-auditor <path...> [options]

Arguments:
  <path...>            Files or directories to scan (default: ".")

Options:
  --format <fmt>       terminal | json | sarif        (default: terminal)
  --threshold <sev>    min severity that fails CI:
                       critical | high | medium | low | info | none
                                                        (default: high)
  --config <file>      JSON config file
  --ignore <glob>      Glob to ignore (repeatable)
  --disable <id>       Rule id to disable, e.g. STRIPE004 (repeatable)
  --output <file>      Write report to a file instead of stdout
  --no-color           Disable ANSI colors
  --version            Print version
  --help               Print this help

Exit codes:
  0  no findings at/above threshold   1  findings at/above threshold   2  usage error
`;

function parseArgs(argv: string[]): CliArgs {
  const args: CliArgs = {
    paths: [],
    format: "terminal",
    threshold: "high",
    thresholdSet: false,
    ignore: [],
    disable: [],
    color: process.stdout.isTTY === true && !process.env.NO_COLOR,
    help: false,
    version: false,
  };

  for (let i = 0; i < argv.length; i++) {
    const a = argv[i]!;
    switch (a) {
      case "--help":
      case "-h":
        args.help = true;
        break;
      case "--version":
      case "-v":
        args.version = true;
        break;
      case "--no-color":
        args.color = false;
        break;
      case "--format": {
        const v = argv[++i];
        if (v !== "terminal" && v !== "json" && v !== "sarif") {
          fail(`Invalid --format '${v}'. Use terminal | json | sarif.`);
        }
        args.format = v;
        break;
      }
      case "--threshold": {
        const v = argv[++i];
        if (!v || !VALID_SEVERITIES.has(v)) {
          fail(`Invalid --threshold '${v}'.`);
        }
        args.threshold = v as Severity | "none";
        args.thresholdSet = true;
        break;
      }
      case "--config":
        args.config = argv[++i];
        break;
      case "--ignore": {
        const v = argv[++i];
        if (v) args.ignore.push(v);
        break;
      }
      case "--disable": {
        const v = argv[++i];
        if (v) args.disable.push(v.toUpperCase());
        break;
      }
      case "--output":
        args.output = argv[++i];
        break;
      default:
        if (a.startsWith("--")) {
          fail(`Unknown option '${a}'.`);
        } else {
          args.paths.push(a);
        }
    }
  }

  if (args.paths.length === 0) args.paths.push(".");
  return args;
}

function fail(message: string): never {
  process.stderr.write(`stripe-auditor: ${message}\n`);
  process.exit(2);
}

interface ConfigFile {
  disable?: string[];
  threshold?: Severity | "none";
  ignore?: string[];
}

function loadConfig(path: string): ConfigFile {
  try {
    const raw = readFileSync(path, "utf8");
    return JSON.parse(raw) as ConfigFile;
  } catch (err) {
    fail(`Could not read config '${path}': ${(err as Error).message}`);
  }
}

function main(): void {
  const args = parseArgs(process.argv.slice(2));

  if (args.help) {
    process.stdout.write(USAGE);
    process.exit(0);
  }
  if (args.version) {
    process.stdout.write(`${VERSION}\n`);
    process.exit(0);
  }

  const config: ConfigFile = args.config ? loadConfig(args.config) : {};

  // CLI flags override config-file values.
  const options: EngineConfig = {
    threshold: args.thresholdSet
      ? args.threshold
      : config.threshold ?? "high",
    ignore: [...(config.ignore ?? []), ...args.ignore],
    disable: [...(config.disable ?? []), ...args.disable],
  };

  let result;
  try {
    result = audit(args.paths, options);
  } catch (err) {
    fail(`Scan failed: ${(err as Error).message}`);
  }

  let output: string;
  switch (args.format) {
    case "json":
      output = renderJson(result);
      break;
    case "sarif":
      output = renderSarif(result);
      break;
    default:
      output = renderTerminal(result, { color: args.color });
  }

  if (args.output) {
    writeFileSync(args.output, output + "\n", "utf8");
    // Always print a short terminal summary to stdout when writing to a file.
    if (args.format !== "terminal") {
      process.stdout.write(
        renderTerminal(result, { color: args.color }) + "\n"
      );
    }
  } else {
    process.stdout.write(output + "\n");
  }

  process.exit(result.passed ? 0 : 1);
}

main();
