<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor\Rules;

use Dfourn\StripeAuditor\Ast;
use Dfourn\StripeAuditor\FileContext;
use Dfourn\StripeAuditor\RuleFinding;
use Dfourn\StripeAuditor\Severity;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Name;

/**
 * STRIPE006: No pinned Stripe API version.
 * Flags `new \Stripe\StripeClient(...)` whose config array lacks a `stripe_version`, when the file
 * also never calls \Stripe\Stripe::setApiVersion(...). The stripe-php SDK otherwise follows the
 * account's default API version, which can change silently.
 */
final class Stripe006PinnedApiVersion extends AbstractRule
{
    public function id(): string
    {
        return 'STRIPE006';
    }

    public function title(): string
    {
        return 'No pinned Stripe API version';
    }

    public function severity(): Severity
    {
        return Severity::HIGH;
    }

    public function docs(): string
    {
        return 'https://docs.stripe.com/api/versioning';
    }

    public function why(): string
    {
        return 'Without an explicit API version the SDK uses your account\'s default API version. If '
            . 'that default changes, response shapes and behavior can shift under running code with no '
            . 'deploy, silent, hard-to-diagnose breakage.';
    }

    public function remediation(): string
    {
        return 'Pin the version explicitly: new \\Stripe\\StripeClient([\'api_key\' => $key, '
            . '\'stripe_version\' => \'2024-06-20\']) (or \\Stripe\\Stripe::setApiVersion(\'2024-06-20\')). '
            . 'Upgrade intentionally.';
    }

    public function check(FileContext $ctx): array
    {
        // A file-wide setApiVersion call covers the whole file.
        if (preg_match('/Stripe\s*::\s*setApiVersion\s*\(/', $ctx->source)) {
            return [];
        }

        $out = [];
        foreach ($ctx->find(New_::class) as $new) {
            if (!$new->class instanceof Name) {
                continue;
            }
            if (Ast::lastName($new->class->toString()) !== 'StripeClient') {
                continue;
            }
            $config = Ast::argExpr($new->args[0] ?? null);
            // A non-array config (a bare api-key string or a variable) cannot pin the version inline.
            $hasVersion = $config instanceof Array_ && Ast::hasArrayKey($config, 'stripe_version');
            if (!$hasVersion) {
                $line = Ast::line($new);
                $out[] = new RuleFinding(
                    $line,
                    Ast::column($new, $ctx->source),
                    'new StripeClient(...) does not pin a stripe_version and the file never calls '
                        . 'Stripe::setApiVersion. The SDK will follow the account default, which can change '
                        . 'silently.',
                    $ctx->snippetAt($line),
                );
            }
        }
        return $out;
    }
}
