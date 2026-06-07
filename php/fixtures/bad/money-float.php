<?php

// BAD: money handled as a float and converted with an ad-hoc * 100 (STRIPE008).
// 9.99 is rejected by Stripe, and * 100 over-charges zero-decimal currencies 100x.

use Stripe\PaymentIntent;

function line_item(float $price): array
{
    return [
        'amount' => 9.99,
        'unit_amount' => $price * 100,
        'currency' => 'usd',
    ];
}
