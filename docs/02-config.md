# Configuring the plugin

Phonehome exposes a single controller endpoint at `/actions/phonehome/api` with information about your Craft installation and the server environment it is installed in. 

The plugin can be configured either via its settings page in the Craft control panel or via its config file, a starter version of which will be automatically created at `config/craft/phonehome.php` as part of the plugin's install command.

## Getting started

The config file supports the following keys:

- `token` - a shared, secret, token that will be used to authenticate requests to the Phone Home API. Use a random string of at least 32 characters, such as the output of `openssl rand -hex 32`. A token shorter than 32 characters is refused: the site rejects every request, even one with the matching token, until the token is replaced. The settings page shows a warning when the token is too short, and the plugin log records an error at most once every five minutes. Set it as a reference to an environment variable, `'$PHONEHOME_TOKEN'`, in single quotes, rather than reading the variable with `getenv()`. The plugin resolves the reference when it checks a request, and the control panel never displays a token that is set in the config file. If the variable is unset, the site has no token and rejects every request.

The token can also be set on the plugin's settings page, but only as an environment variable reference such as `$PHONEHOME_TOKEN`. Plugin settings saved in the control panel are written to project config, which sites commit to their repositories, so the settings page keeps the token out of project config by refusing a token typed in as a value. The reference must be `$` followed by the variable name, with nothing before or after it. The `${PHONEHOME_TOKEN}` form, a reference with a path after it, and an `@alias` are not accepted. A reference to a variable that is unset in the current environment can still be saved, because it may be set elsewhere.

A site that already has a token saved on the settings page as a value keeps working. The settings page shows a warning in place of the value, and the plugin log records a warning on each authenticated request, until the token is moved to an environment variable or to `config/craft/phonehome.php`. To move it, add the token to the environment, for example as `PHONEHOME_TOKEN`, enter `$PHONEHOME_TOKEN` on the settings page and save. Saving the settings page with the token field left empty is refused, and the stored value stays as it was. The old value remains in the history of your project config files.
- `fullReport` - set to `true` to return the full report instead of only the fields the Phone Home dashboard uses. The full report adds the `meta` section and the rest of `system`, as described in [the API documentation](./03-api.md#default-and-full-reports). It is meant as a troubleshooting aid, so turn it on while you need it and off again afterwards. It defaults to `false` and is read only from `config/craft/phonehome.php`. The settings page has no field for it, and no request parameter can turn it on.
- `additionalEnvKeys` - an array of environment keys to include in the API response. These keys will be added to the `meta` section of the response, which only the full report carries, so the setting has no effect unless `fullReport` is `true`. It lets you send custom site-specific or environment-specific data to the Phone Home service. This setting is read only from `config/craft/phonehome.php`. A value whose name Craft considers sensitive is masked, and credentials and query strings are stripped from URL values, so a connection string does not leak its password.

`fullReport`, `additionalEnvKeys` and `verification` are config-file only. A value saved through the control panel or project config is ignored, because these settings decide what the site reports, and that should only be changeable by someone with access to the code.

The `backupExcludeTables` and `backupExcludePatterns` settings were removed in 1.9.0, and the plugin no longer changes database backups in any way. If your config file still sets them, they are ignored, the tables they named are included in full, and the plugin log warns about it once a day. Remove them from `config/craft/phonehome.php`.

Example:

```php
return [
  '*' => [
    // Available transformers that should be registered with Craft
    'token' => '$PHONEHOME_TOKEN',
    'additionalEnvKeys' => ['MY_CUSTOM_KEY', 'ANOTHER_KEY'],
  ],
];
```
- `allowPhpInfo` - this setting is no longer supported, because the plugin no longer reports `phpinfo()` output. A config file that still sets it keeps loading, and the plugin log records a warning at most once a day until it is removed.

## Failed authentication attempts

Requests that fail authentication are logged as warnings in the application log, `storage/logs/laravel.log` by default, with the client IP address, the endpoint and whether the token was missing or wrong. A site with no token configured is logged as such. The token itself is never logged. Each address produces at most one line every five minutes, so repeated failures do not fill the log. A log line looks like this:

```
Failed authentication attempt from 203.0.113.5 to phonehome/api/index (wrong token). Further failed attempts from this address are not logged for 300 seconds.
```

A token shorter than 32 characters is logged as an error instead, at most once every five minutes for the whole site.

The logged address is the one the request reports through Craft's `Request::getUserIP()`. Craft 6 reads forwarded headers only from the proxies Laravel is set to trust, so the logged address may not be the real client address. On a site behind a proxy, load balancer or CDN, configure trusted proxies for the address to be meaningful.

The timing of log lines is kept in Craft's cache, keyed by a hash of the address, and every entry expires on its own. If the cache cannot be used, the failed attempt is not logged and the plugin logs an error about the cache instead.

## Queue status check thresholds

The built-in Queue status check reports the Craft queue's failed, delayed, pending (waiting), and reserved job counts, and scores the first three against the thresholds below. A count that meets or exceeds a threshold reports that status; `CRITICAL` takes precedence over `WARNING`.

| Key | Default | Description |
| --- | --- | --- |
| `queueFailedWarningThreshold` | `3` | Failed jobs that trigger a `WARNING` status |
| `queueFailedCriticalThreshold` | `6` | Failed jobs that trigger a `CRITICAL` status |
| `queueDelayedWarningThreshold` | `20` | Delayed jobs that trigger a `WARNING` status |
| `queueDelayedCriticalThreshold` | `50` | Delayed jobs that trigger a `CRITICAL` status |
| `queuePendingWarningThreshold` | `20` | Pending (waiting) jobs that trigger a `WARNING` status |
| `queuePendingCriticalThreshold` | `50` | Pending (waiting) jobs that trigger a `CRITICAL` status |

"Pending" is the label Craft's control panel uses for waiting jobs; the count is reported as `meta.waiting` in the API response.

Notes:

- Each threshold may be set to an integer or to an env var name (e.g. `'$PHONEHOME_QUEUE_PENDING_CRITICAL'`), the same as `token`.
- Setting a threshold to `0` (or leaving it blank) disables that level. This also means an env var that is missing, empty, or non-numeric disables the level rather than pinning the check to that status.
- Disabling a critical level does **not** disable its warning level. `queuePendingCriticalThreshold => 0` with `queuePendingWarningThreshold => 20` warns at 20 and never escalates.
- If a warning threshold is higher than its matching critical threshold, it is clamped down to the critical value — but only when that critical level is enabled.
- Setting all six to `0` disables queue scoring entirely; the check still reports the counts in `meta`.

The check counts jobs across all queues on the site's default queue connection, and failed jobs from Laravel's failed job store. Laravel's database, Redis and SQS drivers report counts. The `sync` driver runs jobs at once, so its counts are zero. With a driver that has no counts, or a queue that cannot be read, the counts are `null` and the status is `unknown`, unless the failed job count alone already calls for a warning. Jobs on other queue connections are not counted.

Example:

```php
return [
  '*' => [
    'token' => '$PHONEHOME_TOKEN',
    // Only alert on pending jobs once the queue is clearly backed up
    'queuePendingWarningThreshold' => 100,
    'queuePendingCriticalThreshold' => 250,
    // Disable the delayed-jobs check entirely
    'queueDelayedWarningThreshold' => 0,
    'queueDelayedCriticalThreshold' => 0,
  ],
];
```
