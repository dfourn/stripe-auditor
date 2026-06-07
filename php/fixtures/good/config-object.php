<?php

// GOOD (negative control): an array with `number` and `exp_year` keys that is plain
// config, not card data. Must NOT trip the PCI rule (no cvc, no exp_month).

use Stripe\StripeClient;

$report = [
    'number' => 42,
    'exp_year' => 2030,
    'limit' => 100,
];
