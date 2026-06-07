<?php

// BAD: a Stripe webhook handler that never verifies the signature.
// Anyone can POST a forged event to this endpoint. (STRIPE001)

$payload = file_get_contents('php://input');
$event = json_decode($payload);

switch ($event->type) {
    case 'payment_intent.succeeded':
        fulfill_order($event->data->object);
        break;
    case 'checkout.session.completed':
        provision_access($event->data->object);
        break;
}

http_response_code(200);
