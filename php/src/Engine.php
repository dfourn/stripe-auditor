<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor;

use PhpParser\Error as ParserError;
use PhpParser\Node;
use PhpParser\Parser;
use PhpParser\ParserFactory;

/**
 * Walks the target paths, parses each PHP file once, runs every enabled rule, and assembles a
 * sorted {@see AuditResult}. Mirrors the TypeScript / Java engines.
 */
final class Engine
{
    /** Directory names skipped during the walk regardless of ignore globs. */
    private const SKIP_DIRS = [
        'vendor', 'node_modules', 'target', 'build', 'dist', 'out',
        '.git', '.idea', 'cache', 'storage',
    ];

    private const SUPPORTED_EXT = ['php', 'phtml'];

    /** Disable directive on the line above a finding: // stripe-auditor-disable-next-line STRIPE004 */
    private const DISABLE_DIRECTIVE = '/stripe-auditor-disable-next-line\s+([A-Z0-9, ]+)/';

    private readonly Parser $parser;

    /** @param list<Rule> $rules */
    public function __construct(private readonly array $rules)
    {
        $this->parser = (new ParserFactory())->createForNewestSupportedVersion();
    }

    /**
     * @param list<string> $roots Files or directories to scan.
     */
    public function audit(array $roots, AuditOptions $opts): AuditResult
    {
        $cwd = $opts->cwd !== null ? rtrim($opts->cwd, '/') : (getcwd() ?: '.');

        $files = $this->collectFiles($roots, $opts->ignore);

        /** @var list<Finding> $findings */
        $findings = [];
        $scanned = 0;

        foreach ($files as $file) {
            $scanned++;
            $source = @file_get_contents($file);
            if ($source === false) {
                continue;
            }
            $ast = $this->parse($source);
            $rel = $this->relativize($cwd, $file);
            $ctx = new FileContext($file, $rel, $source, $ast);
            $directives = $this->disabledLines($ctx->lines());

            foreach ($this->rules as $rule) {
                if ($opts->isDisabled($rule->id())) {
                    continue;
                }
                if (!$rule->scanAllFiles() && !$ctx->usesStripe()) {
                    continue;
                }
                try {
                    $raw = $rule->check($ctx);
                } catch (\Throwable) {
                    // A bad file or rule must never crash the whole scan.
                    continue;
                }
                foreach ($raw as $rf) {
                    $disabled = $directives[$rf->line] ?? null;
                    if ($disabled !== null && in_array($rule->id(), $disabled, true)) {
                        continue;
                    }
                    $sev = $rf->severityOverride ?? $rule->severity();
                    $findings[] = new Finding(
                        $rule->id(),
                        $rule->title(),
                        $sev,
                        $rf->message,
                        $file,
                        $rel,
                        $rf->line,
                        $rf->column,
                        $rf->snippet ?? $ctx->snippetAt($rf->line),
                        $rule->remediation(),
                        $rule->docs(),
                    );
                }
            }
        }

        usort($findings, static function (Finding $a, Finding $b): int {
            $sev = $b->severity->order() <=> $a->severity->order();
            if ($sev !== 0) {
                return $sev;
            }
            if ($a->relPath !== $b->relPath) {
                return $a->relPath <=> $b->relPath;
            }
            if ($a->line !== $b->line) {
                return $a->line <=> $b->line;
            }
            return $a->ruleId <=> $b->ruleId;
        });

        return AuditResult::of($scanned, $findings, $opts->threshold);
    }

    /**
     * @param list<string> $roots
     * @param list<string> $ignore
     * @return list<string>
     */
    private function collectFiles(array $roots, array $ignore): array
    {
        $out = [];
        foreach ($roots as $root) {
            if (is_file($root)) {
                if ($this->isSupported($root) && !$this->ignored($root, $ignore)) {
                    $out[$root] = true;
                }
                continue;
            }
            if (!is_dir($root)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(
                new \RecursiveCallbackFilterIterator(
                    new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
                    function (\SplFileInfo $info): bool {
                        if ($info->isDir()) {
                            return !in_array($info->getFilename(), self::SKIP_DIRS, true);
                        }
                        return true;
                    }
                )
            );
            foreach ($it as $info) {
                /** @var \SplFileInfo $info */
                if (!$info->isFile()) {
                    continue;
                }
                $path = $info->getPathname();
                if ($this->isSupported($path) && !$this->ignored($path, $ignore)) {
                    $out[$path] = true;
                }
            }
        }
        $files = array_keys($out);
        sort($files);
        return $files;
    }

    private function isSupported(string $path): bool
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return in_array($ext, self::SUPPORTED_EXT, true);
    }

    /** @param list<string> $patterns */
    private function ignored(string $path, array $patterns): bool
    {
        if ($patterns === []) {
            return false;
        }
        $normalized = str_replace('\\', '/', $path);
        $name = basename($path);
        foreach ($patterns as $p) {
            if (fnmatch($p, $normalized, FNM_PATHNAME) || fnmatch($p, $name)) {
                return true;
            }
            // Allow leading **/ patterns to match anywhere in the path.
            if (fnmatch($p, $normalized) || fnmatch('*/' . ltrim($p, '/'), $normalized)) {
                return true;
            }
        }
        return false;
    }

    /** @return Node\Stmt[]|null */
    private function parse(string $source): ?array
    {
        try {
            return $this->parser->parse($source);
        } catch (ParserError) {
            return null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** @param list<string> $lines @return array<int, list<string>> 1-based target line => rule ids. */
    private function disabledLines(array $lines): array
    {
        $map = [];
        foreach ($lines as $idx => $line) {
            if (preg_match(self::DISABLE_DIRECTIVE, $line, $m)) {
                $ids = array_values(array_filter(array_map('trim', preg_split('/[, ]+/', $m[1]) ?: [])));
                // Applies to the following source line (1-based).
                $map[$idx + 2] = $ids;
            }
        }
        return $map;
    }

    private function relativize(string $cwd, string $file): string
    {
        $abs = $this->normalizePath($file);
        $base = $this->normalizePath($cwd);
        if ($base !== '' && str_starts_with($abs, $base . '/')) {
            return substr($abs, strlen($base) + 1);
        }
        return $abs === $base ? basename($file) : $file;
    }

    private function normalizePath(string $path): string
    {
        $real = realpath($path);
        if ($real !== false) {
            return str_replace('\\', '/', $real);
        }
        return str_replace('\\', '/', $path);
    }
}
