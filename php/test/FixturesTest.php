<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor\Tests;

use Dfourn\StripeAuditor\AuditOptions;
use Dfourn\StripeAuditor\AuditResult;
use Dfourn\StripeAuditor\Engine;
use Dfourn\StripeAuditor\Rules\Rules;
use Dfourn\StripeAuditor\Severity;
use PHPUnit\Framework\TestCase;

/** End-to-end checks over the good/bad fixtures, mirroring the TypeScript/Java suites. */
final class FixturesTest extends TestCase
{
    private const BAD = __DIR__ . '/../fixtures/bad';
    private const GOOD = __DIR__ . '/../fixtures/good';

    private static function scan(string $path, ?Severity $threshold = null, array $disable = []): AuditResult
    {
        return (new Engine(Rules::all()))->audit([$path], new AuditOptions(
            threshold: $threshold,
            disable: $disable,
        ));
    }

    /** @return array<string,bool> rule ids that fired for fixtures whose relPath contains $fileSubstr. */
    private static function ruleIdsFor(AuditResult $result, string $fileSubstr): array
    {
        $ids = [];
        foreach ($result->findings as $f) {
            if (str_contains($f->relPath, $fileSubstr)) {
                $ids[$f->ruleId] = true;
            }
        }
        return $ids;
    }

    public function testBadFixturesFireExpectedRules(): void
    {
        $result = self::scan(self::BAD);

        $expectations = [
            'webhook-no-verify.php' => ['STRIPE001'],
            'webhook-parsed-body.php' => ['STRIPE003', 'STRIPE009'],
            'secret-key.php' => ['STRIPE002', 'STRIPE006'],
            'legacy-charge.php' => ['STRIPE005'],
            'no-api-version.php' => ['STRIPE006'],
            'sca-unhandled.php' => ['STRIPE007'],
            'money-float.php' => ['STRIPE008'],
            'pci-card-data.php' => ['STRIPE011'],
        ];

        foreach ($expectations as $file => $expected) {
            $fired = self::ruleIdsFor($result, $file);
            foreach ($expected as $ruleId) {
                $this->assertArrayHasKey(
                    $ruleId,
                    $fired,
                    "{$file} should fire {$ruleId} (fired: " . (implode(', ', array_keys($fired)) ?: 'none') . ')',
                );
            }
        }
    }

    public function testMissingIdempotencyFiresWhereExpected(): void
    {
        $result = self::scan(self::BAD);
        foreach (['secret-key.php', 'legacy-charge.php', 'sca-unhandled.php'] as $file) {
            $this->assertArrayHasKey('STRIPE004', self::ruleIdsFor($result, $file), "{$file} should fire STRIPE004");
        }
    }

    public function testMissingErrorHandlingFiresWhereExpected(): void
    {
        $result = self::scan(self::BAD);
        foreach (['secret-key.php', 'legacy-charge.php', 'sca-unhandled.php'] as $file) {
            $this->assertArrayHasKey('STRIPE010', self::ruleIdsFor($result, $file), "{$file} should fire STRIPE010");
        }
    }

    public function testGoodFixturesAreClean(): void
    {
        $result = self::scan(self::GOOD);
        $detail = implode("\n", array_map(
            static fn ($f) => "  {$f->relPath}:{$f->line} {$f->ruleId} {$f->message}",
            $result->findings,
        ));
        $this->assertSame(0, count($result->findings), "good fixtures should be clean, got:\n{$detail}");
    }

    public function testNonStripeWebhookDoesNotFireStripe001(): void
    {
        $result = self::scan(self::GOOD);
        $this->assertArrayNotHasKey(
            'STRIPE001',
            self::ruleIdsFor($result, 'github-webhook.php'),
            'a GitHub (non-Stripe) webhook handler must not be flagged',
        );
    }

    public function testGenericNumberObjectDoesNotFireStripe011(): void
    {
        $result = self::scan(self::GOOD);
        $this->assertArrayNotHasKey(
            'STRIPE011',
            self::ruleIdsFor($result, 'config-object.php'),
            'a non-card array with number/exp_year must not be flagged as PCI card data',
        );
    }

    public function testThresholdGating(): void
    {
        $high = self::scan(self::BAD . '/legacy-charge.php', Severity::HIGH);
        $this->assertFalse($high->passed, 'legacy-charge has high findings -> fail at high');

        $critical = self::scan(self::BAD . '/legacy-charge.php', Severity::CRITICAL);
        $this->assertTrue($critical->passed, 'no critical findings -> passes at critical threshold');
    }

    public function testDisableOptionRemovesRule(): void
    {
        $with = self::scan(self::BAD . '/no-api-version.php');
        $this->assertArrayHasKey('STRIPE006', self::ruleIdsFor($with, 'no-api-version.php'));

        $without = self::scan(self::BAD . '/no-api-version.php', null, ['STRIPE006']);
        $this->assertArrayNotHasKey('STRIPE006', self::ruleIdsFor($without, 'no-api-version.php'));
    }

    public function testSecretKeyScansNonStripeFilesAndRedacts(): void
    {
        $result = self::scan(self::BAD);
        $secret = array_filter($result->findings, static fn ($f) => $f->ruleId === 'STRIPE002');
        $this->assertGreaterThanOrEqual(1, count($secret), 'secret key should be detected');
        foreach ($secret as $f) {
            $this->assertDoesNotMatchRegularExpression(
                '/sk_live_[A-Za-z0-9]{8,}/',
                $f->snippet ?? '',
                'snippet must not echo the full secret key',
            );
        }
    }

    public function testSummaryCountsMatchFindings(): void
    {
        $result = self::scan(self::BAD);
        $recomputed = 0;
        foreach (Severity::ordered() as $s) {
            $recomputed += $result->summary[$s->wire()] ?? 0;
        }
        $this->assertSame($result->summary['total'], $recomputed);
        $this->assertSame(count($result->findings), $result->summary['total']);
    }
}
