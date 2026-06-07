<?php

// GOOD (negative control): a GitHub webhook handler, nothing to do with Stripe.
// Must NOT be flagged by the Stripe webhook rules.

$payload = file_get_contents('php://input');
$signature = $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '';
$secret = getenv('GITHUB_WEBHOOK_SECRET');

$expected = 'sha256=' . hash_hmac('sha256', $payload, $secret);
if (!hash_equals($expected, $signature)) {
    http_response_code(401);
    exit;
}

$event = json_decode($payload, true);
switch ($event['action']) {
    case 'opened':
        handle_pull_request($event);
        break;
}
