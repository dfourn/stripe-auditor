<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor\Rules;

use Dfourn\StripeAuditor\FileContext;

/**
 * Shared heuristics for the webhook rules (STRIPE001, STRIPE003, STRIPE009).
 * All file-local; cross-file dataflow is out of scope for v0. Adapted to the stripe-php SDK
 * ({@code \Stripe\Webhook::constructEvent(...)}) and common PHP/framework request idioms.
 */
final class WebhookShared
{
    private function __construct()
    {
    }

    /** Does this file call \Stripe\Webhook::constructEvent / constructEventAsync? */
    public static function verifiesSignature(FileContext $ctx): bool
    {
        return (bool) preg_match('/\b(Webhook\s*::|::)\s*constructEvent(Async)?\s*\(/', $ctx->source)
            || (bool) preg_match('/\bWebhook::constructEvent/', $ctx->source);
    }

    /** Does the file read the Stripe-Signature header in any common PHP form? */
    public static function readsSignatureHeader(FileContext $ctx): bool
    {
        return (bool) preg_match('/HTTP_STRIPE_SIGNATURE|stripe-signature|Stripe-Signature/i', $ctx->source);
    }

    /**
     * Heuristic: does this file look like a Stripe webhook handler?
     *
     * Strong, Stripe-specific signals fire on their own; weaker signals (a "webhook" route string
     * or a generic $event->type) only count inside an HTTP-handler context.
     */
    public static function looksLikeWebhookHandler(FileContext $ctx): bool
    {
        $s = $ctx->source;

        $strong = [
            '/constructEvent/',
            '/HTTP_STRIPE_SIGNATURE|Stripe-Signature|stripe-signature/i',
            '/[\'"](payment_intent|checkout\.session|invoice|charge|customer|subscription|setup_intent|payout)\.[a-z_.]+[\'"]/',
        ];
        foreach ($strong as $re) {
            if (preg_match($re, $s)) {
                return true;
            }
        }

        // Weaker signals only count inside an HTTP-handler context.
        $httpContext = (bool) preg_match('/\$(_POST|_SERVER|request|req)\b/i', $s)
            && (bool) preg_match('/->(input|all|getContent|json|post|header|getBody)\s*\(|php:\/\/input|Route::(post|put|patch)|#\[Route|@Route/i', $s);
        if (!$httpContext) {
            return false;
        }

        $webhookRoute = (bool) preg_match('/[\'"][^\'"\n]*webhook[^\'"\n]*[\'"]/i', $s);
        $eventType = (bool) preg_match('/\$\w+\s*->\s*type\b|\[[\'"]type[\'"]\]/', $s);
        return $webhookRoute || $eventType;
    }

    /**
     * Is this file actually associated with Stripe? Guards the webhook rules from firing on
     * unrelated webhook handlers (e.g. a GitHub webhook).
     */
    public static function isStripeAssociated(FileContext $ctx): bool
    {
        $s = $ctx->source;
        return $ctx->usesStripe()
            || self::verifiesSignature($ctx)
            || (bool) preg_match('/HTTP_STRIPE_SIGNATURE|Stripe-Signature|stripe-signature/i', $s)
            || (bool) preg_match('/[\'"][^\'"\n]*\bstripe\b[^\'"\n]*[\'"]/i', $s)
            || (bool) preg_match('/[\'"](payment_intent|checkout\.session|invoice|charge|customer|subscription|setup_intent|payout)\.[a-z_.]+[\'"]/', $s);
    }

    /** Does the handler delegate verification to a helper/service whose name contains "verif"? */
    public static function delegatesVerification(FileContext $ctx): bool
    {
        return (bool) preg_match('/->\s*[a-zA-Z_]*verif[a-zA-Z_]*\s*\(|::\s*[a-zA-Z_]*verif[a-zA-Z_]*\s*\(/i', $ctx->source);
    }

    /**
     * Heuristic: does the file de-duplicate webhook events on event->id?
     */
    public static function dedupesOnEventId(FileContext $ctx): bool
    {
        $s = $ctx->source;
        $usesEventId = (bool) preg_match('/\$\w+\s*->\s*id\b|\[[\'"]id[\'"]\]/', $s)
            && (bool) preg_match('/\$event\b|->\s*type\b/', $s);
        $dedupeMarker = (bool) preg_match('/already[_\s]?(processed|handled|seen)|isDuplicate|duplicate|processedEvents|seenEvents|idempoten|hasProcessed|wasProcessed/i', $s);
        if ($usesEventId && $dedupeMarker) {
            return true;
        }
        if ($usesEventId && preg_match('/findOne|firstWhere|where\s*\(|insert|create|->get\(|->set\(|exists|->has\(|save|upsert|SELECT|INSERT/i', $s)) {
            return true;
        }
        return false;
    }

    /** The line number of the first webhook-handler signal, for reporting. */
    public static function firstHandlerLine(FileContext $ctx): int
    {
        $patterns = [
            '/switch\s*\(\s*\$\w+\s*->\s*type\s*\)/',
            '/\$\w+\s*->\s*type\b/',
            '/[\'"][^\'"]*webhook[^\'"]*[\'"]/i',
            '/[\'"](payment_intent|checkout\.session|invoice|charge|customer|subscription|setup_intent|payout)\.[a-z_.]+[\'"]/',
            '/constructEvent/',
        ];
        foreach ($ctx->lines() as $i => $line) {
            foreach ($patterns as $re) {
                if (preg_match($re, $line)) {
                    return $i + 1;
                }
            }
        }
        return 1;
    }
}
