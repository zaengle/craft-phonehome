<?php

namespace zaengle\phonehome\statuschecks;

use Illuminate\Queue\Failed\CountableFailedJobProvider;
use Illuminate\Support\Facades\Queue;
use Throwable;
use zaengle\phonehome\enums\StatusCheck;
use zaengle\phonehome\models\Settings;
use zaengle\phonehome\models\StatusCheckResult;
use zaengle\phonehome\PhoneHome;

class QueueStatusCheck implements StatusCheckInterface
{
    public static function getName(): string
    {
        return 'Queue Status';
    }

    public static function getDescription(): string
    {
        return 'Monitors the queue for failed, delayed, and pending jobs against configurable thresholds';
    }

    /**
     * Counts jobs on the site's default queue connection, across all of its queues, and failed jobs
     * from Laravel's failed job store. A count that cannot be read is `null`. The check is then
     * `unknown`, unless the counts that could be read already call for a warning or worse.
     *
     * The arguments are for tests.
     */
    public static function check(?object $queue = null, ?object $failer = null, ?Settings $settings = null): StatusCheckResult
    {
        $settings ??= PhoneHome::getInstance()->getSettings();
        $errors = [];

        $counts = ['delayed' => null, 'waiting' => null, 'failed' => null, 'reserved' => null];

        try {
            $queue ??= Queue::connection();

            // The database, Redis and SQS drivers have these. They are not on Laravel's contract.
            if (method_exists($queue, 'totalPendingSize')) {
                $counts['delayed'] = (int)$queue->totalDelayedSize();
                $counts['waiting'] = (int)$queue->totalPendingSize();
                $counts['reserved'] = (int)$queue->totalReservedSize();
            } else {
                $errors[] = sprintf('Job counts are unavailable for this queue driver (%s).', $queue::class);
            }
        } catch (Throwable $e) {
            // Only the class: a connection error message can carry the connection's credentials
            $errors[] = sprintf('The queue could not be read (%s).', $e::class);
        }

        try {
            $failer ??= app('queue.failer');

            if ($failer instanceof CountableFailedJobProvider) {
                $counts['failed'] = (int)$failer->count();
            } else {
                $errors[] = sprintf('Failed jobs cannot be counted (%s).', $failer::class);
            }
        } catch (Throwable $e) {
            $errors[] = sprintf('Failed jobs could not be read (%s).', $e::class);
        }

        $status = self::getStatus($counts['failed'], $counts['delayed'], $counts['waiting'], $settings);

        if ($errors !== [] && $status === StatusCheck::OK) {
            $status = StatusCheck::UNKNOWN;
        }

        return new StatusCheckResult([
            'name' => self::getName(),
            'status' => $status,
            'description' => self::getDescription(),
            'meta' => $counts + [
                'thresholds' => [
                    'failed' => [
                        'warning' => $settings->getQueueFailedWarningThreshold(),
                        'critical' => $settings->getQueueFailedCriticalThreshold(),
                    ],
                    'delayed' => [
                        'warning' => $settings->getQueueDelayedWarningThreshold(),
                        'critical' => $settings->getQueueDelayedCriticalThreshold(),
                    ],
                    // The `pending` thresholds are compared against `meta.waiting`,
                    // which is what Craft's CP labels "Pending"
                    'pending' => [
                        'warning' => $settings->getQueuePendingWarningThreshold(),
                        'critical' => $settings->getQueuePendingCriticalThreshold(),
                    ],
                ],
            ] + ($errors === [] ? [] : ['error' => implode(' ', $errors)]),
        ]);
    }

    protected static function getStatus(?int $failed, ?int $delayed, ?int $waiting, Settings $settings): StatusCheck
    {
        $statuses = [
            self::getFailedJobsStatus($failed ?? 0, $settings),
            self::getDelayedJobsStatus($delayed ?? 0, $settings),
            self::getPendingJobsStatus($waiting ?? 0, $settings),
        ];

        // CRITICAL takes precedence, then WARNING, then OK
        if (in_array(StatusCheck::CRITICAL, $statuses, true)) {
            return StatusCheck::CRITICAL;
        }

        if (in_array(StatusCheck::WARNING, $statuses, true)) {
            return StatusCheck::WARNING;
        }

        return StatusCheck::OK;
    }

    protected static function getFailedJobsStatus(int $failed, Settings $settings): StatusCheck
    {
        return self::compareToThresholds(
            $failed,
            $settings->getQueueFailedWarningThreshold(),
            $settings->getQueueFailedCriticalThreshold(),
        );
    }

    protected static function getDelayedJobsStatus(int $delayed, Settings $settings): StatusCheck
    {
        return self::compareToThresholds(
            $delayed,
            $settings->getQueueDelayedWarningThreshold(),
            $settings->getQueueDelayedCriticalThreshold(),
        );
    }

    protected static function getPendingJobsStatus(int $waiting, Settings $settings): StatusCheck
    {
        return self::compareToThresholds(
            $waiting,
            $settings->getQueuePendingWarningThreshold(),
            $settings->getQueuePendingCriticalThreshold(),
        );
    }

    /**
     * A threshold of 0 disables that level, so an unset env var can't pin the check
     * to WARNING or CRITICAL permanently.
     */
    protected static function compareToThresholds(int $count, int $warning, int $critical): StatusCheck
    {
        if ($critical > 0 && $count >= $critical) {
            return StatusCheck::CRITICAL;
        }

        if ($warning > 0 && $count >= $warning) {
            return StatusCheck::WARNING;
        }

        return StatusCheck::OK;
    }
}
