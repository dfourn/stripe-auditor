<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor\Rules;

use Dfourn\StripeAuditor\Rule;

/** The registry of all rules, ordered criticals-first (matches the TypeScript catalog). */
final class Rules
{
    private function __construct()
    {
    }

    /** @return list<Rule> */
    public static function all(): array
    {
        return [
            new Stripe001WebhookSignature(),
            new Stripe002SecretKey(),
            new Stripe003RawBody(),
            new Stripe004IdempotencyKey(),
            new Stripe005LegacyCharges(),
            new Stripe006PinnedApiVersion(),
            new Stripe007ScaStatus(),
            new Stripe008MoneyFloat(),
            new Stripe011PciCardData(),
            new Stripe009IdempotentHandler(),
            new Stripe010ErrorHandling(),
        ];
    }

    public static function byId(string $id): ?Rule
    {
        foreach (self::all() as $rule) {
            if ($rule->id() === $id) {
                return $rule;
            }
        }
        return null;
    }
}
