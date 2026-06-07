<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor\Rules;

use Dfourn\StripeAuditor\Ast;
use Dfourn\StripeAuditor\FileContext;
use Dfourn\StripeAuditor\RuleFinding;
use Dfourn\StripeAuditor\Severity;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;

/**
 * STRIPE010: Stripe call without error handling.
 * A Stripe SDK call (PaymentIntent::create(...), Webhook::constructEvent(...),
 * $client->paymentIntents->create(...)) that is not lexically inside a try { } block.
 *
 * stripe-php throws \Stripe\Exception\ApiErrorException (card declines, rate limits, network); an
 * uncaught throw turns a recoverable decline into a fatal 500.
 */
final class Stripe010ErrorHandling extends AbstractRule
{
    /** Service classes whose static calls are Stripe API calls. */
    private const STRIPE_CLASSES = [
        'PaymentIntent', 'Charge', 'Customer', 'Refund', 'Subscription', 'SetupIntent',
        'Transfer', 'Payout', 'Invoice', 'InvoiceItem', 'PaymentMethod', 'Quote', 'Session',
        'Webhook', 'Price', 'Product', 'Coupon', 'PromotionCode', 'Source', 'Token',
    ];

    private const API_METHODS = [
        'create', 'retrieve', 'update', 'cancel', 'capture', 'confirm', 'list',
        'constructEvent', 'constructEventAsync', 'all', 'del', 'delete',
    ];

    public function id(): string
    {
        return 'STRIPE010';
    }

    public function title(): string
    {
        return 'Stripe call without error handling';
    }

    public function severity(): Severity
    {
        return Severity::MEDIUM;
    }

    public function docs(): string
    {
        return 'https://docs.stripe.com/error-handling';
    }

    public function why(): string
    {
        return 'Stripe calls fail in normal operation, card declines, rate limits, network errors, '
            . 'idempotency conflicts. An uncaught \\Stripe\\Exception turns a recoverable decline into a '
            . 'fatal 500 (or crashes the request).';
    }

    public function remediation(): string
    {
        return 'Wrap Stripe calls in try/catch and handle the exception type '
            . '(\\Stripe\\Exception\\CardException vs RateLimitException vs InvalidRequestException, etc.) '
            . 'with appropriate responses and retries.';
    }

    public function check(FileContext $ctx): array
    {
        if ($ctx->ast === null) {
            return [];
        }

        // Collect every node that lives inside a try { } block.
        $insideTry = new \SplObjectStorage();
        $traverser = new NodeTraverser();
        $traverser->addVisitor(new class ($insideTry) extends NodeVisitorAbstract {
            private int $depth = 0;

            public function __construct(private \SplObjectStorage $store)
            {
            }

            public function enterNode(Node $node)
            {
                if ($node instanceof TryCatch) {
                    $this->depth++;
                }
                if ($this->depth > 0) {
                    $this->store->offsetSet($node, true);
                }
                return null;
            }

            public function leaveNode(Node $node)
            {
                if ($node instanceof TryCatch) {
                    $this->depth--;
                }
                return null;
            }
        });
        $traverser->traverse($ctx->ast);

        $out = [];

        foreach ($ctx->find(StaticCall::class) as $call) {
            if (!$this->isStripeStaticCall($call, $ctx)) {
                continue;
            }
            if ($insideTry->offsetExists($call)) {
                continue;
            }
            $out[] = $this->finding($ctx, $call, $this->staticLabel($call));
        }

        foreach ($ctx->find(MethodCall::class) as $call) {
            if (!$this->isStripeFluentCall($call)) {
                continue;
            }
            if ($insideTry->offsetExists($call)) {
                continue;
            }
            $out[] = $this->finding($ctx, $call, (string) Ast::calleePath($call));
        }

        return $out;
    }

    private function isStripeStaticCall(StaticCall $call, FileContext $ctx): bool
    {
        if (!$call->class instanceof Name) {
            return false;
        }
        $class = Ast::lastName($call->class->toString());
        if (!in_array($class, self::STRIPE_CLASSES, true)) {
            return false;
        }
        if (!in_array(Ast::callName($call), self::API_METHODS, true)) {
            return false;
        }
        return $ctx->importsStripeType($class);
    }

    private function isStripeFluentCall(MethodCall $call): bool
    {
        $callee = Ast::calleePath($call);
        if ($callee === null) {
            return false;
        }
        // $client->paymentIntents->create(...) — a 3+ segment chain ending in an API method.
        $parts = explode('.', $callee);
        if (count($parts) < 3) {
            return false;
        }
        if (!in_array(end($parts), self::API_METHODS, true)) {
            return false;
        }
        // The root must be a variable (a client handle), avoids unrelated $config->x->y() chains by
        // requiring a Stripe-ish service segment.
        return $this->looksLikeStripeService($parts[count($parts) - 2]);
    }

    private function looksLikeStripeService(string $segment): bool
    {
        $services = [
            'paymentIntents', 'charges', 'customers', 'subscriptions', 'refunds', 'transfers',
            'payouts', 'sessions', 'setupIntents', 'invoices', 'webhookEndpoints', 'prices',
            'products', 'paymentMethods',
        ];
        return in_array($segment, $services, true);
    }

    private function staticLabel(StaticCall $call): string
    {
        $class = $call->class instanceof Name ? Ast::lastName($call->class->toString()) : '?';
        return $class . '::' . Ast::callName($call);
    }

    private function finding(FileContext $ctx, Node $call, string $what): RuleFinding
    {
        $line = Ast::line($call);
        return new RuleFinding(
            $line,
            Ast::column($call, $ctx->source),
            "{$what} is called without a surrounding try/catch. A Stripe error (decline, rate limit, "
                . 'network) will throw unhandled.',
            $ctx->snippetAt($line),
        );
    }
}
