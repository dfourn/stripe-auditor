<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor\Rules;

use Dfourn\StripeAuditor\Ast;
use Dfourn\StripeAuditor\FileContext;
use Dfourn\StripeAuditor\RuleFinding;
use Dfourn\StripeAuditor\Severity;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;

/**
 * STRIPE003: Webhook verified against the parsed (not raw) body.
 * Fires when a file verifies a webhook signature but feeds constructEvent a re-serialized or
 * framework-parsed body (json_encode(...), $request->all(), $request->input(), $_POST) instead of
 * the raw request bytes (php://input / $request->getContent()).
 */
final class Stripe003RawBody extends AbstractRule
{
    public function id(): string
    {
        return 'STRIPE003';
    }

    public function title(): string
    {
        return 'Webhook verified against parsed (not raw) body';
    }

    public function severity(): Severity
    {
        return Severity::CRITICAL;
    }

    public function docs(): string
    {
        return 'https://docs.stripe.com/webhooks#endpoint-instructions';
    }

    public function why(): string
    {
        return 'Signature verification hashes the exact raw request bytes. If the body was already '
            . 'parsed (json_decode) or recovered from a framework array ($request->all()) and '
            . 're-serialized, the bytes differ and constructEvent throws, verification fails for every '
            . 'legitimate event.';
    }

    public function remediation(): string
    {
        return 'Pass the raw request body to constructEvent: $payload = @file_get_contents(\'php://input\') '
            . '(or $request->getContent()). Never pass json_encode($request->all()) or a parsed array.';
    }

    public function check(FileContext $ctx): array
    {
        if (!WebhookShared::verifiesSignature($ctx)) {
            return [];
        }
        $out = [];

        // AST: constructEvent($firstArg, ...) where $firstArg is a parsed/re-serialized body.
        foreach ([...$ctx->find(StaticCall::class), ...$ctx->find(MethodCall::class)] as $call) {
            if (Ast::callName($call) !== 'constructEvent' && Ast::callName($call) !== 'constructEventAsync') {
                continue;
            }
            $first = Ast::argExpr($call->args[0] ?? null);
            if ($first === null) {
                continue;
            }
            if ($this->isParsedBody($first)) {
                $line = Ast::line($call);
                $out[] = new RuleFinding(
                    $line,
                    Ast::column($call, $ctx->source),
                    'constructEvent is called with a parsed / re-serialized body (json_encode, '
                        . '$request->all(), $_POST, ...). It will not byte-match the signature. Pass the '
                        . 'raw request body instead.',
                    $ctx->snippetAt($line),
                );
            }
        }

        return $out;
    }

    private function isParsedBody(\PhpParser\Node $expr): bool
    {
        // json_encode(...) / serialize(...) of the body.
        if ($expr instanceof FuncCall && $expr->name instanceof Name) {
            $fn = $expr->name->toLowerString();
            if ($fn === 'json_encode' || $fn === 'serialize' || $fn === 'http_build_query') {
                return true;
            }
        }
        // $request->all() / ->input() / ->json() / ->toArray() / ->request->all()
        if ($expr instanceof MethodCall) {
            $name = Ast::callName($expr);
            if (in_array($name, ['all', 'input', 'json', 'toArray', 'request'], true)) {
                return true;
            }
        }
        // $_POST / $_REQUEST array access.
        if ($expr instanceof \PhpParser\Node\Expr\ArrayDimFetch
            && $expr->var instanceof \PhpParser\Node\Expr\Variable
            && is_string($expr->var->name)
            && in_array($expr->var->name, ['_POST', '_REQUEST', '_GET'], true)) {
            return true;
        }
        // Bare $_POST / $_REQUEST.
        if ($expr instanceof \PhpParser\Node\Expr\Variable
            && is_string($expr->name)
            && in_array($expr->name, ['_POST', '_REQUEST'], true)) {
            return true;
        }
        return false;
    }
}
