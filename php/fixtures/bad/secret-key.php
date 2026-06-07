<?php

// BAD: hardcoded live secret key (STRIPE002), an unpinned StripeClient (STRIPE006),
// and a create call with no idempotency key (STRIPE004) outside try/catch (STRIPE010).

use Stripe\StripeClient;

$stripe = new StripeClient('sk_live_NOTAREALKEY');

$customer = $stripe->customers->create([
    'email' => $email,
]);
