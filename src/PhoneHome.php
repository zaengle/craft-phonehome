<?php

namespace zaengle\phonehome;

use Craft;
use CraftCms\Cms\Cp\SelectOptions;
use CraftCms\Cms\Plugin\Plugin as BasePlugin;
use CraftCms\Cms\Route\Routes;
use CraftCms\Cms\Ui\Controls\Combobox;
use CraftCms\Cms\Ui\Enums\ControlMode;
use CraftCms\Cms\Ui\Nodes\Field;
use CraftCms\Cms\Ui\Nodes\Heading;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiContext;
use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Support\Facades\File;
use yii\base\Event;
use zaengle\phonehome\events\RegisterStatusChecksEvent;
use zaengle\phonehome\models\Settings;
use zaengle\phonehome\services\Features;
use zaengle\phonehome\services\Report;
use zaengle\phonehome\services\Verification;
use zaengle\phonehome\statuschecks\QueueStatusCheck;
use zaengle\phonehome\traits\HasOwnLogFile;
use function CraftCms\Cms\t;

/**
 * @property-read Report $report
 * @property-read Verification $verification
 * @property-read Features $features
 * @method Settings getSettings()
 */
class PhoneHome extends BasePlugin
{
    use HasOwnLogFile;

    public bool $hasCpSettings = true;

    public static PhoneHome $plugin;

    /**
     * Get the API version from the JSON schema
     *
     * @return string The API version
     */
    public static function getApiVersion(): string
    {
        return self::getSchema()['version'] ?? '1.0.0';
    }

    public static function getSchema(): array
    {
        $schemaPath = self::getSchemaPath();

        $schemaContent = file_get_contents($schemaPath);
        return json_decode($schemaContent, true);
    }

    public static function getSchemaPath(): string
    {
        return __DIR__ . '/schemas/PhonehomeApi.schema.json';
    }

    public function register(): void
    {
        $this->app->singleton(Report::class);
        $this->app->singleton(Features::class);
        $this->app->singleton(Verification::class);
    }

    public function boot(): void
    {
        self::$plugin = $this;

        $this->registerSiteActionRoutes();
        $this->attachEventHandlers();
        $this->warnAboutRemovedSettings();

        self::info('PhoneHome plugin initialized');
    }

    /**
     * Keeps `PhoneHome::$plugin->report` and the other services readable as properties.
     */
    public function __get(string $name): object
    {
        $services = [
            'report' => Report::class,
            'features' => Features::class,
            'verification' => Verification::class,
        ];

        if (!isset($services[$name])) {
            throw new \LogicException("Unknown Phone Home property: $name");
        }

        return app($services[$name]);
    }

    public function getSettingsResponse(): mixed
    {
        // Validated first, so a bad stored value is shown as soon as the page opens
        $this->getSettings()->validate();

        return $this->getSettings()->withMaskedToken(fn() => parent::getSettingsResponse());
    }

    public function getReadOnlySettingsResponse(): mixed
    {
        return $this->getSettings()->withMaskedToken(fn() => parent::getReadOnlySettingsResponse());
    }

    public function settingsUi(UiContext $context = new UiContext()): ?Ui
    {
        $settings = $this->getSettings();
        $overrides = array_keys(config('craft.' . $this->handle, []));

        $field = function(string $attribute, string $label, string $instructions, ?string $value, ?string $warning = null) use ($overrides): Field {
            $control = Combobox::make($attribute)
                ->value($value)
                ->options(SelectOptions::getEnvSuggestions());

            if (in_array($attribute, $overrides, true)) {
                $control->mode(ControlMode::Disabled);
                $warning = trim(t('This is being overridden by the {setting} config setting in your {file} config file.', [
                    'setting' => "`$attribute`",
                    'file' => 'phonehome.php',
                ], 'phonehome') . ' ' . $warning);
            }

            return Field::make(t($label, category: 'phonehome'), $control)
                ->instructions(t($instructions, category: 'phonehome'))
                ->warning($warning);
        };

        $tokenWarnings = array_map(
            fn(string $warning): string => t($warning, category: 'phonehome'),
            $settings->getTokenWarnings(),
        );

        $nodes = [
            $field(
                'token',
                'Token',
                'The name of the environment variable holding the token that the calling service will provide in a `X-Auth-Token` header, entered as `$VARIABLE_NAME`. Plugin settings are saved to project config, so the token itself is not accepted here. You can set it in `config/craft/phonehome.php` instead.',
                (string)$settings->token,
                $tokenWarnings ? implode(' ', $tokenWarnings) : null,
            )->required(),
            Heading::make('queue', t('Queue Status Check Settings', category: 'phonehome')),
        ];

        foreach (['Failed' => 'failed', 'Delayed' => 'delayed', 'Pending' => 'pending (waiting)'] as $name => $jobs) {
            foreach (['Warning', 'Critical'] as $level) {
                $attribute = "queue{$name}{$level}Threshold";
                $nodes[] = $field(
                    $attribute,
                    "$name Jobs $level Threshold",
                    sprintf('Number of %s queue jobs that will trigger a %s status. Set to `0` to disable.', $jobs, strtoupper($level)),
                    (string)$settings->$attribute,
                );
            }
        }

        $nodes[] = $field(
            'npmPath',
            'npm Manifest Path',
            'Directory holding the npm `package.json`, if it is not at or above the project root. Absolute, or relative to the project root. Leave blank to search the project root and up to three parent directories.',
            (string)$settings->npmPath,
        );

        return Ui::make($nodes);
    }

    protected static function createSettings(): Settings
    {
        return new Settings();
    }

    protected function afterInstall(): void
    {
        $configSource = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'config.example.php';
        // Craft 6 reads its config files, and plugins', from Laravel's config/craft directory
        $configTarget = config_path('craft/' . $this->handle . '.php');

        if (!file_exists($configTarget)) {
            File::ensureDirectoryExists(dirname($configTarget));
            copy($configSource, $configTarget);
        }
    }

    /**
     * Warns when the config file still sets a setting this version no longer supports.
     *
     * The backup exclusion settings used to keep table data out of `craft db/backup`. They are
     * ignored now, so a site that relied on them is dumping those tables in full again, and nothing
     * else would say so. `allowPhpInfo` is ignored because phpinfo() output is no longer reported.
     * The warning is written at most once a day, so that a cron running `craft queue/run` every
     * minute, or a busy site, does not fill the log with it.
     */
    private function warnAboutRemovedSettings(): void
    {
        $removed = Settings::removedSettingsIn($this->getSettings()->getFileConfig());

        if ($removed === []) {
            return;
        }

        try {
            // add() only succeeds when the key is absent, so one request a day gets to write.
            $due = Craft::$app->getCache()->add('phonehome:removed-settings-warning', true, 86400);
        } catch (\Throwable) {
            $due = true;
        }

        if ($due) {
            self::warning(Settings::removedSettingsWarning($removed));
        }
    }

    private function registerSiteActionRoutes(): void
    {
        if ($this->app instanceof CachesRoutes && $this->app->routesAreCached()) {
            return;
        }

        $routes = $this->app->get(Routes::class);

        $this->app['router']
            ->middleware(['craft', 'craft.web'])
            ->prefix($routes->joinRoutePrefix([$routes->actionTriggerRoutePrefix(), $this->handle]))
            ->group(dirname(__DIR__) . '/routes/site-actions.php');
    }

    private function attachEventHandlers(): void
    {
        Event::on(
            Report::class,
            Report::EVENT_REGISTER_STATUS_CHECKS,
            function(RegisterStatusChecksEvent $event) {
                // Register the built-in queue status check
                $event->checks[] = QueueStatusCheck::class;
            },
            // Prepended: plugins boot after the site, and the built-in check is listed first
            append: false,
        );
    }
}
