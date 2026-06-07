<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor\Rules;

use Dfourn\StripeAuditor\Ast;
use Dfourn\StripeAuditor\FileContext;
use Dfourn\StripeAuditor\RuleFinding;
use Dfourn\StripeAuditor\Severity;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrayItem;
use PhpParser\Node\Expr\BinaryOp\Mul;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\Node\NodeAbstract;
use PhpParser\Node\Scalar\DNumber;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;

/**
 * STRIPE008: Money handled as a float / zero-decimal currency bug.
 * Two signals on an amount-bearing array key ('amount', 'unit_amount', 'amount_total'):
 *  (a) a float literal value (e.g. 'amount' => 9.99);
 *  (b) a `* 100` conversion or floatval(...) used as the amount, which over-charges zero-decimal
 *      currencies (JPY, KRW) by 100x and introduces floating-point money.
 */
final class Stripe008MoneyFloat extends AbstractRule
{
    public function id(): string
    {
        return 'STRIPE008';
    }

    public function title(): string
    {
        return 'Money as float / zero-decimal currency bug';
    }

    public function severity(): Severity
    {
        return Severity::HIGH;
    }

    public function docs(): string
    {
        return 'https://docs.stripe.com/currencies#zero-decimal';
    }

    public function why(): string
    {
        return 'Stripe amounts are integers in the smallest currency unit, cents for USD, but whole '
            . 'units for zero-decimal currencies like JPY/KRW. 9.99 is rejected; multiplying a JPY price '
            . 'by 100 overcharges 100x. Floats also cause rounding errors in money math.';
    }

    public function remediation(): string
    {
        return 'Keep money as integer minor units. Convert to Stripe amounts with a currency-aware '
            . 'helper that does NOT multiply zero-decimal currencies by 100. Never use floats for '
            . 'monetary values.';
    }

    public function check(FileContext $ctx): array
    {
        $out = [];
        $finder = new NodeFinder();

        foreach ($ctx->find(ArrayItem::class) as $item) {
            if (!$item->key instanceof String_ || !$this->isAmountKey($item->key->value)) {
                continue;
            }
            $value = $item->value;
            $key = $item->key->value;
            $line = Ast::line($item);
            $col = Ast::column($item, $ctx->source);

            // (a) a float literal: 'amount' => 9.99
            if ($value instanceof DNumber) {
                $out[] = new RuleFinding(
                    $line,
                    $col,
                    "'{$key}' is a non-integer ({$value->value}). Stripe amounts must be integers in the "
                        . 'smallest currency unit.',
                    $ctx->snippetAt($line),
                );
                continue;
            }

            // (b) contains `* 100`
            if ($this->containsTimes100($value, $finder)) {
                $out[] = new RuleFinding(
                    $line,
                    $col,
                    "'{$key}' multiplies by 100, which over-charges zero-decimal currencies (JPY, KRW) by "
                        . '100x. Use a currency-aware conversion.',
                    $ctx->snippetAt($line),
                );
                continue;
            }

            // (b) contains floatval(...) / (float) cast
            if ($this->containsFloat($value, $finder)) {
                $out[] = new RuleFinding(
                    $line,
                    $col,
                    "'{$key}' is derived from a float (floatval / (float) cast), introducing floating-point "
                        . 'money. Keep amounts as integer minor units.',
                    $ctx->snippetAt($line),
                );
            }
        }

        return $out;
    }

    private function isAmountKey(string $key): bool
    {
        return $key === 'amount'
            || $key === 'unit_amount'
            || $key === 'amount_total'
            || str_contains($key, 'amount');
    }

    private function containsTimes100(Node $node, NodeFinder $finder): bool
    {
        foreach ($finder->findInstanceOf([$node], Mul::class) as $mul) {
            /** @var Mul $mul */
            if ($this->isHundred($mul->left) || $this->isHundred($mul->right)) {
                return true;
            }
        }
        return false;
    }

    private function isHundred(Node $n): bool
    {
        return $n instanceof Node\Scalar\LNumber && $n->value === 100;
    }

    private function containsFloat(Node $node, NodeFinder $finder): bool
    {
        foreach ($finder->findInstanceOf([$node], FuncCall::class) as $fn) {
            /** @var FuncCall $fn */
            if ($fn->name instanceof Name && $fn->name->toLowerString() === 'floatval') {
                return true;
            }
        }
        foreach ($finder->findInstanceOf([$node], Node\Expr\Cast\Double::class) as $_) {
            return true;
        }
        return false;
    }
}
