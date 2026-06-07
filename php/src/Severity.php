<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor;

/**
 * Severity levels, mirroring the TypeScript/Java auditors' ordering.
 * Higher {@see Severity::order()} = more severe; used for threshold gating and sorting.
 */
enum Severity: string
{
    case CRITICAL = 'critical';
    case HIGH = 'high';
    case MEDIUM = 'medium';
    case LOW = 'low';
    case INFO = 'info';

    /** Higher = more severe. */
    public function order(): int
    {
        return match ($this) {
            self::CRITICAL => 5,
            self::HIGH => 4,
            self::MEDIUM => 3,
            self::LOW => 2,
            self::INFO => 1,
        };
    }

    /** Lower-case wire form, e.g. "critical"; matches the JSON/SARIF output of the sibling tools. */
    public function wire(): string
    {
        return $this->value;
    }

    /** Parse a wire form ("critical", "high", ...). Throws on an unknown value. */
    public static function fromWire(string $s): self
    {
        $v = self::tryFrom(strtolower(trim($s)));
        if ($v === null) {
            throw new \InvalidArgumentException("Unknown severity '{$s}'.");
        }
        return $v;
    }

    /** All severities, most-severe first (matches the TS catalog ordering). */
    public static function ordered(): array
    {
        return [self::CRITICAL, self::HIGH, self::MEDIUM, self::LOW, self::INFO];
    }
}
