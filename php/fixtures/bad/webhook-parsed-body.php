<?php

// BAD: verifies the webhook signature against a re-serialized body (STRIPE003)
// and never de-duplicates on the event id (STRIPE009).

use Stripe\Webhook;

$sigHeader = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';
$secret = getenv('STRIPE_WEBHOOK_SECRET');

try {
    // BUG: json_encode($_POST) is not the raw request body; verification will never match.
    $event = Webhook::constructEvent(json_encode($_POST), $sigHeader, $secret);
} catch (\Throwable $e) {
    http_response_code(400);
    exit;
}

switch ($event->type) {
    case 'payment_intent.succeeded':
        fulfill_order($event->data->object);
        break;
}

http_response_code(200);
