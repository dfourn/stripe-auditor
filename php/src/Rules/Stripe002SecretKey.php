<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor\Rules;

use Dfourn\StripeAuditor\FileContext;
use Dfourn\StripeAuditor\RuleFinding;
use Dfourn\StripeAuditor\Severity;

/**
 * STRIPE002: Secret API key exposed.
 * Lexical: a live/test secret or restricted key literal hardcoded in source. Scans ALL files
 * (a leaked key is dangerous regardless of imports).
 */
final class Stripe002SecretKey extends AbstractRule
{
    private const KEY = '/\b((?:sk|rk)_(?:live|test)_)[A-Za-z0-9]{8,}/';

    public function id(): string
    {
        return 'STRIPE002';
    }

    public function title(): string
    {
        return 'Secret API key exposed';
    }

    public function severity(): Severity
    {
        return Severity::CRITICAL;
    }

    public function scanAllFiles(): bool
    {
        return true;
    }

    public function docs(): string
    {
        return 'https://docs.stripe.com/keys#safe-keys';
    }

    public function why(): string
    {
        return 'A leaked sk_live_ key grants full access to your Stripe account (refunds, customer '
            . 'data, charges). Committed keys live forever in git history and built artifacts and must '
            . 'be rotated.';
    }

    public function remediation(): string
    {
        return 'Never hardcode secret keys. Load from an environment variable / secret manager: '
            . 'getenv(\'STRIPE_SECRET_KEY\'). If a key was committed, roll it in the Stripe Dashboard '
            . 'immediately. Browser/client code may only use the publishable key (pk_...).';
    }

    public function check(FileContext $ctx): array
    {
        $out = [];
        foreach ($ctx->lines() as $idx => $line) {
            if (preg_match(self::KEY, $line, $m, PREG_OFFSET_CAPTURE)) {
                $prefix = $m[1][0];
                [$kindRaw, $env] = $this->parts($prefix);
                $kind = $kindRaw === 'rk' ? 'restricted' : 'secret';
                $redacted = $prefix . '***';
                // Do not echo the full key into the report.
                $snippet = trim((string) preg_replace(self::KEY, $redacted, $line));
                $out[] = new RuleFinding(
                    $idx + 1,
                    (int) $m[0][1] + 1,
                    "Hardcoded {$env} {$kind} key literal ({$redacted}). Move it to an environment "
                        . 'variable and roll the key.',
                    $snippet,
                );
            }
        }
        return $out;
    }

    /** @return array{0:string,1:string} [kind, env] from a prefix like "sk_live_". */
    private function parts(string $prefix): array
    {
        $bits = explode('_', $prefix);
        return [$bits[0] ?? 'sk', $bits[1] ?? 'live'];
    }
}
