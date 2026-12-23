<?php

namespace zaengle\phonehome\services;

use CraftCms\Cms\Gql\Settings as GqlSettings;
use CraftCms\Cms\Support\DateTimeHelper;
use CraftCms\Cms\Support\Facades\Gql;
use CraftCms\Cms\Support\Facades\Plugins;
use CraftCms\Cms\Support\Facades\ProjectConfig;
use Illuminate\Contracts\Cache\Repository;
use Throwable;
use yii\base\Component;
use zaengle\phonehome\helpers\FormFeatures;
use zaengle\phonehome\PhoneHome;

/**
 * Answers which features a site has switched on. A null answer means it could not be established.
 */
class Features extends Component
{
    private const CACHE_KEY = 'phonehome.features.scan.v1'; // Bump when the cached shape changes
    private const CACHE_DURATION = 43200;
    private const FAILED_CACHE_DURATION = 600;
    // Longer than the 12 hours between the app's pings, so the ping after a crashed scan skips it
    private const UNFINISHED_CACHE_DURATION = 64800;

    /** Whether a check has thrown since this was last reset. */
    private bool $failed = false;

    /**
     * The GraphQL and registration settings are cheap, so they are read every time. Forms are
     * cached for 12 hours; `cached_at` says when they were last checked.
     */
    public function collect(): array
    {
        $scan = $this->cachedScan();

        return [
            'graphql' => [
                'enabled' => $this->attempt(fn() => $this->graphqlEnabled()),
                'public' => $this->attempt(fn() => $this->publicGraphql()),
            ],
            'public_registration' => $this->attempt(fn() => $this->publicRegistration()),
            'forms' => $scan['forms'],
            'cached_at' => $scan['cached_at'],
        ];
    }

    private function cachedScan(): array
    {
        // A cache that is down must not take the report with it
        // The key names the form plugin versions, so installing or removing one is seen at once
        $key = implode('|', [
            self::CACHE_KEY,
            $this->attempt(fn() => $this->getPlugin('formie')?->getVersion()),
            $this->attempt(fn() => $this->getPlugin('freeform')?->getVersion()),
        ]);
        $cached = $this->attempt(fn() => $this->cache()->get($key));

        if (is_array($cached)) {
            return $cached;
        }

        // PHP cannot catch a time or memory limit. Storing "unknown" first means that a scan which
        // hits one does not run again, and fail the request, on every ping.
        $unfinished = ['forms' => ['formie' => null, 'freeform' => null], 'cached_at' => gmdate(DATE_ATOM)];
        $this->attempt(fn() => $this->cache()->set($key, $unfinished, self::UNFINISHED_CACHE_DURATION));

        $this->failed = false;

        $scan = [
            'forms' => [
                'formie' => $this->attempt(fn() => $this->formie()),
                'freeform' => $this->attempt(fn() => $this->freeform()),
            ],
            'cached_at' => gmdate(DATE_ATOM),
        ];

        // A failed check is tried again after 10 minutes, not on every request and not in 12 hours
        $duration = $this->failed ? self::FAILED_CACHE_DURATION : self::CACHE_DURATION;
        $this->attempt(fn() => $this->cache()->set($key, $scan, $duration));

        return $scan;
    }

    protected function cache(): Repository
    {
        return app('cache.store');
    }

    /**
     * @phpstan-impure It records a failure.
     */
    private function attempt(callable $check): mixed
    {
        try {
            return $check();
        } catch (Throwable $e) {
            $this->failed = true;
            $this->logError('Feature check failed: ' . $e->getMessage());

            return null;
        }
    }

    protected function logError(string $message): void
    {
        PhoneHome::error($message);
    }

    protected function graphqlEnabled(): bool
    {
        // Craft 6 keeps this in its GraphQL settings. The `enableGql` config setting is deprecated.
        return app(GqlSettings::class)->enabled;
    }

    /**
     * Read from project config and the schema list. `Gql::getPublicToken()` must not be used here,
     * because it creates and saves a public schema when a site has none.
     */
    protected function publicGraphql(): bool
    {
        $token = $this->publicTokenConfig();

        if (!$this->graphqlEnabled() || empty($token['enabled'])) {
            return false;
        }

        // Only the instant is compared, so it is not converted to the site's time zone
        $expiry = DateTimeHelper::toDateTime($token['expiryDate'] ?? false, setToSystemTimeZone: false) ?: null;

        if ($expiry !== null && $expiry->getTimestamp() <= time()) {
            return false;
        }

        foreach ($this->schemas() as $schema) {
            if ($schema->isPublic) {
                return !empty($schema->scope);
            }
        }

        return false;
    }

    protected function publicTokenConfig(): array
    {
        return ProjectConfig::get('graphql.publicToken') ?? [];
    }

    protected function schemas(): iterable
    {
        return Gql::getSchemas();
    }

    protected function getPlugin(string $handle): mixed
    {
        return Plugins::getPlugin($handle);
    }

    protected function publicRegistration(): bool
    {
        return (bool)ProjectConfig::get('users.allowPublicRegistration');
    }

    /**
     * Null when Formie is not installed and enabled.
     */
    protected function formie(): ?array
    {
        $plugin = $this->getPlugin('formie');

        if ($plugin === null) {
            return null;
        }

        $service = $plugin->getForms();

        // The argument asks Formie 4 for every site's forms. Formie 2 and 3 ignore it.
        $allForms = method_exists($service, 'getAllFormsWithLayouts')
            ? $service->getAllFormsWithLayouts(true)
            : $service->getAllForms(true);

        $forms = [];

        foreach ($allForms as $form) {
            // Formie 2 and 3 name this getCustomFields(). flatten() adds any nested fields.
            $fields = FormFeatures::flatten(
                method_exists($form, 'getCustomFields') ? $form->getCustomFields() : $form->getFields(),
            );

            $integrations = array_values($form->settings->getEnabledIntegrations());

            $forms[] = $this->describeForm(
                count($form->getPages()),
                $fields,
                $integrations,
                $this->formieFieldIntegrations($fields),
            );
        }

        return FormFeatures::summarise($forms);
    }

    /**
     * Null when Freeform is not installed and enabled.
     */
    protected function freeform(): ?array
    {
        $plugin = $this->getPlugin('freeform');

        if ($plugin === null) {
            return null;
        }

        // Archived forms are counted: a template that names one still renders it
        $allForms = $plugin->forms->getAllForms();

        $forms = [];

        foreach ($allForms as $form) {
            // Verified on Freeform 5. A version without this method reports unknown.
            $integrations = method_exists($plugin->integrations, 'getForForm')
                ? array_values($plugin->integrations->getForForm($form, null, true))
                : null;

            $pages = $form->getPages();
            $fields = $this->freeformFields($form->getLayout()->getFields());
            $forms[] = $this->describeForm(
                is_countable($pages) ? count($pages) : iterator_count($pages),
                $fields,
                $integrations,
                $this->freeformFieldIntegrations($fields),
            );
        }

        return FormFeatures::summarise($forms);
    }

    /**
     * Payment and address providers are chosen on a Formie field, not in the form's integrations.
     * One switched off in Formie's settings is counted too: a field that already names it can
     * still use it.
     *
     * @param list<object> $fields
     * @return list<object>
     */
    private function formieFieldIntegrations(array $fields): array
    {
        $result = [];

        foreach ($fields as $field) {
            foreach (['getPaymentIntegration', 'getAddressProviderIntegration'] as $method) {
                $integration = method_exists($field, $method) ? $field->$method() : null;

                if ($integration !== null) {
                    $result[] = $integration;
                }
            }
        }

        return $result;
    }

    /**
     * AI, Stripe and Mollie fields use their integration whether or not the form switches it on.
     * PayPal and Square need the form to, but a field naming one the form has off is still counted.
     *
     * @param list<object> $fields
     * @return list<object>
     */
    private function freeformFieldIntegrations(array $fields): array
    {
        $result = [];

        foreach ($fields as $field) {
            $integration = method_exists($field, 'getIntegration') ? $field->getIntegration() : null;

            if ($integration !== null && $integration->isEnabled()) {
                $result[] = $integration;
            }
        }

        return $result;
    }

    /**
     * Freeform lists a Group's children with the form's own fields, but not a Repeater's.
     *
     * @return list<object>
     */
    private function freeformFields(iterable $fields): array
    {
        $result = [];

        foreach ($fields as $field) {
            $result[] = $field;

            if (in_array('Solspace\Freeform\Fields\Implementations\Pro\RepeaterField', $this->lineage($field), true) && method_exists($field, 'getLayout')) {
                foreach ($field->getLayout()?->getRows() ?? [] as $row) {
                    foreach ($row->getFields() as $child) {
                        $result[] = $child;
                    }
                }
            }
        }

        return $result;
    }

    /**
     * @param list<object> $fields Every field, including nested ones
     * @param list<object>|null $integrations The form's enabled integrations, or null when unknown
     * @param list<object> $fieldIntegrations The integrations its fields use
     */
    private function describeForm(int $pages, array $fields, ?array $integrations, array $fieldIntegrations): array
    {
        $signature = false;
        $uploads = false;

        foreach ($fields as $field) {
            $lineage = $this->lineage($field);
            $signature = $signature || FormFeatures::isSignature($lineage);
            $uploads = $uploads || FormFeatures::isUpload($lineage) || FormFeatures::hasUploadColumns($field);
        }

        $all = [...$integrations ?? [], ...$fieldIntegrations];
        $thirdParty = FormFeatures::anyThirdParty(array_map('get_class', $all));
        $createsUsers = null;

        if ($integrations !== null) {
            $createsUsers = FormFeatures::createsUsers(array_map($this->lineage(...), $all));
        } elseif ($thirdParty !== true) {
            // Without the form's own integrations, only a yes can be trusted
            $thirdParty = null;
        }

        return [
            'multistep' => $pages > 1,
            'signature' => $signature,
            'uploads' => $uploads,
            'third_party' => $thirdParty,
            'creates_users' => $createsUsers,
        ];
    }

    /**
     * @return list<string> An object's class and its parents
     */
    private function lineage(object $object): array
    {
        return [get_class($object), ...array_values(class_parents($object))];
    }
}
