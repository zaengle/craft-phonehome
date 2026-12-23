<?php

namespace zaengle\phonehome\tests\support;

use zaengle\phonehome\services\Report;

/**
 * Gives tests access to the protected collection methods on the Report service, and captures the
 * errors it logs so that skipped and unreadable inputs can be asserted on without a Craft app.
 */
class ReportProbe extends Report
{
    /** @var string[] */
    public array $loggedErrors = [];

    /** @var list<array{string, mixed}> The key and value of every redactIfSensitive() call. */
    public array $redactCalls = [];

    /** Stands in for the npmPath plugin setting, which needs a booted Craft application to read. */
    public ?string $npmPath = null;

    /**
     * @param array<mixed> $declared
     * @param array<mixed>|null $lock
     * @return array<string, array{constraint: string|null, version: string|null}>
     */
    public function mapDependencies(array $declared, ?array $lock): array
    {
        return $this->mapNpmDependencies($declared, $lock);
    }

    public function stripCredentials(?string $value): ?string
    {
        return $this->stripUrlCredentials($value);
    }

    /**
     * @return array<string, mixed>
     */
    public function npmInfo(): array
    {
        return $this->getNpmInfo();
    }

    /**
     * @return array<string, mixed>
     */
    public function phpSection(): array
    {
        return $this->getPhpInfo();
    }

    protected function getConfiguredNpmPath(): ?string
    {
        return $this->npmPath;
    }

    /**
     * Stands in for Craft's Security::redactIfSensitive(), which needs a booted application. It
     * masks values whose name contains one of a few of Craft's default sensitive keywords.
     */
    protected function redactIfSensitive(string $key, mixed $value): mixed
    {
        $this->redactCalls[] = [$key, $value];

        if (is_string($value) && preg_match('/key|pass|secret|token/i', $key) === 1) {
            return str_repeat('•', strlen($value));
        }

        return $value;
    }

    protected function logError(string $message): void
    {
        $this->loggedErrors[] = $message;
    }
}
