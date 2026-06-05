package dev.dfourn.stripeauditor.rules;

import dev.dfourn.stripeauditor.Rule;

import java.util.List;

/** The registry of all rules, ordered criticals-first (matches the TypeScript catalog). */
public final class Rules {

    private Rules() {
    }

    private static final List<Rule> ALL = List.of(
            new Stripe001WebhookSignature(),
            new Stripe002SecretKey(),
            new Stripe003RawBody(),
            new Stripe004IdempotencyKey(),
            new Stripe005LegacyCharges(),
            new Stripe007ScaStatus(),
            new Stripe008MoneyFloat(),
            new Stripe011PciCardData(),
            new Stripe010SwallowedException());

    public static List<Rule> all() {
        return ALL;
    }
}
