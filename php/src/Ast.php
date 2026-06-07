<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayItem;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;

/** Small helpers over nikic/php-parser nodes. Mirrors the Java/TS {@code Ast} helpers. */
final class Ast
{
    private function __construct()
    {
    }

    /** 1-based line of a node, or 1 if unknown. */
    public static function line(Node $n): int
    {
        $line = $n->getStartLine();
        return $line > 0 ? $line : 1;
    }

    /** 1-based column of a node, or 1 if unknown (best-effort from token positions). */
    public static function column(Node $n, string $source): int
    {
        $pos = $n->getStartFilePos();
        if ($pos < 0) {
            return 1;
        }
        $lineStart = strrpos(substr($source, 0, $pos), "\n");
        $col = $lineStart === false ? $pos : $pos - $lineStart - 1;
        return $col + 1;
    }

    /** The method/function name of a static or instance call, or "" if dynamic. */
    public static function callName(Node $call): string
    {
        if ($call instanceof MethodCall || $call instanceof StaticCall) {
            if ($call->name instanceof Identifier) {
                return $call->name->toString();
            }
        }
        return '';
    }

    /**
     * Render a (possibly chained) method/static call receiver path to a dotted, lower-irrelevant
     * string. For {@code $stripe->paymentIntents->create(...)} returns
     * "paymentIntents.create"; for {@code Charge::create(...)} returns "Charge.create".
     */
    public static function calleePath(Node $call): ?string
    {
        if ($call instanceof StaticCall) {
            $class = $call->class instanceof Node\Name ? self::lastName($call->class->toString()) : '?';
            return $class . '.' . self::callName($call);
        }
        if ($call instanceof MethodCall) {
            $recv = self::receiverPath($call->var);
            $name = self::callName($call);
            return $recv === null ? $name : $recv . '.' . $name;
        }
        return null;
    }

    /** Render the receiver expression chain to a dotted string (property fetches only). */
    private static function receiverPath(Node $expr): ?string
    {
        if ($expr instanceof Node\Expr\Variable) {
            return is_string($expr->name) ? '$' . $expr->name : '$?';
        }
        if ($expr instanceof Node\Expr\PropertyFetch && $expr->name instanceof Identifier) {
            $base = self::receiverPath($expr->var);
            return $base === null ? $expr->name->toString() : $base . '.' . $expr->name->toString();
        }
        if ($expr instanceof MethodCall) {
            $base = self::receiverPath($expr->var);
            $name = self::callName($expr);
            return $base === null ? $name : $base . '.' . $name;
        }
        return null;
    }

    /**
     * Does a dotted callee path end with the given method chain, ignoring the receiver? e.g.
     * matchChain("$client.paymentIntents.create", ["paymentIntents","create"]) === true.
     *
     * @param list<string> $chain
     */
    public static function matchChain(?string $callee, array $chain): bool
    {
        if ($callee === null) {
            return false;
        }
        $parts = explode('.', $callee);
        if (count($parts) < count($chain)) {
            return false;
        }
        $tail = array_slice($parts, count($parts) - count($chain));
        foreach ($chain as $i => $seg) {
            if ($tail[$i] !== $seg) {
                return false;
            }
        }
        return true;
    }

    public static function lastName(string $fqcn): string
    {
        $pos = strrpos($fqcn, '\\');
        return $pos === false ? $fqcn : substr($fqcn, $pos + 1);
    }

    /**
     * Find an array item by its string key in an Array_ node.
     */
    public static function arrayItemByKey(?Node $node, string $key): ?ArrayItem
    {
        if (!$node instanceof Array_) {
            return null;
        }
        foreach ($node->items as $item) {
            if ($item instanceof ArrayItem
                && $item->key instanceof String_
                && $item->key->value === $key) {
                return $item;
            }
        }
        return null;
    }

    public static function hasArrayKey(?Node $node, string $key): bool
    {
        return self::arrayItemByKey($node, $key) !== null;
    }

    /** The underlying expression of a call argument, or null. */
    public static function argExpr(Arg|Node\VariadicPlaceholder|null $arg): ?Node
    {
        return $arg instanceof Arg ? $arg->value : null;
    }
}
