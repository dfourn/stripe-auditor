<?php

// GOOD: a pinned API version, integer amounts, an idempotency key, error handling,
// and an explicit ->status branch for SCA. No findings.

use Stripe\PaymentIntent;
use Stripe\Stripe;

Stripe::setApiVersion('2024-06-20');
Stripe::setApiKey(getenv('STRIPE_SECRET_KEY'));

function create_payment(int $amount, string $currency, string $orderId): string
{
    try {
        $intent = PaymentIntent::create(
            [
                'amount' => $amount,
                'currency' => $currency,
                'automatic_payment_methods' => ['enabled' => true],
            ],
            ['idempotency_key' => $orderId],
        );
    } catch (\Stripe\Exception\ApiErrorException $e) {
        return 'error';
    }

    if ($intent->status === 'requires_action') {
        return $intent->client_secret;
    }
    if ($intent->status === 'succeeded') {
        return 'paid';
    }
    return 'pending';
}
