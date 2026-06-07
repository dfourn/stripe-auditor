<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor\Rules;

use Dfourn\StripeAuditor\FileContext;
use Dfourn\StripeAuditor\RuleFinding;
use Dfourn\StripeAuditor\Severity;

/**
 * STRIPE009: Webhook handler not idempotent.
 * Fires on a verified webhook handler that shows no event->id de-duplication.
 */
final class Stripe009IdempotentHandler extends AbstractRule
{
    public function id(): string
    {
        return 'STRIPE009';
    }

    public function title(): string
    {
        return 'Webhook handler not idempotent';
    }

    public function severity(): Severity
    {
        return Severity::MEDIUM;
    }

    public function docs(): string
    {
        return 'https://docs.stripe.com/webhooks#handle-duplicate-events';
    }

    public function why(): string
    {
        return 'Stripe guarantees at-least-once delivery and retries, and may send the same event more '
            . 'than once. A non-idempotent handler can fulfill an order twice, grant double credits, or '
            . 'send duplicate emails.';
    }

    public function remediation(): string
    {
        return 'De-duplicate on $event->id: record processed event ids (DB/cache) and skip events you '
            . 'have already handled, ideally in the same transaction as the side effect.';
    }

    public function check(FileContext $ctx): array
    {
        // Only meaningful for handlers that actually verify + process events.
        if (!WebhookShared::verifiesSignature($ctx)) {
            return [];
        }
        if (WebhookShared::dedupesOnEventId($ctx)) {
            return [];
        }

        $line = WebhookShared::firstHandlerLine($ctx);
        return [new RuleFinding(
            $line,
            1,
            'This verified webhook handler processes events without de-duplicating on $event->id. '
                . 'Stripe may deliver the same event more than once.',
            $ctx->snippetAt($line),
        )];
    }
}
