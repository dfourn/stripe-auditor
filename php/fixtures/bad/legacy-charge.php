<?php

// BAD: the legacy Charges API for a new payment (STRIPE005), with no idempotency
// key (STRIPE004) and no error handling (STRIPE010).

use Stripe\Charge;
use Stripe\Stripe;

Stripe::setApiVersion('2024-06-20');
Stripe::setApiKey(getenv('STRIPE_SECRET_KEY'));

$charge = Charge::create([
    'amount' => 1999,
    'currency' => 'usd',
    'source' => $token,
]);
