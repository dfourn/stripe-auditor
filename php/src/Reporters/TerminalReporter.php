<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor\Reporters;

use Dfourn\StripeAuditor\AuditResult;
use Dfourn\StripeAuditor\Finding;
use Dfourn\StripeAuditor\Severity;

/** Human-readable terminal output, grouped by severity, with a verdict line. */
final class TerminalReporter implements Reporter
{
    private const RESET = "\033[0m";
    private const BOLD = "\033[1m";
    private const DIM = "\033[2m";
    private const GREEN = "\033[32m";
    private const RED = "\033[31m";

    private static function sevColor(Severity $s): string
    {
        return match ($s) {
            Severity::CRITICAL => "\033[41m\033[97m", // white on red bg
            Severity::HIGH => "\033[31m",             // red
            Severity::MEDIUM => "\033[33m",           // yellow
            Severity::LOW => "\033[36m",              // cyan
            Severity::INFO => "\033[90m",             // gray
        };
    }

    public function render(AuditResult $result, bool $color): string
    {
        if ($result->findings === []) {
            return $this->c(
                self::GREEN,
                "Stripe Integration Auditor: no findings in {$result->scannedFiles} scanned file(s). Clean.",
                $color,
            );
        }

        $fileCount = count(array_unique(array_map(static fn (Finding $f): string => $f->relPath, $result->findings)));
        $count = count($result->findings);

        $out = [];
        $out[] = $this->c(self::BOLD, "Stripe Integration Auditor: {$count} finding(s) in {$fileCount} file(s)", $color);
        $out[] = '';

        foreach (Severity::ordered() as $sev) {
            $group = array_values(array_filter($result->findings, static fn (Finding $f): bool => $f->severity === $sev));
            if ($group === []) {
                continue;
            }
            $label = strtoupper($sev->wire());
            $out[] = $this->c(self::sevColor($sev), " {$label} (" . count($group) . ') ', $color);
            foreach ($group as $f) {
                $out[] = $this->renderFinding($f, $color);
                $out[] = '';
            }
        }

        $out[] = $this->renderSummary($result, $color);
        return implode("\n", $out);
    }

    private function renderFinding(Finding $f, bool $color): string
    {
        $loc = $this->c(self::BOLD, "{$f->relPath}:{$f->line}:{$f->column}", $color);
        $id = $this->c(self::sevColor($f->severity), $f->ruleId, $color);
        $lines = [];
        $lines[] = "  {$loc}  {$id}  {$f->title}";
        $lines[] = "    {$f->message}";
        if ($f->snippet !== null && trim($f->snippet) !== '') {
            $lines[] = $this->c(self::DIM, "    | {$f->snippet}", $color);
        }
        $lines[] = $this->c(self::DIM, "    Fix: {$f->remediation}", $color);
        $lines[] = $this->c(self::DIM, "    Docs: {$f->docs}", $color);
        return implode("\n", $lines);
    }

    private function renderSummary(AuditResult $result, bool $color): string
    {
        $parts = [];
        foreach (Severity::ordered() as $sev) {
            $n = $result->summary[$sev->wire()] ?? 0;
            if ($n > 0) {
                $parts[] = "{$n} {$sev->wire()}";
            }
        }
        $summaryLine = 'Summary: ' . ($parts === [] ? '0 findings' : implode(', ', $parts));
        $lines = [$summaryLine];

        if ($result->threshold === null) {
            $lines[] = $this->c(self::DIM, 'Threshold: none -> report-only (exit 0)', $color);
        } elseif ($result->passed) {
            $t = $result->threshold->wire();
            $lines[] = $this->c(self::GREEN, "Threshold: {$t} -> PASSED (no findings at or above {$t})", $color);
        } else {
            $t = $result->threshold->wire();
            $atOrAbove = count(array_filter(
                $result->findings,
                static fn (Finding $f): bool => $f->severity->order() >= $result->threshold->order(),
            ));
            $lines[] = $this->c(self::RED, "Threshold: {$t} -> FAILED ({$atOrAbove} finding(s) at or above {$t})", $color);
        }

        return implode("\n", $lines);
    }

    private function c(string $code, string $text, bool $on): string
    {
        return $on ? $code . $text . self::RESET : $text;
    }
}
