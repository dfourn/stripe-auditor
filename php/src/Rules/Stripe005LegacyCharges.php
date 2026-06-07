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
 * STRIPE005: Legacy Charges API used for a new payment.
 * Precise: a Charge::create(...) or $client->charges->create(...) call. The Charges API predates
 * SCA / 3D Secure.
 */
final class Stripe005LegacyCharges extends AbstractRule
{
    public function id(): string
    {
        return 'STRIPE005';
    }

    public function title(): string
    {
        return 'Legacy Charges API used for a new payment';
    }

    public function severity(): Severity
    {
        return Severity::HIGH;
    }

    public function docs(): string
    {
        return 'https://docs.stripe.com/payments/payment-intents/migration/charges';
    }

    public function why(): string
    {
        return 'The Charges API does not support Strong Customer Authentication (SCA / 3D Secure). '
            . 'SCA-required cards (EEA/UK) are declined, and you lose dynamic authentication everywhere. '
            . 'Charges is legacy for new card payments.';
    }

    public function remediation(): string
    {
        return 'Use the Payment Intents API, which handles SCA/3DS and the full lifecycle: '
            . 'PaymentIntent::create([\'amount\' => $amount, \'currency\' => $currency, '
            . '\'automatic_payment_methods\' => [\'enabled\' => true]]). Prefer Checkout / Payment Element.';
    }

    public function check(FileContext $ctx): array
    {
        $out = [];

        foreach ($ctx->find(StaticCall::class) as $call) {
            if (Ast::callName($call) !== 'create' || !$call->class instanceof Name) {
                continue;
            }
            if (Ast::lastName($call->class->toString()) === 'Charge' && $ctx->importsStripeType('Charge')) {
                $out[] = $this->finding($ctx, $call, 'Charge::create');
            }
        }

        foreach ($ctx->find(MethodCall::class) as $call) {
            if (Ast::matchChain(Ast::calleePath($call), ['charges', 'create'])) {
                $out[] = $this->finding($ctx, $call, 'charges->create');
            }
        }

        return $out;
    }

    private function finding(FileContext $ctx, \PhpParser\Node $call, string $what): RuleFinding
    {
        $line = Ast::line($call);
        return new RuleFinding(
            $line,
            Ast::column($call, $ctx->source),
            "{$what} uses the legacy Charges API, which does not support SCA / 3D Secure. "
                . 'Use PaymentIntent::create instead.',
            $ctx->snippetAt($line),
        );
    }
}
