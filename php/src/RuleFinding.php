<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor;

/**
 * What a rule returns: a location + message (+ optional snippet and severity override).
 * The engine enriches it with the rule's static fields into a {@see Finding}.
 */
final class RuleFinding
{
    public function __construct(
        public readonly int $line,
        public readonly int $column,
        public readonly string $message,
        public readonly ?string $snippet = null,
        public readonly ?Severity $severityOverride = null,
    ) {
    }
}
