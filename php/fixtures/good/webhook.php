<?php

// GOOD: verifies the signature against the raw body, is idempotent on the event id,
// and handles errors. No findings.

use Stripe\Webhook;

$payload = @file_get_contents('php://input');
$sigHeader = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';
$secret = getenv('STRIPE_WEBHOOK_SECRET');

try {
    $event = Webhook::constructEvent($payload, $sigHeader, $secret);
} catch (\Throwable $e) {
    http_response_code(400);
    exit;
}

// Idempotency: skip events we have already processed.
if (already_processed($event->id)) {
    http_response_code(200);
    exit;
}
mark_processed($event->id);

switch ($event->type) {
    case 'payment_intent.succeeded':
        fulfill_order($event->data->object);
        break;
}

http_response_code(200);
