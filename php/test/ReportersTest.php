<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor\Tests;

use Dfourn\StripeAuditor\AuditOptions;
use Dfourn\StripeAuditor\AuditResult;
use Dfourn\StripeAuditor\Engine;
use Dfourn\StripeAuditor\Reporters\JsonReporter;
use Dfourn\StripeAuditor\Reporters\SarifReporter;
use Dfourn\StripeAuditor\Reporters\TerminalReporter;
use Dfourn\StripeAuditor\Rules\Rules;
use Dfourn\StripeAuditor\Severity;
use PHPUnit\Framework\TestCase;

/** Reporter output shape, mirroring the TypeScript reporters suite. */
final class ReportersTest extends TestCase
{
    private const BAD = __DIR__ . '/../fixtures/bad';
    private const GOOD = __DIR__ . '/../fixtures/good';

    private static function scan(string $path, ?Severity $threshold): AuditResult
    {
        return (new Engine(Rules::all()))->audit([$path], new AuditOptions(threshold: $threshold));
    }

    public function testJsonReporterEmitsStableShape(): void
    {
        $result = self::scan(self::BAD, Severity::HIGH);
        $json = json_decode((new JsonReporter())->render($result, false), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('stripe-auditor-php', $json['tool']);
        $this->assertIsString($json['version']);
        $this->assertFalse($json['passed']);
        $this->assertIsArray($json['findings']);
        $this->assertCount($json['summary']['total'], $json['findings']);

        foreach (['ruleId', 'title', 'severity', 'message', 'line', 'column', 'remediation', 'docs'] as $key) {
            $this->assertArrayHasKey($key, $json['findings'][0], "finding should have '{$key}'");
        }
    }

    public function testSarifReporterEmitsSarif210(): void
    {
        $result = self::scan(self::BAD, Severity::HIGH);
        $sarif = json_decode((new SarifReporter())->render($result, false), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('2.1.0', $sarif['version']);
        $run = $sarif['runs'][0];
        $this->assertSame('stripe-auditor-php', $run['tool']['driver']['name']);
        $this->assertGreaterThanOrEqual(11, count($run['tool']['driver']['rules']), 'all rules declared');
        $this->assertCount(count($result->findings), $run['results']);

        $r = $run['results'][0];
        $this->assertContains($r['level'], ['error', 'warning', 'note']);
        $this->assertGreaterThanOrEqual(1, $r['locations'][0]['physicalLocation']['region']['startLine']);
    }

    public function testTerminalReporterRendersVerdictWithoutColor(): void
    {
        $result = self::scan(self::BAD, Severity::HIGH);
        $text = (new TerminalReporter())->render($result, false);

        $this->assertMatchesRegularExpression('/Stripe Integration Auditor/', $text);
        $this->assertMatchesRegularExpression('/STRIPE/', $text);
        $this->assertMatchesRegularExpression('/Threshold: high -> FAILED/', $text);
        $this->assertStringNotContainsString("\033[", $text, 'no ANSI codes when color disabled');
    }

    public function testTerminalReporterReportsCleanRun(): void
    {
        $result = self::scan(self::GOOD, Severity::HIGH);
        $text = (new TerminalReporter())->render($result, false);
        $this->assertMatchesRegularExpression('/no findings/', $text);
    }
}
