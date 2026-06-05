package dev.dfourn.stripeauditor;

import com.github.javaparser.JavaParser;
import com.github.javaparser.ParseResult;
import com.github.javaparser.ParserConfiguration;
import com.github.javaparser.ParserConfiguration.LanguageLevel;
import com.github.javaparser.ast.CompilationUnit;

import java.io.IOException;
import java.io.UncheckedIOException;
import java.nio.charset.StandardCharsets;
import java.nio.file.FileSystems;
import java.nio.file.Files;
import java.nio.file.Path;
import java.nio.file.PathMatcher;
import java.util.ArrayList;
import java.util.Comparator;
import java.util.List;
import java.util.Set;
import java.util.stream.Stream;

/**
 * Walks the target paths, parses each {@code .java} file once, runs every enabled rule,
 * and assembles a sorted {@link AuditResult}. Mirrors the TypeScript engine.
 */
public final class Engine {

    /** Directory names skipped during the walk regardless of ignore globs. */
    private static final Set<String> SKIP_DIRS = Set.of(
            "node_modules", "target", "build", "dist", "out", "bin",
            ".git", ".idea", ".gradle", ".mvn");

    private final List<Rule> rules;
    private final JavaParser parser;

    public Engine(List<Rule> rules) {
        this.rules = rules;
        this.parser = new JavaParser(new ParserConfiguration().setLanguageLevel(LanguageLevel.JAVA_17));
    }

    public AuditResult audit(List<Path> roots, AuditOptions opts) {
        Path cwd = opts.cwd();
        List<PathMatcher> ignore = new ArrayList<>();
        if (opts.ignore() != null) {
            for (String g : opts.ignore()) {
                ignore.add(FileSystems.getDefault().getPathMatcher("glob:" + g));
            }
        }

        List<Finding> findings = new ArrayList<>();
        int scanned = 0;

        for (Path file : collectFiles(roots, ignore)) {
            scanned++;
            String source = read(file);
            CompilationUnit ast = parse(source);
            String rel = relativize(cwd, file);
            FileContext ctx = new FileContext(file.toString(), rel, source, ast);

            for (Rule rule : rules) {
                if (opts.disabled(rule.id())) {
                    continue;
                }
                if (!rule.scanAllFiles() && !ctx.usesStripe()) {
                    continue;
                }
                List<RuleFinding> raw;
                try {
                    raw = rule.check(ctx);
                } catch (RuntimeException e) {
                    // A bad file must never crash the whole scan.
                    continue;
                }
                for (RuleFinding rf : raw) {
                    Severity sev = rf.severityOverride() != null ? rf.severityOverride() : rule.severity();
                    findings.add(new Finding(
                            rule.id(), rule.title(), sev, rf.message(),
                            file.toString(), rel, rf.line(), rf.column(),
                            rf.snippet(), rule.remediation(), rule.docs()));
                }
            }
        }

        findings.sort(Comparator
                .comparingInt((Finding f) -> -f.severity().order)
                .thenComparing(Finding::relPath)
                .thenComparingInt(Finding::line)
                .thenComparingInt(Finding::column));

        return AuditResult.of(scanned, findings, opts.threshold());
    }

    private List<Path> collectFiles(List<Path> roots, List<PathMatcher> ignore) {
        List<Path> files = new ArrayList<>();
        for (Path root : roots) {
            if (Files.isRegularFile(root)) {
                if (isJava(root) && !ignored(root, ignore)) {
                    files.add(root);
                }
                continue;
            }
            if (!Files.isDirectory(root)) {
                continue;
            }
            try (Stream<Path> walk = Files.walk(root)) {
                walk.filter(Files::isRegularFile)
                        .filter(Engine::isJava)
                        .filter(p -> !inSkippedDir(root, p))
                        .filter(p -> !ignored(p, ignore))
                        .forEach(files::add);
            } catch (IOException e) {
                throw new UncheckedIOException(e);
            }
        }
        files.sort(Comparator.comparing(Path::toString));
        return files;
    }

    private static boolean isJava(Path p) {
        return p.getFileName().toString().endsWith(".java");
    }

    private static boolean inSkippedDir(Path root, Path file) {
        Path rel = root.relativize(file);
        for (Path part : rel) {
            if (SKIP_DIRS.contains(part.toString())) {
                return true;
            }
        }
        return false;
    }

    private static boolean ignored(Path file, List<PathMatcher> ignore) {
        Path name = file.getFileName();
        for (PathMatcher m : ignore) {
            if (m.matches(file) || m.matches(name)) {
                return true;
            }
        }
        return false;
    }

    private CompilationUnit parse(String source) {
        try {
            ParseResult<CompilationUnit> r = parser.parse(source);
            return r.getResult().orElse(null);
        } catch (RuntimeException e) {
            return null;
        }
    }

    private static String read(Path p) {
        try {
            return Files.readString(p, StandardCharsets.UTF_8);
        } catch (IOException e) {
            return "";
        }
    }

    private static String relativize(Path cwd, Path file) {
        try {
            Path abs = file.toAbsolutePath().normalize();
            Path base = cwd.toAbsolutePath().normalize();
            return base.relativize(abs).toString();
        } catch (RuntimeException e) {
            return file.toString();
        }
    }
}
