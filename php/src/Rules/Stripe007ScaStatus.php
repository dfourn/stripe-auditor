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
 * STRIPE007: Unhandled SCA / PaymentIntent status.
 * Heuristic: a PaymentIntent create/confirm exists, but the file never inspects ->status against
 * requires_action / requires_confirmation / succeeded, implying success is assumed.
 */
final class Stripe007ScaStatus extends AbstractRule
{
    public function id(): string
    {
        return 'STRIPE007';
    }

    public function title(): string
    {
        return 'Unhandled SCA / PaymentIntent status';
    }

    public function severity(): Severity
    {
        return Severity::HIGH;
    }

    public function docs(): string
    {
        return 'https://docs.stripe.com/payments/paymentintents/lifecycle';
    }

    public function why(): string
    {
        return 'A PaymentIntent is not necessarily \'succeeded\' after create/confirm; it can be '
            . '\'requires_action\' (3DS needed). Treating create-without-error as \'paid\' means SCA '
            . 'cards never complete, customers are not charged, and orders are wrongly fulfilled.';
    }

    public function remediation(): string
    {
        return 'Branch on $paymentIntent->status. On requires_action / requires_confirmation, return '
            . 'client_secret to the client and complete authentication (Payment Element); only treat '
            . '\'succeeded\' as paid. Prefer automatic_payment_methods.';
    }

    public function check(FileContext $ctx): array
    {
        // Find PaymentIntent create/confirm calls (static or fluent).
        $calls = [];
        foreach ($ctx->find(StaticCall::class) as $call) {
            $name = Ast::callName($call);
            if (($name === 'create' || $name === 'confirm')
                && $call->class instanceof Name
                && Ast::lastName($call->class->toString()) === 'PaymentIntent'
                && $ctx->importsStripeType('PaymentIntent')) {
                $calls[] = $call;
            }
        }
        foreach ($ctx->find(MethodCall::class) as $call) {
            $callee = Ast::calleePath($call);
            if (Ast::matchChain($callee, ['paymentIntents', 'create'])
                || Ast::matchChain($callee, ['paymentIntents', 'confirm'])) {
                $calls[] = $call;
            }
        }
        if ($calls === []) {
            return [];
        }

        // If the file inspects a status anywhere, assume the flow is handled.
        $handlesStatus = preg_match('/->\s*status\b|\[[\'"]status[\'"]\]|getStatus\s*\(/', $ctx->source)
            && preg_match('/requires_action|requires_confirmation|requires_payment_method|succeeded|next_action/', $ctx->source);
        if ($handlesStatus) {
            return [];
        }

        // Report the earliest such call.
        usort($calls, static fn ($a, $b) => Ast::line($a) <=> Ast::line($b));
        $first = $calls[0];
        $line = Ast::line($first);
        return [new RuleFinding(
            $line,
            Ast::column($first, $ctx->source),
            'PaymentIntent created/confirmed but the file never checks ->status (e.g. requires_action). '
                . 'Success is assumed; SCA cards will not complete.',
            $ctx->snippetAt($line),
        )];
    }
}
