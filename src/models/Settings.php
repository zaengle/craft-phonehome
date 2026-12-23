<?php

namespace zaengle\phonehome\models;

use Closure;
use CraftCms\Cms\Plugin\PluginSettings;
use CraftCms\Cms\Support\Env;
use zaengle\phonehome\helpers\TokenCheck;
use function CraftCms\Cms\t;

/**
 * PhoneHome Plugin Settings Model
 *
 * @since     1.0.0
 * @property-read string|null $npmPath
 * @property-read  int $queueFailedCriticalThreshold
 * @property-read int $queueFailedWarningThreshold
 * @property-read int $queueDelayedCriticalThreshold
 * @property-read int $queueDelayedWarningThreshold
 * @property-read int $queuePendingCriticalThreshold
 * @property-read int $queuePendingWarningThreshold
 */
class Settings extends PluginSettings
{
    /**
     * @var string[] The queue threshold attributes, all of which accept either a
     * non-negative integer or an `$ENV_VAR_NAME` reference.
     */
    public const THRESHOLD_ATTRIBUTES = [
        'queueFailedCriticalThreshold',
        'queueFailedWarningThreshold',
        'queueDelayedCriticalThreshold',
        'queueDelayedWarningThreshold',
        'queuePendingCriticalThreshold',
        'queuePendingWarningThreshold',
    ];

    /**
     * @var string[] Array settings read only from `config/craft/phonehome.php`. Their public properties
     * remain so that existing config files still load, but nothing reads the properties directly.
     * See getFileOnlySetting().
     */
    public const FILE_ONLY_SETTINGS = [
        'additionalEnvKeys',
        'verification',
    ];

    /**
     * @var string[] These settings were supported by earlier versions and are ignored now. They are listed so
     * that a config file still setting them can be warned about. See removedSettingsIn().
     */
    public const REMOVED_SETTINGS = [
        'backupExcludeTables',
        'backupExcludePatterns',
        'allowPhpInfo',
    ];

    // Public Properties
    // =========================================================================
    public ?string $token = null;
    public int|string $queueFailedCriticalThreshold = 6;
    public int|string $queueFailedWarningThreshold = 3;
    public int|string $queueDelayedCriticalThreshold = 50;
    public int|string $queueDelayedWarningThreshold = 20;
    public int|string $queuePendingCriticalThreshold = 50;
    public int|string $queuePendingWarningThreshold = 20;
    /**
     * @var string[] Environment variables to report in `meta`, which only the full report carries.
     * This setting is read only from the config file, and the values it reports are redacted.
     */
    public array $additionalEnvKeys = [];

    /**
     * @var array<mixed> Opt-in deployment-verification definitions, normalised by the Verification
     * service before they reach the report. Left empty, the site reports verification as disabled.
     * This setting is read only from the config file.
     */
    public array $verification = [];

    /**
     * @var string|null Directory holding the npm package.json, when it is not where the plugin would
     * otherwise find it. Absolute, or relative to `@root`. Accepts an `$ENV_VAR_NAME` reference.
     * Leave null to search for the manifest instead.
     */
    public ?string $npmPath = null;

    /**
     * @var array<string, mixed>|null The plugin's config file, read once per request.
     */
    private ?array $fileConfig = null;

    /**
     * @var list<string>|null The warnings for the real token, kept while it is masked.
     */
    private ?array $maskedTokenWarnings = null;

    public function getRules(): array
    {
        $token = function(string $attribute, mixed $value, Closure $fail): void {
            $error = $this->tokenError($value);

            if ($error !== null) {
                $fail(t($error, category: 'phonehome'));
            }
        };

        $threshold = function(string $attribute, mixed $value, Closure $fail): void {
            $error = $this->thresholdError($value);

            if ($error !== null) {
                $fail(t($error, category: 'phonehome'));
            }
        };

        return [
            'token' => ['bail', 'required', $token],
            ...array_fill_keys(self::THRESHOLD_ATTRIBUTES, [$threshold]),
        ];
    }

    /**
     * Rejects threshold values that aren't a non-negative integer or an env var
     * reference. Without this a typo like `twenty` or `$MISPELLED_VAR` parses to 0,
     * which silently switches that alert level off with no feedback in the CP.
     *
     * Env var references are only checked for shape, not resolved -- the var may
     * legitimately be defined in some environments and not others.
     */
    public function thresholdError(mixed $value): ?string
    {
        if (is_int($value)) {
            return $value < 0 ? 'Threshold must be 0 or greater.' : null;
        }

        $value = trim((string)$value);

        // Blank is allowed, and means the same as 0: that level is disabled
        if ($value === '' || str_starts_with($value, '$') || ctype_digit($value)) {
            return null;
        }

        return 'Threshold must be a non-negative whole number, or an environment variable name beginning with $.';
    }

    /**
     * Returns the contents of `config/craft/phonehome.php`, resolved for the current environment.
     *
     * Some settings are honoured only when they come from this file, because Craft saves plugin
     * settings by assigning every public property from the posted values. Anything read through the
     * model can therefore be set by a control panel POST, even when the settings page shows no field
     * for it. The config file is the one source that only someone with access to the code can change.
     *
     * @return array<string, mixed>
     */
    public function getFileConfig(): array
    {
        if ($this->fileConfig === null) {
            $config = config('craft.phonehome', []);
            $this->fileConfig = is_array($config) ? $config : [];
        }

        return $this->fileConfig;
    }

    /**
     * Returns an array setting that is honoured only from the config file. A value saved through the
     * control panel or project config is ignored, because Craft lets any settings POST assign these
     * properties even though the settings page has no field for them.
     *
     * @param string $name One of FILE_ONLY_SETTINGS
     * @return array<mixed>
     */
    public function getFileOnlySetting(string $name): array
    {
        if (!in_array($name, self::FILE_ONLY_SETTINGS, true)) {
            throw new \InvalidArgumentException("$name is not a config-file-only setting.");
        }

        return self::fileOnlyValue($this->getFileConfig(), $name);
    }

    /**
     * Whether the site has opted in to the full report, which adds `meta` and the rest of `system`
     * to the fields the dashboard uses. It is read only from `fullReport` in the config file, so a
     * value saved through the control panel or project config, or anything in a request, is ignored.
     * There is deliberately no property for it, so Craft never saves it to project config.
     */
    public function getFullReport(): bool
    {
        return Env::parseBoolean($this->getFileConfig()['fullReport'] ?? false) === true;
    }

    /**
     * @param array<string, mixed> $fileConfig
     * @return array<mixed>
     */
    public static function fileOnlyValue(array $fileConfig, string $name): array
    {
        $value = $fileConfig[$name] ?? [];

        return is_array($value) ? $value : [];
    }

    /**
     * Returns the removed settings that a config file still sets.
     *
     * @param array<string, mixed> $fileConfig
     * @return list<string>
     */
    public static function removedSettingsIn(array $fileConfig): array
    {
        return array_values(array_filter(
            self::REMOVED_SETTINGS,
            fn(string $name) => array_key_exists($name, $fileConfig),
        ));
    }

    /**
     * Describes the removed settings a config file still sets, and what ignoring each one means.
     *
     * @param list<string> $removed The result of removedSettingsIn()
     */
    public static function removedSettingsWarning(array $removed): string
    {
        $message = sprintf('config/craft/phonehome.php sets %s, which Phone Home no longer supports.', implode(' and ', $removed));

        if (array_intersect($removed, ['backupExcludeTables', 'backupExcludePatterns']) !== []) {
            $message .= ' The plugin no longer changes database backups, so those tables are included in full.';
        }

        if (in_array('allowPhpInfo', $removed, true)) {
            $message .= ' phpinfo() output is no longer reported, so the setting has no effect.';
        }

        return $message;
    }

    /**
     * Accepts only an environment variable reference, such as `$PHONEHOME_TOKEN`, for a token
     * entered on the settings page. Plugin settings are saved to project config, which sites commit
     * to their repositories, so a token typed in as a value would be committed with them. A token
     * already stored as a value keeps working at request time, with a warning, so this only stops
     * a new one from being saved.
     *
     * A token set in `config/craft/phonehome.php` is not checked here. The settings page cannot edit it,
     * so an error would only stop the other settings from being saved.
     */
    public function tokenError(mixed $value): ?string
    {
        return $this->tokenSetInConfigFile() ? null : TokenCheck::settingsError($value);
    }

    /**
     * Whether the token comes from `config/craft/phonehome.php` rather than from the settings page.
     */
    public function tokenSetInConfigFile(): bool
    {
        return array_key_exists('token', $this->getFileConfig());
    }

    /**
     * Whether the token is stored in project config as a value rather than as an environment
     * variable reference. A token set in `config/craft/phonehome.php` never counts, because it is not
     * saved to project config.
     */
    public function getTokenStoredAsLiteral(): bool
    {
        return !$this->tokenSetInConfigFile() && TokenCheck::isLiteral($this->token);
    }

    /**
     * What the settings page shows in the token field. Only an environment variable reference is ever
     * shown: a token from the config file is usually the resolved secret, and a token stored as a value
     * is the secret itself.
     */
    public function getTokenFieldValue(): string
    {
        return $this->tokenSetInConfigFile() || $this->getTokenStoredAsLiteral() ? '' : (string)$this->token;
    }

    /**
     * Runs a callback with the token replaced by what the settings page may show. Craft fills the page
     * from the model's values, which win over a value set on the field, so the model itself has to be
     * masked while the page is built.
     */
    public function withMaskedToken(Closure $callback): mixed
    {
        $token = $this->token;
        $this->maskedTokenWarnings = $this->getTokenWarnings();
        $this->token = $this->getTokenFieldValue();

        try {
            return $callback();
        } finally {
            $this->token = $token;
            $this->maskedTokenWarnings = null;
        }
    }

    /**
     * The untranslated warnings for the token field.
     *
     * @return list<string>
     */
    public function getTokenWarnings(): array
    {
        if ($this->maskedTokenWarnings !== null) {
            return $this->maskedTokenWarnings;
        }

        $warnings = [];

        if ($this->getTokenStoredAsLiteral()) {
            $warnings[] = 'A token is saved here as a value, so it is stored in project config. It keeps working for now. Store it in an environment variable and enter it here as `$VARIABLE_NAME`, or set it in `config/craft/phonehome.php`.';
        }

        if ($this->getTokenTooShort()) {
            $warnings[] = TokenCheck::SHORT_TOKEN_REASON;
        }

        return $warnings;
    }

    /**
     * Returns the resolved token, or null when none is usable. See TokenCheck::normaliseConfigured()
     * for why an unresolved `$VAR` reference counts as no token.
     */
    public function getToken(): ?string
    {
        return TokenCheck::normaliseConfigured(Env::parse($this->token), $this->token);
    }

    /**
     * Whether the resolved token is set but shorter than TokenCheck::MIN_LENGTH, so that every
     * request is refused until it is replaced.
     */
    public function getTokenTooShort(): bool
    {
        $token = $this->getToken();

        return $token !== null && TokenCheck::isShort($token);
    }

    /**
     * Returns the configured npm manifest directory, or null when it should be searched for.
     *
     * A blank value means the same as null, so that clearing the field in the CP, or pointing it at
     * an env var that is unset in this environment, falls back to the search rather than resolving
     * to the project root by accident.
     */
    public function getNpmPath(): ?string
    {
        $value = Env::parse($this->npmPath);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    public function getQueueFailedCriticalThreshold(): int
    {
        return max(0, $this->parseIntThreshold($this->queueFailedCriticalThreshold));
    }

    public function getQueueFailedWarningThreshold(): int
    {
        $warning = max(0, $this->parseIntThreshold($this->queueFailedWarningThreshold));
        $critical = $this->getQueueFailedCriticalThreshold();
        return $this->clampWarningThreshold($warning, $critical);
    }

    public function getQueueDelayedCriticalThreshold(): int
    {
        return max(0, $this->parseIntThreshold($this->queueDelayedCriticalThreshold));
    }

    public function getQueueDelayedWarningThreshold(): int
    {
        $warning = max(0, $this->parseIntThreshold($this->queueDelayedWarningThreshold));
        $critical = $this->getQueueDelayedCriticalThreshold();
        return $this->clampWarningThreshold($warning, $critical);
    }

    public function getQueuePendingCriticalThreshold(): int
    {
        return max(0, $this->parseIntThreshold($this->queuePendingCriticalThreshold));
    }

    public function getQueuePendingWarningThreshold(): int
    {
        $warning = max(0, $this->parseIntThreshold($this->queuePendingWarningThreshold));
        $critical = $this->getQueuePendingCriticalThreshold();
        return $this->clampWarningThreshold($warning, $critical);
    }

    /**
     * Clamps a warning threshold to its critical threshold, but only when the critical
     * level is actually enabled. A critical threshold of 0 means "don't escalate to
     * CRITICAL" -- it must not silently switch the warning level off as well.
     */
    private function clampWarningThreshold(int $warning, int $critical): int
    {
        return $critical > 0 ? min($warning, $critical) : $warning;
    }

    private function parseIntThreshold(int|string $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        $parsed = Env::parse($value);

        // Env::parse() returns null for an unset env var and can return a bool for
        // one set to "true"/"false"; neither is a threshold, so treat them as disabled
        // rather than casting them to 0 or 1.
        return is_numeric($parsed) ? (int) $parsed : 0;
    }
}
