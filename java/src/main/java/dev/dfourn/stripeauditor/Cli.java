package dev.dfourn.stripeauditor;

import com.fasterxml.jackson.databind.JsonNode;
import com.fasterxml.jackson.databind.ObjectMapper;
import dev.dfourn.stripeauditor.reporters.JsonReporter;
import dev.dfourn.stripeauditor.reporters.Reporter;
import dev.dfourn.stripeauditor.reporters.SarifReporter;
import dev.dfourn.stripeauditor.reporters.TerminalReporter;
import dev.dfourn.stripeauditor.rules.Rules;
import picocli.CommandLine;
import picocli.CommandLine.Command;
import picocli.CommandLine.Option;
import picocli.CommandLine.Parameters;

import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Path;
import java.nio.file.Paths;
import java.util.ArrayList;
import java.util.List;
import java.util.concurrent.Callable;

/**
 * Stripe Integration Auditor (Java), command-line entry point.
 * Flags and exit codes mirror the TypeScript CLI: 0 = clean, 1 = findings at/above threshold,
 * 2 = usage error.
 */
@Command(
        name = "stripe-auditor-java",
        mixinStandardHelpOptions = true,
        version = "stripe-auditor-java " + Version.VERSION,
        description = "Statically scan Java code for common Stripe-integration footguns.")
public final class Cli implements Callable<Integer> {

    @Parameters(paramLabel = "PATH", description = "Files or directories to scan (default: .)")
    private List<Path> paths = new ArrayList<>();

    @Option(names = "--format", description = "Output format: terminal | json | sarif (default: terminal).")
    private String format = "terminal";

    @Option(names = "--threshold", description = "Min severity that fails the build: critical|high|medium|low|info|none.")
    private String thresholdStr;

    @Option(names = "--ignore", description = "Glob to ignore (repeatable).")
    private List<String> ignore = new ArrayList<>();

    @Option(names = "--config", description = "JSON config file (disable / ignore / threshold).")
    private Path config;

    @Option(names = "--output", description = "Write the report to a file instead of stdout.")
    private Path output;

    @Option(names = "--no-color", description = "Disable ANSI colors.")
    private boolean noColor;

    @Override
    public Integer call() {
        // ---- config file (optional) ----
        List<String> disable = new ArrayList<>();
        String configThreshold = null;
        if (config != null) {
            try {
                JsonNode cfg = new ObjectMapper().readTree(Files.readString(config));
                if (cfg.has("disable")) {
                    cfg.get("disable").forEach(n -> disable.add(n.asText()));
                }
                if (cfg.has("ignore")) {
                    cfg.get("ignore").forEach(n -> ignore.add(n.asText()));
                }
                if (cfg.has("threshold")) {
                    configThreshold = cfg.get("threshold").asText();
                }
            } catch (Exception e) {
                System.err.println("Error: could not read config " + config + ": " + e.getMessage());
                return 2;
            }
        }

        // ---- threshold ----
        String t = thresholdStr != null ? thresholdStr
                : (configThreshold != null ? configThreshold : "high");
        Severity threshold;
        try {
            threshold = "none".equalsIgnoreCase(t) ? null : Severity.fromWire(t);
        } catch (IllegalArgumentException e) {
            System.err.println("Error: invalid --threshold '" + t + "'.");
            return 2;
        }

        // ---- format ----
        Reporter reporter = switch (format) {
            case "terminal" -> new TerminalReporter();
            case "json" -> new JsonReporter();
            case "sarif" -> new SarifReporter();
            default -> null;
        };
        if (reporter == null) {
            System.err.println("Error: invalid --format '" + format + "' (terminal|json|sarif).");
            return 2;
        }

        // ---- paths ----
        if (paths.isEmpty()) {
            paths = List.of(Paths.get("."));
        }

        Path cwd = Paths.get("").toAbsolutePath();
        AuditOptions opts = new AuditOptions(threshold, ignore, disable, cwd);
        AuditResult result = new Engine(Rules.all()).audit(paths, opts);

        boolean color = !noColor && output == null && System.console() != null;
        String rendered = reporter.render(result, color);

        if (output != null) {
            try {
                Files.writeString(output, rendered, StandardCharsets.UTF_8);
            } catch (Exception e) {
                System.err.println("Error: could not write output " + output + ": " + e.getMessage());
                return 2;
            }
        } else {
            System.out.println(rendered);
        }

        return result.passed() ? 0 : 1;
    }

    public static void main(String[] args) {
        int code = new CommandLine(new Cli()).execute(args);
        System.exit(code);
    }
}
