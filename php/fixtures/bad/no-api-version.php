<?php

// BAD: a StripeClient that pins no API version and never calls setApiVersion (STRIPE006).
// The SDK will silently follow the account default.

use Stripe\StripeClient;

$apiKey = getenv('STRIPE_SECRET_KEY');
$stripe = new StripeClient($apiKey);
