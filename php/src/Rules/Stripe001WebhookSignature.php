<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor\Rules;

use Dfourn\StripeAuditor\FileContext;
use Dfourn\StripeAuditor\RuleFinding;
use Dfourn\StripeAuditor\Severity;

/**
 * STRIPE001: Webhook signature not verified.
 * Fires when a file looks like a Stripe webhook handler but neither verifies the signature
 * (\Stripe\Webhook::constructEvent) nor reads the Stripe-Signature header.
 */
final class Stripe001WebhookSignature extends AbstractRule
{
    public function id(): string
    {
        return 'STRIPE001';
    }

    public function title(): string
    {
        return 'Webhook signature not verified';
    }

    public function severity(): Severity
    {
        return Severity::CRITICAL;
    }

    /** Scan all files: an unverified webhook handler often has no SDK import at all. */
    public function scanAllFiles(): bool
    {
        return true;
    }

    public function docs(): string
    {
        return 'https://docs.stripe.com/webhooks#verify-events';
    }

    public function why(): string
    {
        return 'Without signature verification, anyone can POST a forged event to your endpoint and '
            . 'trigger fulfillment, credits, or account changes. The signature is the only proof an '
            . 'event actually came from Stripe.';
    }

    public function remediation(): string
    {
        return 'Verify every webhook with the raw request body: $event = \\Stripe\\Webhook::constructEvent('
            . '$payload, $_SERVER[\'HTTP_STRIPE_SIGNATURE\'], $endpointSecret); return HTTP 400 if it throws.';
    }

    public function check(FileContext $ctx): array
    {
        if (!WebhookShared::looksLikeWebhookHandler($ctx)) {
            return [];
        }
        if (!WebhookShared::isStripeAssociated($ctx)) {
            return []; // not Stripe (e.g. a GitHub webhook), not our concern
        }
        if (WebhookShared::verifiesSignature($ctx)) {
            return [];
        }
        if (WebhookShared::readsSignatureHeader($ctx)) {
            return []; // reading the header suggests manual verification; benefit of the doubt
        }
        if (WebhookShared::delegatesVerification($ctx)) {
            return []; // verification likely delegated to a helper/service
        }

        $line = WebhookShared::firstHandlerLine($ctx);
        return [new RuleFinding(
            $line,
            1,
            'This file looks like a Stripe webhook handler but never calls \\Stripe\\Webhook::constructEvent '
                . 'and never reads the Stripe-Signature header. Events are not authenticated.',
            $ctx->snippetAt($line),
        )];
    }
}
