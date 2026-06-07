<?php

// GOOD: a StripeClient with a pinned stripe_version, an idempotency key on the
// create call, and error handling. No findings.

use Stripe\StripeClient;

$stripe = new StripeClient([
    'api_key' => getenv('STRIPE_SECRET_KEY'),
    'stripe_version' => '2024-06-20',
]);

function create_customer(StripeClient $stripe, string $email, string $requestId): void
{
    try {
        $stripe->customers->create(
            ['email' => $email],
            ['idempotency_key' => $requestId],
        );
    } catch (\Stripe\Exception\ApiErrorException $e) {
        error_log($e->getMessage());
    }
}
