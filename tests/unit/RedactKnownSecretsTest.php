<?php

namespace zaengle\phonehome\tests\unit;

use PHPUnit\Framework\TestCase;
use stdClass;
use zaengle\phonehome\tests\support\ReportProbe;

/**
 * Covers the report-wide backstop that removes known secret values wherever they appear.
 */
class RedactKnownSecretsTest extends TestCase
{
    private ReportProbe $report;

    protected function setUp(): void
    {
        $this->report = new ReportProbe();
    }

    public function testReplacesSecretsInNestedStringValues(): void
    {
        $report = [
            'meta' => ['DSN' => 'mysql://craft:hunter2hunter2@db/craft'],
            'system' => ['php' => ['info' => ['Environment' => ['KEY' => 'abc-security-key-123']]]],
            'npm' => ['dependencies' => (object)['pkg' => ['constraint' => '^1.0.0', 'version' => '1.0.0']]],
            'count' => 3,
            'flag' => true,
            'nothing' => null,
        ];

        $result = $this->report->redactKnownSecrets($report, ['hunter2hunter2', 'abc-security-key-123', null]);

        self::assertSame('mysql://craft:[redacted]@db/craft', $result['meta']['DSN']);
        self::assertSame('[redacted]', $result['system']['php']['info']['Environment']['KEY']);
        self::assertInstanceOf(stdClass::class, $result['npm']['dependencies']);
        self::assertSame('^1.0.0', $result['npm']['dependencies']->pkg['constraint']);
        self::assertSame(3, $result['count']);
        self::assertTrue($result['flag']);
        self::assertNull($result['nothing']);
    }

    public function testAnEmptyPlainObjectStaysAnObject(): void
    {
        $result = $this->report->redactKnownSecrets(['deps' => (object)[]], ['a-long-secret']);

        self::assertInstanceOf(stdClass::class, $result['deps']);
        self::assertSame('{"deps":{}}', json_encode($result));
    }

    public function testIgnoresSecretsShorterThanTheMinimum(): void
    {
        $report = ['environment' => 'production', 'craft_edition' => 'Pro'];

        self::assertSame($report, $this->report->redactKnownSecrets($report, ['Pro', 'prod', '', 'product']));
    }

    public function testAnOverlappingSecretIsReplacedWhole(): void
    {
        $result = $this->report->redactKnownSecrets(['value' => 'x-secret-value-and-more-y'], ['secret-value', 'secret-value-and-more']);

        self::assertSame('x-[redacted]-y', $result['value']);
    }

    public function testRedactsTheSpellingsPhpInfoProduces(): void
    {
        $result = $this->report->redactKnownSecrets([
            'encoded' => 'p&amp;ss&lt;word&gt;1&quot;x&#039;y',
            'quote as space' => 'p&amp;ss&lt;word&gt;1&quot;x y',
        ], ['p&ss<word>1"x\'y']);

        self::assertSame(['encoded' => '[redacted]', 'quote as space' => '[redacted]'], $result);
    }

    public function testNoSecretsLeavesTheReportUntouched(): void
    {
        $report = ['value' => 'anything'];

        self::assertSame($report, $this->report->redactKnownSecrets($report, [null, null]));
    }
}
