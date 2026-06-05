package dev.dfourn.stripeauditor;

import com.github.javaparser.ast.CompilationUnit;
import com.github.javaparser.ast.ImportDeclaration;

import java.util.HashSet;
import java.util.List;
import java.util.Set;

/**
 * Everything a rule needs about a single file, parsed once and shared.
 * Derived properties are computed lazily and memoized. Mirrors the TS {@code FileContext}.
 */
public final class FileContext {

    private final String path;
    private final String relPath;
    private final String source;
    private final List<String> lines;
    /** Parsed AST, or {@code null} if the file failed to parse (lexical rules still run). */
    private final CompilationUnit ast;

    private Boolean usesStripe;
    private Set<String> stripeImportedTypes;
    private boolean stripeWildcardImport;

    public FileContext(String path, String relPath, String source, CompilationUnit ast) {
        this.path = path;
        this.relPath = relPath;
        this.source = source;
        this.lines = source.lines().toList();
        this.ast = ast;
    }

    public String path() {
        return path;
    }

    public String relPath() {
        return relPath;
    }

    public String source() {
        return source;
    }

    /** AST, or {@code null} if parsing failed. */
    public CompilationUnit ast() {
        return ast;
    }

    /** 1-based line access; returns "" if out of range. */
    public String lineAt(int line) {
        if (line < 1 || line > lines.size()) {
            return "";
        }
        return lines.get(line - 1);
    }

    /** Trimmed source of a line, suitable as a finding snippet. */
    public String snippetAt(int line) {
        String s = lineAt(line).strip();
        return s.length() > 160 ? s.substring(0, 157) + "..." : s;
    }

    /** True if the file imports or references the Stripe SDK ({@code com.stripe.*}). */
    public boolean usesStripe() {
        if (usesStripe == null) {
            usesStripe = source.contains("com.stripe");
        }
        return usesStripe;
    }

    /**
     * True if {@code simpleName} is actually imported from {@code com.stripe.*} (explicitly or via
     * a wildcard import). Lets rules distinguish Stripe's {@code Customer}/{@code Charge}/etc. from
     * a same-named domain class, without full type resolution.
     */
    public boolean importsStripeType(String simpleName) {
        if (stripeImportedTypes == null) {
            stripeImportedTypes = new HashSet<>();
            if (ast != null) {
                for (ImportDeclaration imp : ast.getImports()) {
                    String name = imp.getNameAsString();
                    if (name.startsWith("com.stripe")) {
                        if (imp.isAsterisk()) {
                            stripeWildcardImport = true;
                        } else {
                            stripeImportedTypes.add(name.substring(name.lastIndexOf('.') + 1));
                        }
                    }
                }
            }
        }
        return stripeWildcardImport || stripeImportedTypes.contains(simpleName);
    }
}
