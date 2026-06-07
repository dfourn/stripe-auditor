<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor;

/** A fully-resolved finding: rule metadata + location, ready to report. */
final class Finding
{
    public function __construct(
        public readonly string $ruleId,
        public readonly string $title,
        public readonly Severity $severity,
        public readonly string $message,
        public readonly string $path,
        public readonly string $relPath,
        public readonly int $line,
        public readonly int $column,
        public readonly ?string $snippet,
        public readonly string $remediation,
        public readonly string $docs,
    ) {
    }
}
