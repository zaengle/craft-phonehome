<?php

namespace zaengle\phonehome\services;

use Composer\InstalledVersions;
use Craft;
use CraftCms\Aliases\Aliases;
use CraftCms\Cms\Cms;
use CraftCms\Cms\Database\ConnectionConfig;
use CraftCms\Cms\Edition;
use CraftCms\Cms\Support\Composer;
use CraftCms\Cms\Support\Env;
use CraftCms\Cms\Support\Facades\Images;
use CraftCms\Cms\Support\Facades\Plugins;
use CraftCms\Cms\Support\Facades\ProjectConfig;
use CraftCms\Cms\Support\PHP;
use CraftCms\Cms\Support\Security;
use CraftCms\Cms\Update\Updates;
use Illuminate\Support\Facades\DB;
use OutOfBoundsException;
use Throwable;
use yii\base\Arrayable;
use zaengle\phonehome\enums\NpmStatus;
use zaengle\phonehome\events\RegisterStatusChecksEvent;
use zaengle\phonehome\helpers\RevisionResolver;
use zaengle\phonehome\PhoneHome;
use zaengle\phonehome\statuschecks\QueueStatusCheck;
use zaengle\phonehome\statuschecks\StatusCheckInterface;
use function CraftCms\Cms\normalizeVersion;

/**
 * Report service
 *
 * @property-read array $imageDriverInfo
 * @property-read array $modulesInfo
 * @property-read array $pluginsInfo
 * @property-read array $databaseInfo
 * @property-read array $metaInfo
 * @property-read array $systemInfo
 * @property-read array $updatesInfo
 * @property-read array $npmInfo
 * @property-read array $info
 */
class Report
{
    /**
     * @var int How many parent directories above @root to search for package.json. One level covers
     * the common Craft layout where the CMS lives in a subdirectory of the repository.
     */
    public const NPM_MANIFEST_SEARCH_DEPTH = 3;

    /**
     * @var string[] InnoDB row formats subject to the 8126-byte row-size limit. A table in one of
     * these can reject a column that DYNAMIC would accept, which surfaces only as a failed Craft
     * migration part-way through an upgrade -- by which point the database is half-migrated.
     */
    public const AT_RISK_ROW_FORMATS = ['Compact', 'Redundant'];

    /**
     * @var int How many at-risk table names to report. The count is always exact; the list is
     * bounded so a large legacy database cannot bloat every report it sends.
     */
    public const MAX_ROW_FORMAT_TABLES = 25;

    /**
     * @var int Secrets shorter than this are not redacted by the report-wide backstop, because
     * replacing a short string everywhere it occurs would corrupt unrelated values.
     */
    public const REDACT_MIN_SECRET_LENGTH = 8;

    /**
     * @var string This is what an absolute alias path outside the project root is reported as.
     */
    public const OUTSIDE_ROOT = '(outside project root)';

    /**
     * @var string[] The names of Laravel config entries whose values are secrets, such as `app.key`,
     * `database.connections.mysql.password` or `services.ses.secret`.
     */
    public const SECRET_CONFIG_KEYS = [
        'access_key',
        'api_key',
        'client_secret',
        'key',
        'password',
        'previous_keys',
        'secret',
        'secret_key',
        'token',
    ];

    /**
     * @var string[] The top-level keys of the default report, in the order they are reported. They
     * are the fields that the Phone Home dashboard and the site verification runner read, plus
     * `api_version`, which every consumer needs to interpret the rest.
     */
    public const SLIM_KEYS = [
        'api_version',
        'build_id',
        'timestamp',
        'php_version',
        'craft_version',
        'craft_edition',
        'ip_address',
        'environment',
        'dev_mode',
        'composer_lock_updated',
        'revision',
        'npm',
        'system',
        'plugins',
        'modules',
        'updates',
        'features',
        'status_checks',
        'verification',
        'verification_coverage',
    ];

    /**
     * @var string[] The keys of `system` in the default report.
     */
    public const SLIM_SYSTEM_KEYS = ['os', 'database'];

    /**
     * Builds the report.
     *
     * By default the report carries only SLIM_KEYS, with `system` reduced to SLIM_SYSTEM_KEYS. The
     * full report, which adds `meta` and the rest of `system`, is returned only when the site sets
     * `fullReport` in `config/craft/phonehome.php`. No request parameter can turn it on. Both shapes go
     * through the same redaction.
     *
     * @param bool $expandPhpInfo Ignored. phpinfo() output is no longer reported, and the parameter
     * is kept only so that existing callers keep working.
     */
    public function getInfo(bool $expandPhpInfo = false): array
    {
        $full = $this->fullReportEnabled();
        $report = [];

        foreach ($this->sectionBuilders() as $key => $build) {
            if ($full || in_array($key, self::SLIM_KEYS, true)) {
                $report[$key] = $build($full);
            }
        }

        return $this->redactKnownSecrets($report, $this->knownSecrets());
    }

    /**
     * Whether the site has opted in to the full report. Overridable so that both shapes can be
     * exercised without a booted Craft application.
     */
    protected function fullReportEnabled(): bool
    {
        return PhoneHome::$plugin->getSettings()->getFullReport();
    }

    /**
     * The builder for each top-level section of the full report, in the order they are reported.
     * A builder is called only when its section is included, so the default report never collects
     * the sections it leaves out. Each builder is passed whether the full report is being built.
     *
     * @return array<string, callable(bool): mixed>
     */
    protected function sectionBuilders(): array
    {
        return [
            'api_version' => fn() => PhoneHome::getApiVersion(),
            'build_id' => fn() => Craft::$app->config->general->buildId,
            'timestamp' => fn() => date('c'),
            'php_version' => fn() => PHP::version(),
            'craft_version' => fn() => Cms::version(),
            'craft_edition' => fn() => $this->getCraftEdition(),
            // The connecting address, not one taken from a proxy header
            'ip_address' => fn() => request()->server('REMOTE_ADDR') ?? 'unknown',
            'environment' => fn() => Env::get('CRAFT_ENVIRONMENT') ?? 'unknown',
            'dev_mode' => fn() => app()->hasDebugModeEnabled(),
            'composer_lock_updated' => fn() => $this->fileUpdatedAt(app(Composer::class)->getLockPath()),
            'revision' => fn() => $this->getRevisionInfo(),
            'npm' => fn() => $this->getNpmInfo(),
            'system' => fn(bool $full) => $this->getSystemInfo($full),
            'plugins' => fn() => $this->getPluginsInfo(),
            'modules' => fn() => $this->getModulesInfo(),
            'updates' => fn() => $this->getUpdatesInfo(),
            'features' => fn() => PhoneHome::$plugin->features->collect(),
            'meta' => fn() => $this->getMetaInfo(),
            'status_checks' => fn() => $this->getStatusChecks(),
            'verification' => fn() => PhoneHome::$plugin->verification->getManifest(),
            'verification_coverage' => fn() => PhoneHome::$plugin->verification->getCoverage(),
        ];
    }

    /**
     * The secrets this site holds that must never appear in a report, whatever section they leak
     * through. Overridable so the redaction can be exercised without a booted Craft application.
     *
     * Each source is read on its own, so a component that is missing or fails to load only loses
     * its own secrets and never breaks the report.
     *
     * @return list<string|null>
     */
    protected function knownSecrets(): array
    {
        $secrets = [PhoneHome::$plugin->getSettings()->getToken()];

        $sources = [
            'the security key' => fn() => [Craft::$app->getConfig()->getGeneral()->securityKey],
            'the Laravel config secrets' => fn() => $this->configSecrets($this->laravelConfig()),
            'the Redis passwords' => fn() => $this->redisPasswords(),
            'the mail transport secrets' => fn() => $this->mailTransportSecrets(),
            'the sensitive additional environment values' => fn() => $this->sensitiveValues(array_map(
                fn(string $key) => Env::get($key),
                $this->additionalEnvKeys(),
            )),
        ];

        foreach ($sources as $label => $source) {
            try {
                array_push($secrets, ...array_values($source()));
            } catch (Throwable $e) {
                $this->logError("Could not read $label to redact: " . $e->getMessage());
            }
        }

        return array_values(array_map(fn($secret) => is_string($secret) ? $secret : null, $secrets));
    }

    /**
     * Craft 6 keeps the app key, database, Redis, mail and service credentials in Laravel's config.
     * Overridable so the redaction can be exercised without a booted Craft application.
     *
     * @return array<mixed>
     */
    protected function laravelConfig(): array
    {
        return config()->all();
    }

    /**
     * Collects the secrets found anywhere in Laravel's config: the values of SECRET_CONFIG_KEYS, and
     * the password of any connection URL.
     *
     * A key such as `app.key` is often written as `base64:…`, so the encoded part is returned as well.
     *
     * @param array<mixed> $config
     * @return list<string>
     */
    protected function configSecrets(array $config, bool $secret = false): array
    {
        $secrets = [];

        foreach ($config as $name => $value) {
            $isSecret = $secret || in_array($name, self::SECRET_CONFIG_KEYS, true);

            if (is_array($value)) {
                array_push($secrets, ...$this->configSecrets($value, $isSecret));
                continue;
            }

            if (!is_string($value) || $value === '') {
                continue;
            }

            if ($isSecret) {
                $secrets[] = $value;

                if (str_starts_with($value, 'base64:')) {
                    $secrets[] = substr($value, 7);
                }
            } elseif ($name === 'url') {
                $password = parse_url($value, PHP_URL_PASS);

                if (is_string($password)) {
                    array_push($secrets, $password, rawurldecode($password));
                }
            }
        }

        return $secrets;
    }

    /**
     * The passwords of the Redis connections the cache and session components use, and of a
     * standalone `redis` component. A component that is not backed by Redis contributes nothing.
     *
     * The session component is read only once something else has loaded it, or from its config
     * array, so that building the report never starts a session.
     *
     * @return list<mixed>
     */
    protected function redisPasswords(): array
    {
        $candidates = [Craft::$app->getCache()];

        if (Craft::$app->has('redis')) {
            $candidates[] = Craft::$app->get('redis', false);
        }

        if (Craft::$app->has('session', true)) {
            $candidates[] = Craft::$app->get('session', false);
        } else {
            $candidates[] = Craft::$app->getComponents(true)['session'] ?? null;
        }

        return array_map(fn($candidate) => $this->redisPasswordOf($candidate), $candidates);
    }

    /**
     * Reads the password from a `yii\redis\Connection`, from a component that holds one in its
     * `redis` property, or from such a component's config array. The yii2-redis package is not a
     * dependency of this plugin, so its classes are matched by name.
     */
    private function redisPasswordOf(mixed $component, int $depth = 0): mixed
    {
        if ($depth > 2) {
            return null;
        }

        if (is_object($component)) {
            if (is_a($component, 'yii\redis\Connection')) {
                return get_object_vars($component)['password'] ?? null;
            }

            return isset($component->redis) ? $this->redisPasswordOf($component->redis, $depth + 1) : null;
        }

        if (is_array($component)) {
            $class = $component['class'] ?? $component['__class'] ?? null;

            if (is_string($class) && is_a($class, 'yii\redis\Connection', true)) {
                return $component['password'] ?? null;
            }

            return isset($component['redis']) ? $this->redisPasswordOf($component['redis'], $depth + 1) : null;
        }

        // A string names another component, such as the default `redis` connection.
        if (is_string($component) && $component !== '' && Craft::$app->has($component)) {
            return $this->redisPasswordOf(Craft::$app->get($component, false), $depth + 1);
        }

        return null;
    }

    /**
     * The secret values in the system email transport's settings, such as the SMTP or Gmail
     * password or a transport plugin's API key, resolved from any environment variable reference.
     * Which settings count as secret is decided by name, the same way Craft decides it.
     *
     * @return list<string>
     */
    protected function mailTransportSecrets(): array
    {
        $settings = ProjectConfig::get('email.transportSettings');

        return $this->sensitiveValues(array_map(
            fn($value) => is_string($value) ? Env::parse($value) : $value,
            $settings ?? [],
        ));
    }

    /**
     * @return list<string>
     */
    protected function additionalEnvKeys(): array
    {
        $keys = PhoneHome::$plugin->getSettings()->getFileOnlySetting('additionalEnvKeys');

        return array_values(array_map('trim', array_filter($keys, fn($key) => is_string($key) && trim($key) !== '')));
    }

    /**
     * Returns the string values whose name Craft considers sensitive, using the same name check as
     * redactIfSensitive(), so that a value reported elsewhere under another name is caught too.
     *
     * @param array<mixed> $values Values keyed by name
     * @return list<string>
     */
    public function sensitiveValues(array $values): array
    {
        $sensitive = [];

        foreach ($values as $name => $value) {
            if (is_string($value) && $value !== '' && $this->redactIfSensitive((string)$name, $value) !== $value) {
                $sensitive[] = $value;
            }
        }

        return $sensitive;
    }

    /**
     * Replaces every occurrence of a known secret in the report's string values with `[redacted]`,
     * and then the password in any URL that carries one.
     *
     * This is a backstop behind the redaction each section already does, for a secret that turns up
     * somewhere nobody expected, such as an alias, an environment value or a status check's meta.
     * Each secret is also matched in its URL-encoded, HTML-escaped and JSON-escaped spellings.
     * Secrets shorter than REDACT_MIN_SECRET_LENGTH are ignored, so a trivial value such as an empty
     * or one-word database password cannot mangle unrelated parts of the report.
     *
     * @param array<mixed> $report
     * @param array<string|null> $secrets
     * @return array<mixed>
     */
    public function redactKnownSecrets(array $report, array $secrets): array
    {
        $secrets = array_values(array_unique(array_filter(
            $secrets,
            fn($secret) => is_string($secret) && strlen($secret) >= self::REDACT_MIN_SECRET_LENGTH,
        )));

        $spellings = [];

        foreach ($secrets as $secret) {
            $spellings[] = $secret;
            $spellings[] = rawurlencode($secret);
            $spellings[] = urlencode($secret);
            $spellings[] = htmlspecialchars($secret, ENT_QUOTES);

            foreach ([0, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE] as $flags) {
                $json = json_encode($secret, $flags);

                if (is_string($json)) {
                    $spellings[] = substr($json, 1, -1);
                }
            }
        }

        $spellings = array_values(array_unique($spellings));

        // Longest first, so a secret that contains another is replaced whole.
        usort($spellings, fn(string $a, string $b) => strlen($b) <=> strlen($a));

        return $this->redactValue($report, $spellings);
    }

    /**
     * Replaces the password in a URL's userinfo, as in `scheme://user:password@host`, and the value
     * of an `auth`, `password` or `pass` query parameter, with `[redacted]`. The scheme, user name,
     * host and every other part of the URL are kept, and a URL without credentials is unchanged.
     */
    public function redactUrlPasswords(string $value): string
    {
        if (!str_contains($value, '://') && !str_contains($value, '=')) {
            return $value;
        }

        // The password runs to the last @ before the path, query or fragment, so that a password
        // containing an @ is replaced in full.
        $value = preg_replace(
            '#([a-z][a-z0-9+.\-]*://[^\s:/?\#@]*:)[^\s/?\#]+@#i',
            '$1[redacted]@',
            $value,
        ) ?? $value;

        return preg_replace(
            '#([?&;](?:auth|password|pass)=)[^&;\#\s]+#i',
            '$1[redacted]',
            $value,
        ) ?? $value;
    }

    /**
     * @param string[] $secrets
     */
    private function redactValue(mixed $value, array $secrets): mixed
    {
        if (is_string($value)) {
            return $this->redactUrlPasswords(str_replace($secrets, '[redacted]', $value));
        }

        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = $this->redactValue($item, $secrets);
            }

            return $value;
        }

        // Plain objects are how the report forces an empty map to encode as {} rather than [], so
        // they are walked and rebuilt as objects. Models are walked through the same toArray() the
        // JSON encoder would call, so the encoded output keeps its shape.
        if ($value instanceof \stdClass) {
            return (object)$this->redactValue(get_object_vars($value), $secrets);
        }

        if ($value instanceof Arrayable) {
            return $this->redactValue($value->toArray(), $secrets);
        }

        return $value;
    }

    protected function getMetaInfo(): array
    {
        $meta = [];

        foreach (PhoneHome::$plugin->getSettings()->getFileOnlySetting('additionalEnvKeys') as $key) {
            if (!is_string($key) || trim($key) === '') {
                continue;
            }

            $key = trim($key);
            $value = Env::get($key);
            if ($value !== null) {
                $meta[$key] = $value;
            }
        }

        return $this->redactMeta($meta);
    }

    /**
     * Redacts the additional environment values before they are reported. Values whose name looks
     * sensitive are masked the way Craft masks them elsewhere, and credentials are stripped from
     * URL values, because a connection string is rarely stored under a name that looks secret.
     *
     * @param array<string, mixed> $meta
     * @return array<string, mixed>
     */
    public function redactMeta(array $meta): array
    {
        foreach ($meta as $key => $value) {
            $value = $this->redactIfSensitive((string)$key, $value);
            $meta[$key] = is_string($value) ? $this->stripUrlCredentials($value) : $value;
        }

        return $meta;
    }

    /**
     * Masks a value whose name Craft considers sensitive. Overridable so the redaction can be
     * exercised without a booted Craft application.
     */
    protected function redactIfSensitive(string $key, mixed $value): mixed
    {
        return app(Security::class)->redactIfSensitive($key, $value);
    }

    /**
     * Reads declared npm packages from package.json and their resolved versions from package-lock.json.
     *
     * Always returns an object so that a consumer can tell a site with no npm dependencies apart from
     * a site whose dependencies could not be read. The `status` field says which of those it is.
     *
     * @return array{status: string, package_manager: string|null, manifest_path: string|null, lock_updated: string|null, dependencies: object, dev_dependencies: object}
     */
    protected function getNpmInfo(): array
    {
        try {
            return $this->collectNpmInfo();
        } catch (\Throwable $e) {
            // Last resort. This section must never take down the rest of the report, so the fallback is
            // built literally rather than through npmInfoResult, which could fail the same way again.
            $this->logError('Error collecting npm info: ' . $e->getMessage());

            return [
                'status' => NpmStatus::UNREADABLE_MANIFEST->value,
                'package_manager' => null,
                'manifest_path' => null,
                'lock_updated' => null,
                'dependencies' => (object)[],
                'dev_dependencies' => (object)[],
            ];
        }
    }

    /**
     * @return array{status: string, package_manager: string|null, manifest_path: string|null, lock_updated: string|null, dependencies: object, dev_dependencies: object}
     */
    protected function collectNpmInfo(): array
    {
        // Reading the manifest and reading the lockfile are caught separately, so that a failure after
        // the manifest was read is not reported as a manifest problem.
        try {
            $manifest = $this->findNpmManifest();
        } catch (\Throwable $e) {
            $this->logError('Error locating the npm manifest: ' . $e->getMessage());
            return $this->npmInfoResult(NpmStatus::UNREADABLE_MANIFEST);
        }

        if ($manifest === null) {
            return $this->npmInfoResult(NpmStatus::NO_MANIFEST);
        }

        // Held outside the try so that an unreadable manifest can still report where it was found,
        // which is the whole point of the field.
        [$manifestDir, $manifestPath] = $manifest;

        try {
            $packageJson = file_get_contents($manifestDir . DIRECTORY_SEPARATOR . 'package.json');
            $package = $packageJson !== false ? json_decode($packageJson, true, flags: JSON_THROW_ON_ERROR) : null;

            if (!is_array($package)) {
                $this->logError("Unable to read or parse package.json at '$manifestPath'.");
                return $this->npmInfoResult(NpmStatus::UNREADABLE_MANIFEST, null, $manifestPath);
            }
        } catch (\Throwable $e) {
            $this->logError("Error reading package.json at '$manifestPath': " . $e->getMessage());
            return $this->npmInfoResult(NpmStatus::UNREADABLE_MANIFEST, null, $manifestPath);
        }

        // A non-array value here is malformed, and must cost only that map rather than the section.
        $declared = is_array($package['dependencies'] ?? null) ? $package['dependencies'] : [];
        $devDeclared = is_array($package['devDependencies'] ?? null) ? $package['devDependencies'] : [];

        try {
            // Lockfiles are resolved from the manifest directory, never from @root, so that a manifest
            // found by walking up is not paired with a lockfile from somewhere else.
            $npmLockPath = $manifestDir . DIRECTORY_SEPARATOR . 'package-lock.json';
            $yarnLockPath = $manifestDir . DIRECTORY_SEPARATOR . 'yarn.lock';
            $pnpmLockPath = $manifestDir . DIRECTORY_SEPARATOR . 'pnpm-lock.yaml';

            // Only npm lockfiles are parsed. yarn and pnpm lockfiles are detected and named so that the
            // distinction is expressible downstream, but their declared packages report a null version.
            if (is_file($yarnLockPath) && !is_file($npmLockPath)) {
                return $this->npmInfoResult(
                    NpmStatus::UNSUPPORTED_LOCKFILE,
                    'yarn',
                    $manifestPath,
                    $this->fileUpdatedAt($yarnLockPath),
                    $declared,
                    $devDeclared,
                );
            }

            if (is_file($pnpmLockPath) && !is_file($npmLockPath)) {
                return $this->npmInfoResult(
                    NpmStatus::UNSUPPORTED_LOCKFILE,
                    'pnpm',
                    $manifestPath,
                    $this->fileUpdatedAt($pnpmLockPath),
                    $declared,
                    $devDeclared,
                );
            }

            if (!is_file($npmLockPath)) {
                return $this->npmInfoResult(NpmStatus::NO_LOCKFILE, null, $manifestPath, null, $declared, $devDeclared);
            }

            $lock = $this->getNpmLock($npmLockPath);

            return $this->npmInfoResult(
                $lock === null ? NpmStatus::UNREADABLE_LOCKFILE : NpmStatus::OK,
                'npm',
                $manifestPath,
                $this->fileUpdatedAt($npmLockPath),
                $declared,
                $devDeclared,
                $lock,
            );
        } catch (\Throwable $e) {
            // The manifest was read, so the declared packages are still reported. Only their resolved
            // versions are lost.
            $this->logError('Error reading the npm lockfile: ' . $e->getMessage());
            return $this->npmInfoResult(NpmStatus::UNREADABLE_LOCKFILE, null, $manifestPath, null, $declared, $devDeclared);
        }
    }

    /**
     * Builds the npm section of the report.
     *
     * @param array<mixed> $declared Declared production dependencies from package.json.
     * @param array<mixed> $devDeclared Declared development dependencies from package.json.
     * @param array<mixed>|null $lock The decoded npm lockfile, or null when there is nothing to resolve against.
     * @return array{status: string, package_manager: string|null, manifest_path: string|null, lock_updated: string|null, dependencies: object, dev_dependencies: object}
     */
    protected function npmInfoResult(
        NpmStatus $status,
        ?string $packageManager = null,
        ?string $manifestPath = null,
        ?string $lockUpdated = null,
        array $declared = [],
        array $devDeclared = [],
        ?array $lock = null,
    ): array {
        return [
            'status' => $status->value,
            'package_manager' => $packageManager,
            'manifest_path' => $manifestPath,
            'lock_updated' => $lockUpdated,
            'dependencies' => (object)$this->mapNpmDependencies($declared, $lock),
            'dev_dependencies' => (object)$this->mapNpmDependencies($devDeclared, $lock),
        ];
    }

    /**
     * Locates the directory holding package.json.
     *
     * The npm manifest is not always beside composer.json. A common Craft convention puts the Craft
     * install in a subdirectory, so `@root` resolves one level below the repository root where the
     * manifest and lockfile actually live. Assuming `@root` reports such a site as having no npm
     * dependencies at all, which is indistinguishable from a site that genuinely has none.
     *
     * The configured npmPath wins when set. Otherwise `@root` is checked first, then each parent up
     * to NPM_MANIFEST_SEARCH_DEPTH levels, stopping at the first manifest found and never walking
     * above the filesystem root.
     *
     * @return array{0: string, 1: string}|null The absolute directory, and its path relative to @root.
     */
    protected function findNpmManifest(): ?array
    {
        $root = Aliases::get('@root');

        if (!is_string($root)) {
            return null;
        }

        $root = rtrim($root, DIRECTORY_SEPARATOR);
        $configured = $this->getConfiguredNpmPath();

        if ($configured !== null) {
            // A relative setting is resolved against @root, so that config is portable between
            // environments whose absolute paths differ.
            $dir = str_starts_with($configured, DIRECTORY_SEPARATOR)
                ? rtrim($configured, DIRECTORY_SEPARATOR)
                : $root . DIRECTORY_SEPARATOR . trim($configured, DIRECTORY_SEPARATOR);

            if (!is_file($dir . DIRECTORY_SEPARATOR . 'package.json')) {
                $this->logError("No package.json at the configured npmPath '$configured'.");
                return null;
            }

            return [$dir, $this->pathRelativeToRoot($root, $dir)];
        }

        $dir = $root;

        for ($level = 0; $level <= self::NPM_MANIFEST_SEARCH_DEPTH; $level++) {
            if (is_file($dir . DIRECTORY_SEPARATOR . 'package.json')) {
                return [$dir, $this->pathRelativeToRoot($root, $dir)];
            }

            $parent = dirname($dir);

            // dirname() is its own parent at the filesystem root.
            if ($parent === $dir) {
                break;
            }

            $dir = $parent;
        }

        return null;
    }

    /**
     * Expresses a directory relative to @root, so that the report never discloses an absolute
     * server path. Returns '.', '..', '../..' and so on.
     */
    protected function pathRelativeToRoot(string $root, string $dir): string
    {
        // Suppressed so that a path outside `open_basedir` is compared as written rather than
        // raising a warning, which Craft would turn into an exception.
        $root = @realpath($root) ?: $root;
        $dir = @realpath($dir) ?: $dir;

        if ($root === $dir) {
            return '.';
        }

        $rootParts = explode(DIRECTORY_SEPARATOR, trim($root, DIRECTORY_SEPARATOR));
        $dirParts = explode(DIRECTORY_SEPARATOR, trim($dir, DIRECTORY_SEPARATOR));

        while ($rootParts !== [] && $dirParts !== [] && $rootParts[0] === $dirParts[0]) {
            array_shift($rootParts);
            array_shift($dirParts);
        }

        $path = implode('/', array_merge(array_fill(0, count($rootParts), '..'), $dirParts));

        return $path === '' ? '.' : $path;
    }

    /**
     * @return array<mixed>|null The decoded lockfile, or null if it cannot be read or parsed.
     */
    protected function getNpmLock(string $lockPath): ?array
    {
        try {
            $lockJson = file_get_contents($lockPath);
            $lock = $lockJson !== false ? json_decode($lockJson, true, flags: JSON_THROW_ON_ERROR) : null;

            return is_array($lock) ? $lock : null;
        } catch (\Throwable $e) {
            $this->logError('Error parsing package-lock.json: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Maps declared packages to their resolved versions.
     *
     * Only top-level installs are matched, so a nested transitive copy of a package cannot clobber the
     * version of a package the project declares itself.
     *
     * @param array<mixed> $declared Package name => declared version constraint.
     * @param array<mixed>|null $lock The decoded lockfile, or null when no version can be resolved.
     * @return array<string, array{constraint: string|null, version: string|null}>
     */
    protected function mapNpmDependencies(array $declared, ?array $lock): array
    {
        return collect($declared)
            ->filter(function($constraint, $name) {
                if (is_string($constraint)) {
                    return true;
                }

                $this->logError("Skipping malformed npm dependency '$name': expected a string constraint.");
                return false;
            })
            ->mapWithKeys(function(string $constraint, string $name) use ($lock) {
                $version = $lock['packages']['node_modules/' . $name]['version']
                    ?? $lock['dependencies'][$name]['version']
                    ?? null;

                return [
                    $name => [
                        'constraint' => $this->stripUrlCredentials($constraint),
                        'version' => is_string($version) ? $this->stripUrlCredentials($version) : null,
                    ],
                ];
            })
            ->toArray();
    }

    /**
     * Removes credentials from a URL value, keeping the conventional git@ SSH user.
     *
     * The character class runs to the last @ in the authority so that a password containing an @
     * is stripped in full. A / still bounds the match, so it cannot run into the path.
     *
     * The query string is removed as well, because registries and private hosts often carry an
     * access token there. The fragment is kept, because npm git dependencies name their ref in it.
     */
    protected function stripUrlCredentials(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = preg_replace('#(://)(?!git@)[^/\s]+@#', '$1', $value);

        if ($value === null || !str_contains($value, '://')) {
            return $value;
        }

        // Split off the fragment first, so a `?` inside it is never mistaken for a query string.
        $hash = strpos($value, '#');
        $beforeFragment = $hash === false ? $value : substr($value, 0, $hash);
        $fragment = $hash === false ? '' : substr($value, $hash);
        $query = strpos($beforeFragment, '?');

        return ($query === false ? $beforeFragment : substr($beforeFragment, 0, $query)) . $fragment;
    }


    /**
     * Returns the configured npm manifest directory. Overridable so that the lookup can be exercised
     * without a booted Craft application.
     */
    protected function getConfiguredNpmPath(): ?string
    {
        return PhoneHome::$plugin->getSettings()->getNpmPath();
    }

    /**
     * Logs an error. Overridable so that collection failures can be observed in tests.
     */
    protected function logError(string $message): void
    {
        PhoneHome::error($message);
    }

    /**
     * What the environment is running, so a deployment runner can confirm a deploy from the
     * environment itself. Every field is null when it cannot be established; this never throws.
     *
     * @return array{lock_hash: string|null, commit: string|null, commit_source: string|null}
     */
    protected function getRevisionInfo(): array
    {
        try {
            $verification = PhoneHome::$plugin->getSettings()->getFileOnlySetting('verification');
            $env = $verification['revisionEnv'] ?? null;
            $file = $verification['revisionFile'] ?? null;

            return (new RevisionResolver(
                root: (string)Aliases::get('@root'),
                lockPath: app(Composer::class)->getLockPath(),
                configuredEnv: is_string($env) ? $env : null,
                configuredFile: is_string($file) ? $file : null,
                env: fn(string $name): mixed => Env::get($name),
            ))->resolve();
        } catch (Throwable $e) {
            $this->logError('Could not establish the revision: ' . $e->getMessage());

            return ['lock_hash' => null, 'commit' => null, 'commit_source' => null];
        }
    }

    protected function fileUpdatedAt(string $path): ?string
    {
        if (!is_file($path)) {
            return null;
        }

        $mtime = filemtime($path);

        return $mtime !== false ? date('c', $mtime) : null;
    }

    /**
     * The PHP section of the full report's system info. phpinfo() output is not reported.
     *
     * @return array{name: string, version: string}
     */
    protected function getPhpInfo(): array
    {
        return [
            'name' => 'PHP',
            'version' => PHP::version(),
        ];
    }

    /**
     * @return array{name: string, version: string}
     */
    protected function getOsInfo(): array
    {
        return [
            'name' => PHP_OS,
            'version' => php_uname('r'),
        ];
    }

    /**
     * @param bool $full Whether to include everything beyond SLIM_SYSTEM_KEYS
     */
    protected function getSystemInfo(bool $full = true): array
    {
        if (!$full) {
            return [
                'os' => $this->getOsInfo(),
                'database' => $this->getDatabaseInfo(),
            ];
        }

        $updatesService = $this->updatesService();
        $info = [
            'php' => $this->getPhpInfo(),
            'os' => $this->getOsInfo(),
            'database' => $this->getDatabaseInfo(),
            'image' => $this->getImageDriverInfo(),
            'craft' => [
                'version' => Cms::version(),
                'edition' => $this->getCraftEdition(),
                'update_status' => [
                    'total_available_updates' => $updatesService->totalAvailableUpdates(true),
                    'pending_migrations' => $updatesService->pendingMigrationHandles(),
                    'was_craft_breakpoint_skipped' => $updatesService->wasCraftBreakpointSkipped(),
                    'is_update_pending' => $updatesService->isUpdatePending(),
                    'is_craft_update_pending' => $updatesService->isCraftUpdatePending(),
                    'is_plugin_update_pending' => $updatesService->isPluginUpdatePending(),
                    'is_critical_update_available' => $updatesService->isCriticalUpdateAvailable(true),
                ],
                'requirements' => $this->requirementsStatus(),
                'aliases' => $this->getAliases(),
            ],
        ];

        // Try to add additional dependency versions if InstalledVersions is available
        if (!class_exists(InstalledVersions::class, false)) {
            $path = base_path('vendor') . DIRECTORY_SEPARATOR . 'composer' . DIRECTORY_SEPARATOR . 'InstalledVersions.php';
            if (file_exists($path)) {
                require $path;
            }
        }

        if (class_exists(InstalledVersions::class, false)) {
            $this->addVersion($info, 'Yii', 'yiisoft/yii2');
            $this->addVersion($info, 'Twig', 'twig/twig');
            $this->addVersion($info, 'Guzzle', 'guzzlehttp/guzzle');
        }

        return $info;
    }

    protected function getDatabaseInfo(): array
    {
        $db = DB::connection();

        return [
            // MariaDB, MySQL or PostgreSQL
            'name' => $db->getDriverTitle(),
            'version' => normalizeVersion($db->getServerVersion()),
            'row_formats' => $this->getRowFormatInfo(),
        ];
    }

    /**
     * Reports how many InnoDB tables use a row format that can block a future Craft migration.
     *
     * Returns null when the question does not apply or could not be answered. A consumer must not
     * read that as "checked, nothing at risk" -- on PostgreSQL the concept does not exist, and a
     * failed lookup is an absence of information rather than a clean result.
     *
     * @return array{at_risk: int, unknown: int, total: int, formats: array<string, int>, tables: list<string>}|null
     */
    protected function getRowFormatInfo(): ?array
    {
        $db = DB::connection();

        if (!in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return null;
        }

        try {
            $rows = array_map(fn(object $row) => (array)$row, $db->select(
                'select table_name as tableName, row_format as rowFormat
                 from information_schema.tables
                 where table_schema = database() and engine = ?',
                ['InnoDB'],
            ));
        } catch (\Throwable $e) {
            $this->logError('Error reading table row formats: ' . $e->getMessage());

            return null;
        }

        return $this->summariseRowFormats($rows);
    }

    /**
     * @param array<array<string, mixed>> $rows
     * @return array{at_risk: int, unknown: int, total: int, formats: array<string, int>, tables: list<string>}
     */
    public function summariseRowFormats(array $rows): array
    {
        $formats = [];
        $atRiskTables = [];

        foreach ($rows as $row) {
            $format = is_string($row['rowFormat'] ?? null) && $row['rowFormat'] !== '' ? $row['rowFormat'] : 'Unknown';
            $formats[$format] = ($formats[$format] ?? 0) + 1;

            if (in_array($format, self::AT_RISK_ROW_FORMATS, true) && is_string($row['tableName'] ?? null)) {
                $atRiskTables[] = $row['tableName'];
            }
        }

        // Counted from the format tally rather than from the collected names, so a row with an
        // unreadable table name still registers as at risk instead of quietly lowering the count.
        $atRisk = 0;

        foreach (self::AT_RISK_ROW_FORMATS as $format) {
            $atRisk += $formats[$format] ?? 0;
        }

        ksort($formats);
        sort($atRiskTables);

        return [
            'at_risk' => $atRisk,
            // Reported separately rather than folded into at_risk or ignored. A census that could
            // not read any row format is not a census showing nothing at risk, and the difference
            // is invisible if the only number is a zero.
            'unknown' => $formats['Unknown'] ?? 0,
            'total' => count($rows),
            'formats' => $formats,
            'tables' => array_slice($atRiskTables, 0, self::MAX_ROW_FORMAT_TABLES),
        ];
    }

    protected function getImageDriverInfo(): array
    {
        $driverName = Images::getIsGd() ? 'GD' : 'Imagick';

        return [
            'name' => $driverName,
            'version' => Images::getVersion(),
        ];
    }

    protected function getAliases(): array
    {
        // Craft 6 keeps its aliases in its own store. Yii's list holds only the ones set directly on it.
        $aliases = Aliases::getAll();

        foreach (Craft::$aliases as $alias => $value) {
            if (is_array($value)) {
                foreach ($value as $a => $v) {
                    $aliases[$a] = $v;
                }
            } else {
                $aliases[$alias] = $value;
            }
        }

        $root = Aliases::get('@root');

        return $this->relativiseAliases($aliases, is_string($root) ? $root : null);
    }

    /**
     * Rewrites alias values so the report never discloses an absolute server path.
     *
     * An absolute path inside the project root is reported relative to it, the same way the npm
     * manifest path is. An absolute path anywhere else is reported only as being outside the root.
     * URLs and other strings are unchanged, and values that are not strings are dropped.
     *
     * A value starting with `/` is ambiguous, because a URL alias is often root-relative, such as
     * `/uploads`. Outside the project root it is treated as a URL path only when the alias is named
     * as one, which is `@web` or any alias ending in `Url`, following Craft's own naming. Every other
     * such value is treated as a server path. A protocol-relative `//host` value is always a URL.
     *
     * The decision never touches the filesystem beyond resolving symlinks, so it gives the same
     * answer whether or not a path exists, and a host that restricts PHP with `open_basedir` cannot
     * make it fail.
     *
     * @param array<mixed> $aliases
     * @return array<string, string>
     */
    public function relativiseAliases(array $aliases, ?string $root): array
    {
        $result = [];
        $root = $root !== null && $root !== '' ? rtrim($root, '/\\') : null;

        foreach ($aliases as $alias => $value) {
            if (!is_string($value)) {
                continue;
            }

            if (!str_contains($value, '://') && !str_starts_with($value, '//') && $this->isAbsolutePath($value)) {
                $relative = $root !== null ? $this->relativeWithin($root, $value) : null;

                if ($relative !== null) {
                    $value = $relative;
                } elseif (!$this->isUrlAlias((string)$alias)) {
                    $value = self::OUTSIDE_ROOT;
                }
            }

            $result[(string)$alias] = $value;
        }

        ksort($result);

        return $result;
    }

    /**
     * Whether an alias names a URL rather than a filesystem path, going by Craft's convention of
     * `@web` and names ending in `Url`.
     */
    private function isUrlAlias(string $alias): bool
    {
        return strcasecmp($alias, '@web') === 0 || preg_match('/url$/i', $alias) === 1;
    }

    private function isAbsolutePath(string $value): bool
    {
        return str_starts_with($value, '/')
            || str_starts_with($value, '\\')
            || preg_match('#^[A-Za-z]:[\\\\/]#', $value) === 1;
    }

    /**
     * Returns a path relative to the root when it is the root or sits beneath it, or null when it
     * does not.
     *
     * The path is compared as written first, and then with symlinks resolved, so that a symlinked
     * root such as a zero-downtime `current` link still contains the paths beneath it. Comparing as
     * written first matters when the path does not exist yet, because then only the root resolves
     * and the two spellings no longer share a prefix. The warning `realpath()` raises for a path
     * outside `open_basedir` is suppressed, and such a path is compared as written.
     */
    private function relativeWithin(string $root, string $path): ?string
    {
        $candidates = [[$root, $path]];
        $resolvedRoot = @realpath($root);
        $resolvedPath = @realpath($path);

        if ($resolvedRoot !== false || $resolvedPath !== false) {
            $candidates[] = [$resolvedRoot ?: $root, $resolvedPath ?: $path];
        }

        foreach ($candidates as [$base, $target]) {
            $base = rtrim($base, '/\\');
            $target = rtrim($target, '/\\');

            if ($target === $base) {
                return '.';
            }

            foreach (['/', '\\'] as $separator) {
                if (str_starts_with($target, $base . $separator)) {
                    return str_replace('\\', '/', substr($target, strlen($base) + 1));
                }
            }
        }

        return null;
    }

    protected function addVersion(array &$info, string $label, string $packageName): void
    {
        try {
            $version = InstalledVersions::getPrettyVersion($packageName) ?? InstalledVersions::getVersion($packageName);
        } catch (OutOfBoundsException) {
            return;
        }

        if ($version !== null) {
            $info[$label] = $version;
        }
    }

    protected function getPluginsInfo(): array
    {
        return collect(Plugins::getAllPluginInfo()->all())
            ->mapWithKeys(function($info, $handle) {
                return [
                    $handle => [
                        'name' => $info['name'] ?? $handle,
                        'handle' => $handle,
                        // The Composer name, which is how a remediation names what it asked to
                        // move. Null on the rare plugin Craft cannot attribute to a package.
                        'package_name' => is_string($info['packageName'] ?? null) ? $info['packageName'] : null,
                        'description' => $info['description'],
                        'version' => $info['version'] ?? 'unknown',
                        'is_installed' => $info['isInstalled'],
                        'is_enabled' => $info['isEnabled'],
                        'is_upgrade_available' => $info['upgradeAvailable'],
                    ],
                ];
            })
            ->toArray();
    }

    protected function getModulesInfo(): array
    {
        $nonPluginModuleHandles = array_diff(
            array_keys(Craft::$app->modules),
            array_keys(Plugins::getAllPluginInfo()->all())
        );

        $modules = [];

        foreach (Craft::$app->modules as $handle => $module) {
            if (in_array($handle, $nonPluginModuleHandles, true)) {
                $modules[$handle] = [
                    'class' => is_object($module) ? get_class($module) : $module,
                ];
            }
        }

        return $modules;
    }

    public function getUpdatesInfo(): array
    {
        $updates = [];

        try {
            $this->logInfo('Starting Craft update check...');
            $updatesModel = $this->updatesService()->getUpdates(true);

            // Craft answers a failed check with an empty result that has no fetch date
            if ($updatesModel->dateFetched === null) {
                $this->logError('Craft could not check for updates, so none are reported.');
            }

            // Extract CMS updates
            foreach ($updatesModel->cms->releases as $release) {
                $updates[] = [
                    'name' => 'Craft CMS',
                    'version' => $release->version,
                    'package' => 'craftcms/cms',
                    'critical' => $release->isCritical($updatesModel->cms),
                    'release_date' => $release->date?->format('c'),
                ];
            }

            // Extract plugin updates
            foreach ($updatesModel->plugins as $pluginHandle => $pluginData) {
                foreach ($pluginData->releases as $release) {
                    $updates[] = [
                        'name' => $pluginHandle,
                        'abandoned' => $pluginData->abandoned,
                        'status' => $pluginData->status->value,
                        'version' => $release->version,
                        'package' => $pluginData->packageName,
                        'critical' => $release->isCritical($pluginData),
                        'release_date' => $release->date?->format('c'),
                    ];
                }
            }
        } catch (\Throwable $e) {
            $this->logError('Error extracting detailed update info: ' . $e->getMessage());
        }

        $this->logInfo('Total updates found: ' . count($updates));

        return $updates;
    }

    protected function logInfo(string $message): void
    {
        PhoneHome::info($message);
    }

    protected function updatesService(): Updates
    {
        return app(Updates::class);
    }

    public function requirementsStatus(): array
    {
        // Set up with the site's own database connection, as Craft does for its requirement checks
        $reqCheck = ConnectionConfig::requirementsChecker();
        $reqCheck->checkCraft();

        return $reqCheck->getResult()['requirements'];
    }

    private function getCraftEdition(): string
    {
        return Edition::get()->name;
    }

    private function getStatusChecks(): array
    {
        // The built-in check is listed first. Listeners add theirs after it.
        $event = new RegisterStatusChecksEvent([QueueStatusCheck::class]);
        event($event);

        // Collect results from all registered checks
        $results = [];
        foreach ($event->checks as $checkClass) {
            /** @var StatusCheckInterface $checkClass */
            $results[] = $checkClass::check();
        }

        return $results;
    }
}
