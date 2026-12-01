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
            'status_checks' => [['meta' => ['KEY' => 'abc-security-key-123']]],
            'npm' => ['dependencies' => (object)['pkg' => ['constraint' => '^1.0.0', 'version' => '1.0.0']]],
            'count' => 3,
            'flag' => true,
            'nothing' => null,
        ];

        $result = $this->report->redactKnownSecrets($report, ['hunter2hunter2', 'abc-security-key-123', null]);

        self::assertSame('mysql://craft:[redacted]@db/craft', $result['meta']['DSN']);
        self::assertSame('[redacted]', $result['status_checks'][0]['meta']['KEY']);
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

        self::assertSame($report, $this->report->redactKnownSecrets($report, ['Pro', 'prod', '', 'product', 'product']));
        self::assertSame(['v' => 'abc1234 abc1234'], $this->report->redactKnownSecrets(['v' => 'abc1234 abc1234'], ['abc1234']));
    }

    public function testAnOverlappingSecretIsReplacedWhole(): void
    {
        $result = $this->report->redactKnownSecrets(['value' => 'x-secret-value-and-more-y'], ['secret-value', 'secret-value-and-more']);

        self::assertSame('x-[redacted]-y', $result['value']);
    }

    public function testRedactsTheHtmlEscapedSpelling(): void
    {
        $result = $this->report->redactKnownSecrets(['encoded' => 'p&amp;ss&lt;word&gt;1&quot;x&#039;y'], ['p&ss<word>1"x\'y']);

        self::assertSame(['encoded' => '[redacted]'], $result);
    }

    public function testRedactsTheUrlEncodedSpellings(): void
    {
        $secret = 'p@ss w/rd+1&x';

        $result = $this->report->redactKnownSecrets([
            'raw' => 'https://example.com/?key=' . rawurlencode($secret),
            'form' => 'key=' . urlencode($secret) . '&next=1',
        ], [$secret]);

        self::assertSame(['raw' => 'https://example.com/?key=[redacted]', 'form' => 'key=[redacted]&next=1'], $result);
    }

    public function testRedactsTheJsonEscapedSpellings(): void
    {
        $secret = 'quote"back\\slash/é';
        $escaped = substr((string)json_encode($secret), 1, -1);
        $unescaped = substr((string)json_encode($secret, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 1, -1);

        $result = $this->report->redactKnownSecrets([
            'escaped' => '{"password":"' . $escaped . '"}',
            'unescaped' => '{"password":"' . $unescaped . '"}',
        ], [$secret]);

        self::assertSame([
            'escaped' => '{"password":"[redacted]"}',
            'unescaped' => '{"password":"[redacted]"}',
        ], $result);
    }

    /**
     * @dataProvider credentialUrlProvider
     */
    public function testRedactsPasswordsInUrls(string $url, string $expected): void
    {
        self::assertSame(['value' => $expected], $this->report->redactKnownSecrets(['value' => $url], []));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function credentialUrlProvider(): array
    {
        return [
            'redis without a user' => ['redis://:s3cret@cache.internal:6379/0', 'redis://:[redacted]@cache.internal:6379/0'],
            'https with a user' => ['https://user:pw@example.com/x', 'https://user:[redacted]@example.com/x'],
            'a password containing an @' => ['mysql://craft:p@ss@db/craft', 'mysql://craft:[redacted]@db/craft'],
            'auth query parameter' => ['tcp://h:6379?auth=pw', 'tcp://h:6379?auth=[redacted]'],
            'password query parameter' => ['https://h/x?user=a&Password=pw&db=1', 'https://h/x?user=a&Password=[redacted]&db=1'],
            'pass query parameter' => ['https://h/x?PASS=pw#frag', 'https://h/x?PASS=[redacted]#frag'],
            'inside other text' => ['connect to redis://:pw@h then stop', 'connect to redis://:[redacted]@h then stop'],
        ];
    }

    /**
     * @dataProvider ordinaryUrlProvider
     */
    public function testLeavesUrlsWithoutCredentialsUntouched(string $value): void
    {
        self::assertSame(['value' => $value], $this->report->redactKnownSecrets(['value' => $value], ['a-long-secret']));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function ordinaryUrlProvider(): array
    {
        return [
            'plain' => ['https://example.com/path?x=1#y'],
            'with a port' => ['https://example.com:8443/path'],
            'with a user and no password' => ['ssh://git@github.com:22/org/repo.git'],
            'git shorthand' => ['git@github.com:org/repo.git'],
            'an @ in the path' => ['https://example.com:8080/users/@me'],
            'an @ in the query' => ['https://example.com:8080?email=a@b.com'],
            'lookalike parameters' => ['https://example.com/?oauth=x&passage=y&compass=z'],
            'an empty password parameter' => ['https://example.com/?password=&next=1'],
            'not a URL' => ['Version 1.2:3 at 10:30'],
        ];
    }

    public function testCollectsOnlyValuesWhoseNameLooksSensitive(): void
    {
        self::assertSame(['smtp-secret-value', 'api-key-value'], $this->report->sensitiveValues([
            'host' => 'smtp.example.com',
            'password' => 'smtp-secret-value',
            'apiKey' => 'api-key-value',
            'emptyPassword' => '',
            'tokenCount' => 3,
            'username' => 'craft',
        ]));
    }

    public function testNoSecretsLeavesTheReportUntouched(): void
    {
        $report = ['value' => 'anything'];

        self::assertSame($report, $this->report->redactKnownSecrets($report, [null, null]));
    }
}
