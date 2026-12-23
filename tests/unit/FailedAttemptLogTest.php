<?php

namespace zaengle\phonehome\tests\unit;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use zaengle\phonehome\tests\support\ArrayCache;
use zaengle\phonehome\helpers\FailedAttemptLog;
use zaengle\phonehome\tests\support\FailingCache;
use zaengle\phonehome\tests\support\RecordingCache;
use zaengle\phonehome\tests\support\RefusingCache;

/**
 * Covers the throttling of log lines about failed authentication attempts.
 */
class FailedAttemptLogTest extends TestCase
{
    private const IP = '203.0.113.5';
    private const OTHER_IP = '198.51.100.7';

    private int $now = 1_000_000;

    private RecordingCache $cache;

    protected function setUp(): void
    {
        $this->cache = new RecordingCache();
    }

    private function log(?ArrayCache $cache = null): FailedAttemptLog
    {
        return new FailedAttemptLog($cache ?? $this->cache, fn(): int => $this->now);
    }

    public function testLogsAtMostOncePerIntervalForEachAddress(): void
    {
        $log = $this->log();

        self::assertTrue($log->shouldLog(self::IP));
        self::assertFalse($log->shouldLog(self::IP));
        self::assertTrue($log->shouldLog(self::OTHER_IP));

        $this->now += FailedAttemptLog::LOG_INTERVAL - 1;
        self::assertFalse($log->shouldLog(self::IP));

        $this->now += 1;
        self::assertTrue($log->shouldLog(self::IP));
        self::assertFalse($log->shouldLog(self::IP));
    }

    public function testThrottlingIsSharedAcrossRequests(): void
    {
        self::assertTrue($this->log()->shouldLog(self::IP));
        self::assertFalse($this->log()->shouldLog(self::IP));
    }

    public function testConfigProblemsAreLoggedAtMostOncePerInterval(): void
    {
        $log = $this->log();

        self::assertTrue($log->shouldLogConfigProblem('short-token'));
        self::assertFalse($log->shouldLogConfigProblem('short-token'));
        self::assertTrue($log->shouldLog(self::IP), 'A configuration problem does not throttle failed attempts.');

        $this->now += FailedAttemptLog::LOG_INTERVAL;
        self::assertTrue($log->shouldLogConfigProblem('short-token'));
    }

    public function testACacheThatThrowsFailsOpenAndReportsTheError(): void
    {
        $log = $this->log(new FailingCache());

        self::assertFalse($log->shouldLog(self::IP));
        self::assertFalse($log->shouldLogConfigProblem('short-token'));
        self::assertInstanceOf(RuntimeException::class, $log->failed());
        self::assertSame('The cache is unavailable.', $log->failed()->getMessage());
    }

    public function testACacheThatDoesNotStoreReportsTheError(): void
    {
        $log = $this->log(new RefusingCache());

        self::assertFalse($log->shouldLog(self::IP));
        self::assertNotNull($log->failed());
    }

    public function testAWorkingCacheReportsNoFailure(): void
    {
        $log = $this->log();
        $log->shouldLog(self::IP);
        $log->shouldLog(self::IP);

        self::assertNull($log->failed());
    }

    public function testAddressesAreHashedInCacheKeys(): void
    {
        $this->log()->shouldLog(self::IP);

        self::assertSame([FailedAttemptLog::KEY_PREFIX . 'ip:' . hash('sha256', self::IP)], $this->cache->keys);
        self::assertStringNotContainsString(self::IP, FailedAttemptLog::key('ip', self::IP));
    }

    public function testEveryKeyIsWrittenWithATtl(): void
    {
        $log = $this->log();
        $log->shouldLog(self::IP);
        $log->shouldLogConfigProblem('short-token');

        self::assertSame([FailedAttemptLog::LOG_INTERVAL, FailedAttemptLog::LOG_INTERVAL], $this->cache->durations);
    }
}
