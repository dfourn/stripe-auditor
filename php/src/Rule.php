<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor;

/**
 * A single Stripe footgun check. Pure: inspect one parsed file, return findings.
 * Mirrors the {@code Rule} interface in the TypeScript / Java auditors.
 */
interface Rule
{
    public function id(): string;

    public function title(): string;

    public function severity(): Severity;

    /** Canonical Stripe docs URL. */
    public function docs(): string;

    /** One-paragraph "why it matters". */
    public function why(): string;

    /** Concrete remediation guidance. */
    public function remediation(): string;

    /**
     * If true, the rule runs on every file regardless of whether it uses Stripe.
     * Default (false) gates the rule on {@see FileContext::usesStripe()}.
     */
    public function scanAllFiles(): bool;

    /**
     * Pure: inspect one parsed file, return findings.
     *
     * @return list<RuleFinding>
     */
    public function check(FileContext $ctx): array;
}
