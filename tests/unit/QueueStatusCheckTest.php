<?php

namespace zaengle\phonehome\tests\unit;

use Illuminate\Queue\Failed\CountableFailedJobProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use zaengle\phonehome\enums\StatusCheck;
use zaengle\phonehome\statuschecks\QueueStatusCheck;
use zaengle\phonehome\tests\support\SettingsProbe;

class QueueStatusCheckTest extends TestCase
{
    public function testCountsComeFromEveryQueueAndTheFailedJobStore(): void
    {
        $result = $this->check($this->queue(1, 2, 3), $this->failer(4));

        self::assertSame(StatusCheck::WARNING, $result->status);
        self::assertSame(1, $result->meta['waiting']);
        self::assertSame(2, $result->meta['delayed']);
        self::assertSame(3, $result->meta['reserved']);
        self::assertSame(4, $result->meta['failed']);
    }

    public function testADriverWithoutCountsIsUnknownRatherThanOk(): void
    {
        $result = $this->check(new \stdClass(), $this->failer(0));

        self::assertSame(StatusCheck::UNKNOWN, $result->status);
        self::assertNull($result->meta['waiting']);
        self::assertStringContainsString('stdClass', $result->meta['error']);
    }

    public function testAProblemAmongTheKnownCountsIsStillReported(): void
    {
        $result = $this->check(new \stdClass(), $this->failer(6));

        self::assertSame(StatusCheck::CRITICAL, $result->status);
    }

    public function testAQueueThatCannotBeReadIsUnknownAndKeepsItsMessageOut(): void
    {
        $queue = new class() {
            public function totalPendingSize(): int
            {
                throw new RuntimeException('redis://user:hunter2@host refused');
            }

            public function totalDelayedSize(): int
            {
                return 0;
            }

            public function totalReservedSize(): int
            {
                return 0;
            }
        };

        $result = $this->check($queue, $this->failer(0));

        self::assertSame(StatusCheck::UNKNOWN, $result->status);
        self::assertStringNotContainsString('hunter2', json_encode($result->meta, JSON_THROW_ON_ERROR));
    }

    private function check(object $queue, object $failer): \zaengle\phonehome\models\StatusCheckResult
    {
        return QueueStatusCheck::check($queue, $failer, new SettingsProbe());
    }

    private function queue(int $pending, int $delayed, int $reserved): object
    {
        return new class($pending, $delayed, $reserved) {
            public function __construct(private int $pending, private int $delayed, private int $reserved)
            {
            }

            public function totalPendingSize(): int
            {
                return $this->pending;
            }

            public function totalDelayedSize(): int
            {
                return $this->delayed;
            }

            public function totalReservedSize(): int
            {
                return $this->reserved;
            }
        };
    }

    private function failer(int $count): CountableFailedJobProvider
    {
        return new class($count) implements CountableFailedJobProvider {
            public function __construct(private int $total)
            {
            }

            public function count($connection = null, $queue = null)
            {
                return $this->total;
            }
        };
    }
}
