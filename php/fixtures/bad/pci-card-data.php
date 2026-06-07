<?php

// BAD: raw card data (PAN + CVC) assembled on the server (STRIPE011).
// Card data must be tokenized client-side with Stripe.js, never touched by the backend.

use Stripe\Token;

$card = [
    'number' => $request->get('pan'),
    'exp_month' => 12,
    'exp_year' => 2030,
    'cvc' => $request->get('cvc'),
];

$token = Token::create(['card' => $card]);
