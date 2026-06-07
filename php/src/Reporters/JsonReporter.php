<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor\Reporters;

use Dfourn\StripeAuditor\AuditResult;
use Dfourn\StripeAuditor\Severity;
use Dfourn\StripeAuditor\Version;

/** Stable, machine-readable JSON. Shape matches the TypeScript / Java auditors' JSON reporter. */
final class JsonReporter implements Reporter
{
    public function render(AuditResult $result, bool $color): string
    {
        $summary = [];
        foreach (Severity::ordered() as $s) {
            $summary[$s->wire()] = $result->summary[$s->wire()] ?? 0;
        }
        $summary['total'] = $result->total;

        $findings = [];
        foreach ($result->findings as $f) {
            $findings[] = [
                'ruleId' => $f->ruleId,
                'title' => $f->title,
                'severity' => $f->severity->wire(),
                'message' => $f->message,
                'path' => $f->path,
                'relPath' => $f->relPath,
                'line' => $f->line,
                'column' => $f->column,
                'snippet' => $f->snippet,
                'remediation' => $f->remediation,
                'docs' => $f->docs,
            ];
        }

        $doc = [
            'tool' => 'stripe-auditor-php',
            'version' => Version::VERSION,
            'scannedFiles' => $result->scannedFiles,
            'summary' => $summary,
            'threshold' => $result->threshold?->wire() ?? 'none',
            'passed' => $result->passed,
            'findings' => $findings,
        ];

        return $this->encode($doc);
    }

    private function encode(array $doc): string
    {
        // 2-space indentation to mirror the sibling reporters.
        $json = json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return '{}';
        }
        return $this->reindent($json);
    }

    /** Convert PHP's 4-space pretty-print to 2-space, matching the JS/Java output. */
    private function reindent(string $json): string
    {
        return (string) preg_replace_callback(
            '/^( +)/m',
            static fn (array $m): string => str_repeat(' ', intdiv(strlen($m[1]), 4) * 2),
            $json,
        );
    }
}
