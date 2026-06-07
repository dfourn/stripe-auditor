<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor\Rules;

use Dfourn\StripeAuditor\Ast;
use Dfourn\StripeAuditor\FileContext;
use Dfourn\StripeAuditor\RuleFinding;
use Dfourn\StripeAuditor\Severity;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayItem;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\String_;

/**
 * STRIPE011: Possible raw card data handling (PCI).
 * Heuristic: a raw card array ({ number, cvc/expiry }) constructed in server code, or
 * variables / array keys naming raw PAN/CVC fields. Gated on usesStripe by the engine; reports
 * each distinct identifier once, and matches exact card-field names (not substrings like cvcCount).
 */
final class Stripe011PciCardData extends AbstractRule
{
    private const CARD_NAMES = [
        'cardnumber', 'card_number', 'cardno', 'ccnum', 'ccnumber', 'pan',
        'cvc', 'cvv', 'cvc2', 'cvv2', 'cardcvc', 'cardcvv', 'securitycode',
    ];

    public function id(): string
    {
        return 'STRIPE011';
    }

    public function title(): string
    {
        return 'Possible raw card data handling (PCI)';
    }

    public function severity(): Severity
    {
        return Severity::HIGH;
    }

    public function docs(): string
    {
        return 'https://docs.stripe.com/security/guide#validating-pci-compliance';
    }

    public function why(): string
    {
        return 'If raw card numbers/CVC touch your servers, you fall into the most burdensome PCI DSS '
            . 'scope (SAQ D) and risk leaking card data via logs. Stripe\'s client-side tokenization '
            . 'exists so raw card data never reaches your backend.';
    }

    public function remediation(): string
    {
        return 'Never send raw card numbers/CVC to your server or to the API from your server. Collect '
            . 'cards with Stripe.js / Elements / Payment Element on the client; your server only sees '
            . 'pm_.../tok_.... Never log card fields.';
    }

    public function check(FileContext $ctx): array
    {
        if ($ctx->ast === null) {
            return [];
        }
        $out = [];
        $seenNames = [];      // dedupe per identifier
        $seenObjectLines = []; // one finding per distinct card array

        // (a) a raw card array: number + (cvc/cvv, or BOTH exp_month and exp_year).
        foreach ($ctx->find(Array_::class) as $arr) {
            $hasNumber = Ast::hasArrayKey($arr, 'number');
            $hasCvc = Ast::hasArrayKey($arr, 'cvc') || Ast::hasArrayKey($arr, 'cvv');
            $hasExpMonth = Ast::hasArrayKey($arr, 'exp_month');
            $hasExpYear = Ast::hasArrayKey($arr, 'exp_year');
            $line = Ast::line($arr);
            if ($hasNumber && ($hasCvc || ($hasExpMonth && $hasExpYear)) && !isset($seenObjectLines[$line])) {
                $seenObjectLines[$line] = true;
                $out[] = new RuleFinding(
                    $line,
                    Ast::column($arr, $ctx->source),
                    'A raw card array (number + cvc/expiry) is constructed in server code. Raw card data '
                        . 'must be tokenized client-side via Stripe.js, never assembled on the server.',
                    $ctx->snippetAt($line),
                );
            }
        }

        // (b) variables, parameters, and string array keys that name raw card fields.
        $consider = function (string $name, \PhpParser\Node $node) use (&$seenNames, &$out, $ctx): void {
            if (!$this->isRawCardName($name) || isset($seenNames[$name])) {
                return;
            }
            $seenNames[$name] = true;
            $line = Ast::line($node);
            $out[] = new RuleFinding(
                $line,
                Ast::column($node, $ctx->source),
                "Variable/field '{$name}' suggests raw card data on the server. Collect cards "
                    . 'client-side with Stripe.js and never store/log PAN or CVC.',
                $ctx->snippetAt($line),
            );
        };

        foreach ($ctx->find(Variable::class) as $var) {
            if (is_string($var->name)) {
                $consider($var->name, $var);
            }
        }
        foreach ($ctx->find(Param::class) as $param) {
            if ($param->var instanceof Variable && is_string($param->var->name)) {
                $consider($param->var->name, $param);
            }
        }
        foreach ($ctx->find(ArrayItem::class) as $item) {
            if ($item->key instanceof String_) {
                $consider($item->key->value, $item);
            }
        }

        return $out;
    }

    private function isRawCardName(string $name): bool
    {
        return in_array(strtolower($name), self::CARD_NAMES, true);
    }
}
