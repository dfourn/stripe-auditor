<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor\Reporters;

use Dfourn\StripeAuditor\AuditResult;
use Dfourn\StripeAuditor\Rules\Rules;
use Dfourn\StripeAuditor\Severity;
use Dfourn\StripeAuditor\Version;

/** SARIF 2.1.0 output for GitHub code scanning. Mirrors the TypeScript / Java SARIF reporters. */
final class SarifReporter implements Reporter
{
    public function render(AuditResult $result, bool $color): string
    {
        $driverRules = [];
        foreach (Rules::all() as $r) {
            $driverRules[] = [
                'id' => $r->id(),
                'name' => preg_replace('/\s+/', '', $r->title()),
                'shortDescription' => ['text' => $r->title()],
                'fullDescription' => ['text' => $r->why()],
                'helpUri' => $r->docs(),
                'help' => ['text' => $r->why() . "\n\nRemediation: " . $r->remediation()],
                'defaultConfiguration' => ['level' => self::level($r->severity())],
                'properties' => ['severity' => $r->severity()->wire()],
            ];
        }

        $results = [];
        foreach ($result->findings as $f) {
            $results[] = [
                'ruleId' => $f->ruleId,
                'level' => self::level($f->severity),
                'message' => ['text' => $f->message],
                'locations' => [[
                    'physicalLocation' => [
                        'artifactLocation' => ['uri' => $f->relPath],
                        'region' => [
                            'startLine' => max(1, $f->line),
                            'startColumn' => max(1, $f->column),
                        ],
                    ],
                ]],
                'properties' => [
                    'severity' => $f->severity->wire(),
                    'remediation' => $f->remediation,
                ],
            ];
        }

        $sarif = [
            '$schema' => 'https://raw.githubusercontent.com/oasis-tcs/sarif-spec/master/Schemata/sarif-schema-2.1.0.json',
            'version' => '2.1.0',
            'runs' => [[
                'tool' => [
                    'driver' => [
                        'name' => 'stripe-auditor-php',
                        'informationUri' => 'https://github.com/dfourn/stripe-auditor',
                        'version' => Version::VERSION,
                        'rules' => $driverRules,
                    ],
                ],
                'results' => $results,
            ]],
        ];

        $json = json_encode($sarif, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return '{}';
        }
        return (string) preg_replace_callback(
            '/^( +)/m',
            static fn (array $m): string => str_repeat(' ', intdiv(strlen($m[1]), 4) * 2),
            $json,
        );
    }

    private static function level(Severity $s): string
    {
        return match ($s) {
            Severity::CRITICAL, Severity::HIGH => 'error',
            Severity::MEDIUM => 'warning',
            default => 'note',
        };
    }
}
