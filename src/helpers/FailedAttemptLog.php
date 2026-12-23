<?php

namespace zaengle\phonehome\helpers;

use Closure;
use Illuminate\Contracts\Cache\Repository;
use Throwable;

/**
 * Decides when a log line about a failed authentication attempt may be written, so that repeated
 * failures do not flood the log.
 *
 * The cache and the clock are passed in so that every branch can be tested without a booted Craft
 * application. Each entry stores its own expiry time, read against the clock, and is also written
 * with a cache TTL so that no key outlives its purpose.
 *
 * If the cache cannot be used, nothing is logged through it, and failed() reports the problem so
 * the caller can log that instead.
 */
class FailedAttemptLog
{
    /**
     * @var int Seconds during which at most one log line is written per address, or per configuration problem.
     */
    public const LOG_INTERVAL = 300;

    /**
     * @var string The prefix of every cache key this class writes.
     */
    public const KEY_PREFIX = 'phonehome:failed-auth:';

    /**
     * @var Closure(): int
     */
    private Closure $clock;

    private ?Throwable $failure = null;

    /**
     * @param Repository $cache The cache that records when each line was last written
     * @param (Closure(): int)|null $clock Returns the current Unix time. Defaults to time().
     */
    public function __construct(
        private Repository $cache,
        ?Closure $clock = null,
    ) {
        $this->clock = $clock ?? fn(): int => time();
    }

    /**
     * Whether a log line about a failed attempt from this address may be written now. Returns true
     * at most once per LOG_INTERVAL for each address, and false when the cache cannot be used.
     */
    public function shouldLog(string $ip): bool
    {
        return $this->throttle(self::key('ip', $ip));
    }

    /**
     * Whether a log line about a problem with the site's own configuration, named by $problem, may be
     * written now. Returns true at most once per LOG_INTERVAL for each problem, whatever the address,
     * and false when the cache cannot be used.
     */
    public function shouldLogConfigProblem(string $problem): bool
    {
        return $this->throttle(self::KEY_PREFIX . 'config:' . $problem);
    }

    /**
     * Returns the first cache error met, or null when the cache has worked.
     */
    public function failed(): ?Throwable
    {
        return $this->failure;
    }

    /**
     * Builds the cache key for an entry about an address. The address is hashed, so it never
     * appears in a cache key.
     */
    public static function key(string $kind, string $ip): string
    {
        return self::KEY_PREFIX . $kind . ':' . hash('sha256', $ip);
    }

    private function throttle(string $key): bool
    {
        $now = ($this->clock)();

        try {
            $value = $this->cache->get($key);
        } catch (Throwable $e) {
            $this->failure ??= $e;

            return false;
        }

        $until = is_array($value) && is_int($value['until'] ?? null) ? $value['until'] : null;

        if ($until !== null && $until > $now) {
            return false;
        }

        try {
            if ($this->cache->set($key, ['until' => $now + self::LOG_INTERVAL], self::LOG_INTERVAL)) {
                return true;
            }

            $this->failure ??= new \RuntimeException("The cache did not store $key.");
        } catch (Throwable $e) {
            $this->failure ??= $e;
        }

        return false;
    }
}
