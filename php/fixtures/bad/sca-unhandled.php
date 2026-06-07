<?php

// BAD: a PaymentIntent is created but the result is never inspected (STRIPE007).
// Also missing an idempotency key (STRIPE004) and error handling (STRIPE010).

use Stripe\PaymentIntent;

$intent = PaymentIntent::create([
    'amount' => 2000,
    'currency' => 'usd',
    'payment_method' => $paymentMethod,
    'confirm' => true,
]);

// Assumes the charge went through; SCA cards needing authentication are silently dropped.
echo 'Payment complete';
