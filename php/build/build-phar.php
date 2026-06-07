<?php

declare(strict_types=1);

/**
 * Build dist/stripe-auditor.phar — a single-file, runnable distributable bundling src/, the
 * production vendor/ tree, and the CLI entry. Run with phar writing enabled:
 *
 *   composer install --no-dev --optimize-autoloader
 *   php -d phar.readonly=0 build/build-phar.php
 *
 * Produces `php dist/stripe-auditor.phar <path...> [options]`.
 */

if (ini_get('phar.readonly')) {
    fwrite(STDERR, "phar.readonly is on; run: php -d phar.readonly=0 build/build-phar.php\n");
    exit(1);
}

$root = dirname(__DIR__);
$dist = $root . '/dist';
if (!is_dir($dist) && !mkdir($dist, 0775, true) && !is_dir($dist)) {
    fwrite(STDERR, "Could not create {$dist}\n");
    exit(1);
}

$pharPath = $dist . '/stripe-auditor.phar';
if (file_exists($pharPath)) {
    unlink($pharPath);
}

$phar = new Phar($pharPath, 0, 'stripe-auditor.phar');
$phar->startBuffering();

// Bundle the source and the production dependency tree.
$phar->buildFromDirectory($root, '#^' . preg_quote($root, '#') . '/(src|vendor)/.*\.php$#');

// Add the CLI entry without its shebang so the stub can include it cleanly.
$bin = (string) file_get_contents($root . '/bin/stripe-auditor');
$bin = (string) preg_replace('/^#![^\n]*\n/', '', $bin, 1);
$phar->addFromString('bin/stripe-auditor.php', $bin);

// The bin entry bootstraps the Composer autoloader itself (it resolves
// __DIR__/../vendor/autoload.php, which lives inside the phar).
$stub = <<<'STUB'
#!/usr/bin/env php
<?php
Phar::mapPhar('stripe-auditor.phar');
require 'phar://stripe-auditor.phar/bin/stripe-auditor.php';
__HALT_COMPILER();
STUB;
$phar->setStub($stub);

$phar->stopBuffering();
@chmod($pharPath, 0755);

printf("Built %s (%d files, %s)\n", $pharPath, count($phar), number_format((int) filesize($pharPath)) . ' bytes');
