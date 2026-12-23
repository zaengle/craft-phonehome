# Phone Home Plugin for Craft CMS

> Monitor the status of your #CraftCMS projects remotely

Phonehome a secure API endpoint that returns comprehensive information about a Craft CMS installation and the server environment it is installed in.

## Requirements

This version requires Craft CMS 6 (currently in beta) and PHP 8.5+. For Craft CMS 4 or 5, use version 2.x.

## Quickstart Installation

```bash
composer require zaengle/craft-phonehome
php artisan craft:plugin:install phonehome
```
then in `config/craft/phonehome.php` add:

```php
return [
     // Your secure token from the Zaengle Phone Home service. Keep the single quotes: the value is
     // the name of the environment variable, which the plugin resolves when it checks a request.
     'token' => '$PHONEHOME_TOKEN',
];
```

Use a random token of at least 32 characters, for example the output of `openssl rand -hex 32`. A shorter token is refused, and the site rejects every request until the token is replaced.

The plugin's settings page also accepts the token, but only as an environment variable reference such as `$PHONEHOME_TOKEN`, so that the token is kept out of project config.

## Documentation

See the full documentation in the [`docs/`](./docs/index.md) directory of this repository.

## What the API Reports

By default, the API returns only the fields the Phone Home dashboard uses: the PHP, Craft and database versions, the operating system, plugins, modules, available updates, npm dependencies, GraphQL, public registration and form features, status checks, the deployed revision and the verification manifest. A site can opt in to the full report, which adds the `meta` section and the rest of `system`, by setting `fullReport` in `config/craft/phonehome.php`. The full report is meant as a troubleshooting aid, and it can only be turned on from the config file:

```php
return [
    'token' => '$PHONEHOME_TOKEN',
    'fullReport' => true,
];
```

See the [API documentation](./docs/03-api.md#default-and-full-reports) for the exact fields in each report.

## API Schema

The plugin provides a JSON schema that defines the structure of the API response. The schema is located at `src/schemas/PhonehomeApi.schema.json` and follows semantic versioning.

You can retrieve the schema via the API endpoint:

```
GET /actions/phonehome/api/schema
X-Auth-Token: your-token-here
```

**Important for contributors**: When modifying the API response structure in `Report::getInfo()`, you must update the schema file accordingly and bump the schema version following semantic versioning rules. See `CLAUDE.md` for detailed schema maintenance guidelines.

## Configuration

### Additional Environment Variables

When the full report is turned on, you can include additional environment variables in the API response by setting `additionalEnvKeys` in your `config/craft/phonehome.php`. This setting is read only from the config file, never from the control panel:

```php
return [
    'token' => '$PHONEHOME_TOKEN',
    'fullReport' => true,
    'additionalEnvKeys' => [
        'MY_CUSTOM_ENV_VAR',
        'DEPLOYMENT_ID',
        'BUILD_NUMBER',
    ],
];
```

These values are included in the `meta` section of the API response. Only the full report carries `meta`, so this setting has no effect unless `fullReport` is also `true`. A value whose name looks sensitive is masked, and credentials are stripped from URL values.

## Extensibility

### Custom Status Checks

You can register custom status checks to monitor application-specific health metrics. Listen for `RegisterStatusChecksEvent`, for example in your app's `AppServiceProvider::boot()`:

```php
use Illuminate\Support\Facades\Event;
use zaengle\phonehome\events\RegisterStatusChecksEvent;

Event::listen(function(RegisterStatusChecksEvent $event) {
    $event->checks[] = MyCustomStatusCheck::class;
});
```

Upgrading from an earlier version: `Report::EVENT_REGISTER_STATUS_CHECKS` and the `yii\base\Event` registration no longer exist. Move your registration to the listener above. A site that keeps the old code gets an error for the missing constant.

Your status check class must implement `StatusCheckInterface`:

```php
use zaengle\phonehome\statuschecks\StatusCheckInterface;
use zaengle\phonehome\models\StatusCheckResult;
use zaengle\phonehome\enums\StatusCheck;

class MyCustomStatusCheck implements StatusCheckInterface
{
    public static function getName(): string
    {
        return 'My Custom Check';
    }

    public static function getDescription(): string
    {
        return 'Monitors custom application metrics';
    }

    public static function check(): StatusCheckResult
    {
        return new StatusCheckResult([
            'name' => self::getName(),
            'status' => StatusCheck::OK,
            'description' => self::getDescription(),
            'meta' => [
                'custom_metric' => 'value',
            ],
        ]);
    }
}
```

## Support

For support, visit the [GitHub repository](https://github.com/zaengle/craft-phonehome).

## Development

See the [development guide](./DEVELOPMENT.md) for details on how to contribute to this project.

