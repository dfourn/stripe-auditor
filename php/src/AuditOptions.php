<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor;

/** Options controlling a scan. {@code $threshold === null} means "none" (never fail). */
final class AuditOptions
{
    /**
     * @param list<string> $ignore  Glob patterns to ignore.
     * @param list<string> $disable Rule ids to disable.
     */
    public function __construct(
        public readonly ?Severity $threshold = Severity::HIGH,
        public readonly array $ignore = [],
        public readonly array $disable = [],
        public readonly ?string $cwd = null,
    ) {
    }

    public function isDisabled(string $ruleId): bool
    {
        return in_array($ruleId, $this->disable, true);
    }
}
