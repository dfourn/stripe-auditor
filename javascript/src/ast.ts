import { parse, TSESTree } from "@typescript-eslint/typescript-estree";
import type { ImportInfo } from "./types.js";

export type Node = TSESTree.Node;

/**
 * Parse JS/TS/JSX source to an ESTree-compatible AST. Tolerant: returns null on
 * parse error so regex-based rules can still run against the raw source.
 */
export function parseSource(source: string): TSESTree.Program | null {
  try {
    return parse(source, {
      jsx: true,
      loc: true,
      range: true,
      // Be permissive: we are analyzing arbitrary code we did not write.
      errorOnUnknownASTType: false,
      allowInvalidAST: true,
      suppressDeprecatedPropertyWarnings: true,
    });
  } catch {
    return null;
  }
}

/** Depth-first walk over every node in the tree. */
export function walk(node: Node | null, visit: (n: Node) => void): void {
  if (!node || typeof node !== "object") return;
  visit(node);
  for (const key of Object.keys(node)) {
    if (key === "parent" || key === "loc" || key === "range") continue;
    const value = (node as unknown as Record<string, unknown>)[key];
    if (Array.isArray(value)) {
      for (const child of value) {
        if (isNode(child)) walk(child as Node, visit);
      }
    } else if (isNode(value)) {
      walk(value as Node, visit);
    }
  }
}

function isNode(value: unknown): value is Node {
  return (
    typeof value === "object" &&
    value !== null &&
    typeof (value as { type?: unknown }).type === "string"
  );
}

/** Collect all CallExpression nodes. */
export function findCalls(ast: TSESTree.Program): TSESTree.CallExpression[] {
  const out: TSESTree.CallExpression[] = [];
  walk(ast, (n) => {
    if (n.type === "CallExpression") out.push(n);
  });
  return out;
}

/**
 * Render a (possibly nested) member-expression callee to a dotted string, e.g.
 * `stripe.paymentIntents.create` or `this.stripe.charges.create`. Computed and
 * non-identifier members render as "?". Returns null for non-member callees.
 */
export function calleeToString(node: TSESTree.Node): string | null {
  if (node.type === "Identifier") return node.name;
  if (node.type === "ThisExpression") return "this";
  if (node.type === "MemberExpression") {
    const objectStr = calleeToString(node.object);
    let propStr: string;
    if (node.computed) {
      propStr = "?";
    } else if (node.property.type === "Identifier") {
      propStr = node.property.name;
    } else {
      propStr = "?";
    }
    if (objectStr === null) return null;
    return `${objectStr}.${propStr}`;
  }
  return null;
}

/**
 * Does a dotted callee path end with the given method chain, ignoring the
 * receiver? e.g. matchMethodChain("a.b.paymentIntents.create",
 * ["paymentIntents","create"]) === true.
 */
export function matchMethodChain(callee: string | null, chain: string[]): boolean {
  if (!callee) return false;
  const parts = callee.split(".");
  if (parts.length < chain.length) return false;
  const tail = parts.slice(parts.length - chain.length);
  return tail.every((p, i) => p === chain[i]);
}

/** Get the line number (1-based) for a node, or 0 if unknown. */
export function lineOf(node: TSESTree.Node): number {
  return node.loc?.start.line ?? 0;
}

/** Get the column (1-based) for a node, or 1 if unknown. */
export function columnOf(node: TSESTree.Node): number {
  return (node.loc?.start.column ?? 0) + 1;
}

/**
 * Find an object-expression property by key name (string key or identifier).
 * Returns null if not found or arg is not an object expression.
 */
export function getObjectProperty(
  node: TSESTree.Node | undefined,
  key: string
): TSESTree.Property | null {
  if (!node || node.type !== "ObjectExpression") return null;
  for (const prop of node.properties) {
    if (prop.type !== "Property") continue;
    const k = prop.key;
    if (k.type === "Identifier" && k.name === key) return prop;
    if (k.type === "Literal" && k.value === key) return prop;
  }
  return null;
}

/** Is this node an ObjectExpression? */
export function isObjectExpression(
  node: TSESTree.Node | undefined
): node is TSESTree.ObjectExpression {
  return !!node && node.type === "ObjectExpression";
}

/**
 * Walk up parent pointers to determine whether a node is lexically inside a
 * TryStatement's block. Requires that the AST has been linked with parents.
 */
export function isInsideTry(node: TSESTree.Node): boolean {
  let cur: TSESTree.Node | undefined = (node as { parent?: TSESTree.Node }).parent;
  while (cur) {
    if (cur.type === "TryStatement") {
      // Only count if we came from the `block`, not the handler/finalizer.
      // Conservative: any descent under a TryStatement counts as handled.
      return true;
    }
    cur = (cur as { parent?: TSESTree.Node }).parent;
  }
  return false;
}

/**
 * Link parent pointers across the tree so isInsideTry / ancestor checks work.
 * typescript-estree does not set `.parent` by default.
 */
export function linkParents(ast: TSESTree.Program): void {
  walk(ast, (n) => {
    for (const key of Object.keys(n)) {
      if (key === "parent" || key === "loc" || key === "range") continue;
      const value = (n as unknown as Record<string, unknown>)[key];
      if (Array.isArray(value)) {
        for (const child of value) {
          if (isNode(child)) (child as { parent?: Node }).parent = n;
        }
      } else if (isNode(value)) {
        (value as { parent?: Node }).parent = n;
      }
    }
  });
}

/** Extract import/require records from a parsed program. */
export function extractImports(ast: TSESTree.Program): ImportInfo[] {
  const out: ImportInfo[] = [];
  walk(ast, (n) => {
    if (n.type === "ImportDeclaration" && typeof n.source.value === "string") {
      const locals: string[] = [];
      for (const spec of n.specifiers) {
        locals.push(spec.local.name);
      }
      out.push({
        source: n.source.value,
        locals,
        kind: "import",
        line: lineOf(n),
      });
    }
    // require("...")
    if (
      n.type === "CallExpression" &&
      n.callee.type === "Identifier" &&
      n.callee.name === "require" &&
      n.arguments.length === 1 &&
      n.arguments[0]?.type === "Literal" &&
      typeof n.arguments[0].value === "string"
    ) {
      out.push({
        source: n.arguments[0].value,
        locals: [],
        kind: "require",
        line: lineOf(n),
      });
    }
  });
  return out;
}
