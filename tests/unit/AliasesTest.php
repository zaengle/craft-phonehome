<?php

namespace zaengle\phonehome\tests\unit;

use PHPUnit\Framework\TestCase;
use zaengle\phonehome\services\Report;
use zaengle\phonehome\tests\support\ReportProbe;

/**
 * Covers the rewriting of alias values so that the report never discloses absolute server paths.
 */
class AliasesTest extends TestCase
{
    private const ROOT = '/var/www/phonehome-test-root';

    public function testRewritesAliasValues(): void
    {
        $result = (new ReportProbe())->relativiseAliases([
            '@root' => self::ROOT,
            '@webroot' => self::ROOT . '/web',
            '@storage' => self::ROOT . '/storage/',
            '@vendor' => '/opt/shared/vendor',
            '@backupStorage' => '/mnt/shared/acme-prod/storage',
            '@uploadsUrl' => '/uploads',
            '@assetsURL' => '/assets',
            '@windows' => 'C:\\inetpub\\site',
            '@web' => '/',
            '@assetBaseUrl' => 'https://cdn.example.com/assets',
            '@cdn' => '//cdn.example.com/assets',
            '@relative' => 'web/uploads',
            '@nested' => ['@a' => 'b'],
            '@number' => 42,
        ], self::ROOT);

        self::assertSame([
            '@assetBaseUrl' => 'https://cdn.example.com/assets',
            '@assetsURL' => '/assets',
            '@backupStorage' => Report::OUTSIDE_ROOT,
            '@cdn' => '//cdn.example.com/assets',
            '@relative' => 'web/uploads',
            '@root' => '.',
            '@storage' => 'storage',
            '@uploadsUrl' => '/uploads',
            '@vendor' => Report::OUTSIDE_ROOT,
            '@web' => '/',
            '@webroot' => 'web',
            '@windows' => Report::OUTSIDE_ROOT,
        ], $result);
    }

    public function testASiblingThatSharesTheRootsPrefixIsOutsideIt(): void
    {
        $root = sys_get_temp_dir() . '/phonehome-alias-' . bin2hex(random_bytes(4));
        mkdir($root);
        mkdir($root . '-other');

        try {
            $result = (new ReportProbe())->relativiseAliases(['@sibling' => $root . '-other'], $root);
        } finally {
            rmdir($root);
            rmdir($root . '-other');
        }

        self::assertSame(['@sibling' => Report::OUTSIDE_ROOT], $result);
    }

    /**
     * Runs the rewrite in a child PHP process restricted by open_basedir, because open_basedir can
     * only be narrowed at runtime and would otherwise stay narrowed for every later test. The child
     * turns warnings into exceptions the way Craft does, so a warning fails the test.
     */
    public function testAPathOutsideOpenBasedirIsHiddenWithoutAWarning(): void
    {
        $root = sys_get_temp_dir() . '/phonehome-basedir-' . bin2hex(random_bytes(4));
        mkdir($root);

        $code = sprintf(
            'require %s;'
            . ' set_error_handler(function (int $n, string $m) { throw new ErrorException($m, 0, $n); });'
            . ' echo json_encode((new %s())->relativiseAliases(%s, %s));',
            var_export(dirname(__DIR__) . '/bootstrap.php', true),
            ReportProbe::class,
            var_export(['@webroot' => $root . '/web', '@tmp' => '/var/tmp/craft'], true),
            var_export($root, true),
        );

        $command = sprintf(
            '%s -d open_basedir=%s -d error_reporting=%d -d display_errors=stderr -r %s 2>&1',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($root . PATH_SEPARATOR . dirname(__DIR__, 2)),
            E_ALL & ~E_DEPRECATED,
            escapeshellarg($code),
        );

        try {
            exec($command, $output, $status);
        } finally {
            rmdir($root);
        }

        self::assertSame(0, $status, implode("\n", $output));
        self::assertSame(
            ['@tmp' => Report::OUTSIDE_ROOT, '@webroot' => 'web'],
            json_decode((string)end($output), true),
        );
    }

    public function testATrailingSlashOnTheRootMakesNoDifference(): void
    {
        $result = (new ReportProbe())->relativiseAliases(['@webroot' => self::ROOT . '/web'], self::ROOT . '/');

        self::assertSame(['@webroot' => 'web'], $result);
    }

    public function testEveryAbsolutePathIsHiddenWhenTheRootIsUnknown(): void
    {
        $result = (new ReportProbe())->relativiseAliases([
            '@webroot' => '/var/www/site/web',
            '@web' => 'https://example.com',
        ], null);

        self::assertSame([
            '@web' => 'https://example.com',
            '@webroot' => Report::OUTSIDE_ROOT,
        ], $result);
    }
}
