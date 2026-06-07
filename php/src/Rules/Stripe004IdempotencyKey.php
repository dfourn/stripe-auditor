<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor\Rules;

use Dfourn\StripeAuditor\Ast;
use Dfourn\StripeAuditor\FileContext;
use Dfourn\StripeAuditor\RuleFinding;
use Dfourn\StripeAuditor\Severity;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;

/**
 * STRIPE004: Missing idempotency key on a create/mutating call.
 *
 * The stripe-php SDK takes the idempotency key in the request-options array, the SECOND argument:
 * PaymentIntent::create($params, ['idempotency_key' => $orderId]). We flag a create call whose
 * options argument is missing or lacks idempotency_key.
 */
final class Stripe004IdempotencyKey extends AbstractRule
{
    /** Static service classes whose ::create performs a mutating, retry-sensitive call. */
    private const CREATABLE_CLASSES = [
        'PaymentIntent', 'Charge', 'Customer', 'Refund', 'Subscription', 'SetupIntent',
        'Transfer', 'Payout', 'Invoice', 'InvoiceItem', 'PaymentMethod', 'Quote',
        'Session', 'Plan', 'Price', 'Product', 'Coupon', 'PromotionCode', 'Source', 'Token',
    ];

    /** Fluent service-property chains: $client->paymentIntents->create(...). */
    private const CREATABLE_CHAINS = [
        ['paymentIntents', 'create'],
        ['charges', 'create'],
        ['customers', 'create'],
        ['subscriptions', 'create'],
        ['refunds', 'create'],
        ['transfers', 'create'],
        ['payouts', 'create'],
        ['sessions', 'create'],
        ['setupIntents', 'create'],
        ['invoices', 'create'],
    ];

    public function id(): string
    {
        return 'STRIPE004';
    }

    public function title(): string
    {
        return 'Missing idempotency key on create/mutating call';
    }

    public function severity(): Severity
    {
        return Severity::HIGH;
    }

    public function docs(): string
    {
        return 'https://docs.stripe.com/api/idempotent_requests';
    }

    public function why(): string
    {
        return 'Network timeouts and retries are routine. Without an idempotency key, a retried create '
            . 'call (e.g. PaymentIntent::create) creates a second charge, a double-charge incident. '
            . 'Idempotency keys make retries safe by returning the original result.';
    }

    public function remediation(): string
    {
        return 'Pass a stable idempotency key per logical operation in the options array: '
            . 'PaymentIntent::create($params, [\'idempotency_key\' => $orderId]). Derive the key from '
            . 'your own request/order id so a retry reuses it.';
    }

    public function check(FileContext $ctx): array
    {
        $out = [];

        // Static form: Charge::create($params, $opts)
        foreach ($ctx->find(StaticCall::class) as $call) {
            if (Ast::callName($call) !== 'create') {
                continue;
            }
            if (!$call->class instanceof Name) {
                continue;
            }
            $class = Ast::lastName($call->class->toString());
            if (!in_array($class, self::CREATABLE_CLASSES, true)) {
                continue;
            }
            // Require the class to actually be a Stripe type so a domain Product/Customer is ignored.
            if (!$ctx->importsStripeType($class)) {
                continue;
            }
            if ($this->hasIdempotency($call->args[1] ?? null)) {
                continue;
            }
            $line = Ast::line($call);
            $out[] = new RuleFinding(
                $line,
                Ast::column($call, $ctx->source),
                "{$class}::create has no idempotency_key in its request options. A retry can duplicate "
                    . 'this operation.',
                $ctx->snippetAt($line),
            );
        }

        // Fluent form: $client->paymentIntents->create($params, $opts)
        foreach ($ctx->find(MethodCall::class) as $call) {
            $callee = Ast::calleePath($call);
            $matched = null;
            foreach (self::CREATABLE_CHAINS as $chain) {
                if (Ast::matchChain($callee, $chain)) {
                    $matched = $chain;
                    break;
                }
            }
            if ($matched === null) {
                continue;
            }
            if ($this->hasIdempotency($call->args[1] ?? null)) {
                continue;
            }
            $line = Ast::line($call);
            $method = implode('->', $matched);
            $out[] = new RuleFinding(
                $line,
                Ast::column($call, $ctx->source),
                "{$method} has no idempotency_key in its request options. A retry can duplicate this "
                    . 'operation.',
                $ctx->snippetAt($line),
            );
        }

        return $out;
    }

    private function hasIdempotency(\PhpParser\Node\Arg|\PhpParser\Node\VariadicPlaceholder|null $arg): bool
    {
        $expr = Ast::argExpr($arg);
        if ($expr === null) {
            return false;
        }
        // An inline array with the key, or any non-array (a variable $opts) gets the benefit of the doubt.
        if ($expr instanceof \PhpParser\Node\Expr\Array_) {
            return Ast::hasArrayKey($expr, 'idempotency_key');
        }
        return true;
    }
}
