<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor;

/** The outcome of a scan: findings + summary + pass/fail against the threshold. */
final class AuditResult
{
    /**
     * @param list<Finding>        $findings
     * @param array<string, int>   $summary  Keyed by severity wire form, plus "total".
     */
    public function __construct(
        public readonly int $scannedFiles,
        public readonly array $findings,
        public readonly array $summary,
        public readonly int $total,
        public readonly ?Severity $threshold,
        public readonly bool $passed,
    ) {
    }

    /**
     * Build a result from raw findings, computing the summary and pass/fail gate.
     *
     * @param list<Finding> $findings
     */
    public static function of(int $scannedFiles, array $findings, ?Severity $threshold): self
    {
        $summary = [];
        foreach (Severity::ordered() as $s) {
            $summary[$s->wire()] = 0;
        }
        foreach ($findings as $f) {
            $summary[$f->severity->wire()]++;
        }
        $summary['total'] = count($findings);

        $passed = $threshold === null;
        if (!$passed) {
            $passed = true;
            foreach ($findings as $f) {
                if ($f->severity->order() >= $threshold->order()) {
                    $passed = false;
                    break;
                }
            }
        }

        return new self($scannedFiles, $findings, $summary, count($findings), $threshold, $passed);
    }
}
