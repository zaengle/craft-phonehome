<?php

namespace zaengle\phonehome;

use Craft;
use craft\base\Plugin as BasePlugin;
use Illuminate\Support\Facades\File;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;
use yii\base\Event;
use yii\base\Exception;
use zaengle\phonehome\events\RegisterStatusChecksEvent;
use zaengle\phonehome\models\Settings;
use zaengle\phonehome\services\Features;
use zaengle\phonehome\services\Report;
use zaengle\phonehome\services\Verification;
use zaengle\phonehome\statuschecks\QueueStatusCheck;
use zaengle\phonehome\traits\HasOwnLogFile;

/**
 * @property  Settings $settings
 * @property-read Report $report
 * @property-read Verification $verification
 * @property-read Features $features
 * @method    Settings getSettings()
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

    public function init(): void
    {
        parent::init();
        self::$plugin = $this;

        if (Craft::$app->request->isConsoleRequest) {
            $this->controllerNamespace = 'zaengle\\phonehome\\console\\controllers';
        } else {
            $this->controllerNamespace = 'zaengle\\phonehome\\controllers';
        }

        $this->attachEventHandlers();

        $this->warnAboutRemovedSettings();

        self::info('PhoneHome plugin initialized');
    }

    public static function config(): array
    {
        return [
            'components' => [
                'report' => Report::class,
                'features' => Features::class,
                'verification' => Verification::class,
            ],
        ];
    }

    protected function createSettingsModel(): Settings
    {
        return new Settings();
    }

    /**
     * Returns the rendered settings HTML, which will be inserted into the content
     * block on the settings page.
     *
     * @return string The rendered settings HTML
     * @throws LoaderError
     * @throws RuntimeError
     * @throws SyntaxError
     * @throws Exception
     */
    protected function settingsHtml(): string
    {
        // Get and pre-validate the settings
        $settings = $this->getSettings();
        $settings->validate();

        return Craft::$app->view->renderTemplate(
            'phonehome/settings',
            [
                'settings' => $this->getSettings(),
                'overrides' => array_keys(config('craft.' . strtolower($this->handle), [])),
            ]
        );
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

    private function attachEventHandlers(): void
    {
        Event::on(
            Report::class,
            Report::EVENT_REGISTER_STATUS_CHECKS,
            function(RegisterStatusChecksEvent $event) {
                // Register the built-in queue status check
                $event->checks[] = QueueStatusCheck::class;
            }
        );
    }
}
