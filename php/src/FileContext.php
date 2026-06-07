<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor;

use PhpParser\Node;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\Use_;
use PhpParser\Node\Stmt\UseUse;
use PhpParser\NodeFinder;

/**
 * Everything a rule needs about a single file, parsed once and shared.
 * Derived properties are computed lazily and memoized. Mirrors the TS / Java {@code FileContext}.
 */
final class FileContext
{
    /** @var list<string> */
    private readonly array $lines;

    private ?bool $usesStripe = null;
    private ?bool $importsBrowserSdk = null;
    /** @var array<string, bool>|null Stripe short class name => true, for imports gating. */
    private ?array $stripeImportedTypes = null;
    private bool $stripeNamespaceUse = false;
    private readonly NodeFinder $finder;

    /**
     * @param Node\Stmt[]|null $ast Parsed statements, or null if the file failed to parse.
     */
    public function __construct(
        public readonly string $path,
        public readonly string $relPath,
        public readonly string $source,
        public readonly ?array $ast,
    ) {
        $this->lines = explode("\n", $source);
        $this->finder = new NodeFinder();
    }

    /** @return list<string> */
    public function lines(): array
    {
        return $this->lines;
    }

    /** 1-based line access; returns "" if out of range. */
    public function lineAt(int $line): string
    {
        return $this->lines[$line - 1] ?? '';
    }

    /** Trimmed source of a line, suitable as a finding snippet. */
    public function snippetAt(int $line): string
    {
        $s = trim($this->lineAt($line));
        return strlen($s) > 160 ? substr($s, 0, 157) . '...' : $s;
    }

    /**
     * Find all AST nodes of a given class. Returns [] if the file did not parse.
     *
     * @template T of Node
     * @param class-string<T> $class
     * @return list<T>
     */
    public function find(string $class): array
    {
        if ($this->ast === null) {
            return [];
        }
        /** @var list<T> */
        return $this->finder->findInstanceOf($this->ast, $class);
    }

    /**
     * True if the file imports or references the Stripe SDK.
     * Signals: a `use Stripe\...` import, a `\Stripe\...` reference, a `$stripe->...->...(` call,
     * or constructing a StripeClient.
     */
    public function usesStripe(): bool
    {
        if ($this->usesStripe === null) {
            $s = $this->source;
            $importsStripe = (bool) preg_match('/\buse\s+Stripe\\\\/', $s)
                || (bool) preg_match('/\\\\?Stripe\\\\(StripeClient|Stripe|Webhook|PaymentIntent|Charge|Customer)/', $s);
            $usesCall = (bool) preg_match('/\$\w+->[a-zA-Z]+->[a-zA-Z]+\s*\(/', $s)
                || (bool) preg_match('/\bnew\s+\\\\?Stripe\\\\StripeClient\b/', $s)
                || (bool) preg_match('/\\\\?Stripe\\\\Stripe::/', $s);
            $this->usesStripe = $importsStripe || $usesCall;
        }
        return $this->usesStripe;
    }

    /** True if the file imports the browser/JS publishable-key world (kept for parity; rarely true in PHP). */
    public function importsBrowserSdk(): bool
    {
        if ($this->importsBrowserSdk === null) {
            $this->importsBrowserSdk = str_contains($this->source, '@stripe/stripe-js');
        }
        return $this->importsBrowserSdk;
    }

    /**
     * True if {@code $shortName} is actually imported from the {@code Stripe\} namespace (an explicit
     * `use Stripe\Charge;` or `use Stripe\Charge as Foo;`, or a `use Stripe;`/`use Stripe\Service`
     * namespace import). Lets rules distinguish Stripe's Charge/Customer/etc. from a same-named
     * domain class, mirroring the Java {@code importsStripeType}.
     */
    public function importsStripeType(string $shortName): bool
    {
        $this->computeImports();
        if ($this->stripeNamespaceUse) {
            return true;
        }
        return isset($this->stripeImportedTypes[$shortName]);
    }

    private function computeImports(): void
    {
        if ($this->stripeImportedTypes !== null) {
            return;
        }
        $this->stripeImportedTypes = [];

        // Explicit `use Stripe\Foo;` / `use Stripe\Foo as Bar;`.
        foreach ($this->find(Use_::class) as $use) {
            foreach ($use->uses as $u) {
                $this->recordUse($u);
            }
        }
        // Grouped `use Stripe\{Foo, Bar};`.
        foreach ($this->find(GroupUse::class) as $group) {
            $prefix = $group->prefix->toString();
            if (!str_starts_with($prefix, 'Stripe')) {
                continue;
            }
            foreach ($group->uses as $u) {
                $alias = $u->alias?->toString() ?? $this->lastSegment($u->name->toString());
                $this->stripeImportedTypes[$alias] = true;
            }
        }

        // `\Stripe\Charge::create(...)` fully-qualified usage anywhere also counts the type as Stripe.
        if (preg_match_all('/\\\\?Stripe\\\\([A-Z]\w+)\b/', $this->source, $m)) {
            foreach ($m[1] as $name) {
                $this->stripeImportedTypes[$name] = true;
            }
        }
    }

    private function recordUse(UseUse $u): void
    {
        $name = $u->name->toString();
        if (!str_starts_with($name, 'Stripe')) {
            return;
        }
        // `use Stripe;` or `use Stripe\Service;` (a namespace, not a class) — treat as wildcard.
        if ($name === 'Stripe') {
            $this->stripeNamespaceUse = true;
            return;
        }
        $alias = $u->alias?->toString() ?? $this->lastSegment($name);
        $this->stripeImportedTypes[$alias] = true;
    }

    private function lastSegment(string $fqcn): string
    {
        $pos = strrpos($fqcn, '\\');
        return $pos === false ? $fqcn : substr($fqcn, $pos + 1);
    }
}
