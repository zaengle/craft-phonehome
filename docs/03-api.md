<script setup>
// Access Vite define variables
const apiVersion = __API_VERSION__
</script>


# API Documentation

You can integrate your own monitoring solution that accesses the Phone Home API at `/actions/phonehome/api`. 

## API Versions

The Phone Home API is versioned to ensure compatibility with future changes. The API version in included in an `api_version` key in the response. The current version is `{{ apiVersion }}`.

The API is designed to be stable, but may evolve over time. Always check the version in the response to ensure compatibility with your integration.

The API version uses semantic versioning, which means that:

- **Major version** changes indicate breaking changes that may require updates to your integration.
- **Minor version** changes may introduce new features or improvements without breaking existing functionality.
- **Patch version** changes are for bug fixes and do not affect the API's functionality.

Major/minor/patch versions will always be reflected in the plugin release version. We will commit not to introducing breaking changes outside of major version release.

## Making Requests

- Only `POST` requests are accepted. by the `/actions/phonehome/api` endpoint.
- Only `GET` requests are accepted by the `/actions/phonehome/schema` endpoint.
- Requests must include the correct Bearer token in a `x-auth-token` header.
- Requests must accept JSON responses.
- Outside dev mode, every request that fails authentication is answered with 404 Not Found. A missing token, a wrong token and a site with no token configured all get the same answer, so the endpoint does not reveal that the plugin is installed.
- That 404 is the same one Craft gives an action route that does not exist, with the message "Page not found.", and it is the same whether the system is live or offline.
- A request with the right token is answered while the system is offline as well as while it is live.
- In dev mode, the same failures are answered with 401 Unauthorized and a message that says which check failed.
- A site with no token configured rejects every request. An empty header never matches.
- A site whose token is shorter than 32 characters also rejects every request, even one with the matching token. In dev mode the 401 message says that the configured token is too short.
- Failed requests are logged, at most once every five minutes for each address, as described in [Failed authentication attempts](./02-config#failed-authentication-attempts).

If you are checking a site from outside, a 404 is the expected answer to any request without the right token, and it is not a sign that the API is broken. Check the token first, or turn on dev mode in a local environment to see which check failed.

### Request Options

Earlier versions accepted an `expandPhpInfo` option in the request body that added `phpinfo()` output to the response. The plugin no longer reports `phpinfo()` output. The option is still accepted and is ignored, and `system.php.info` is always `null`.

## API Schema

A JSON Schema for the API response is available at `/actions/phonehome/schema`. This schema describes the structure of the API response, including the fields and their types. You can use this schema to validate the API response in your integration. To avoid unnecessary leaking information, **requests for the schema still check for a valid token**. You can find a static copy of the schema in the `src/schemas/PhonehomeApi.schema.json` file.


## Deployment revision

The `revision` object, added in API version 1.6.0, says what the environment is running, so a deployment can be confirmed by the environment itself rather than by whoever deployed it. Every field is `null` when it cannot be established, and reading it never fails the report.

- `lock_hash` fingerprints the exact package versions `composer.lock` pins. It is a SHA-256 of one `name version reference` line per locked package, including dev packages, sorted and joined with newlines, where the reference is the package's source or dist commit. It needs neither git nor the host. It is deliberately not Composer's own `content-hash`, which covers only `composer.json` and stays the same when an update moves locked versions without touching `composer.json`, as a security update does.
- `commit` is the deployed commit's SHA, lowercased. It is read from the first of these sources that holds a 7-to-40 character hex string: the environment variable named by `verification.revisionEnv`, the file named by `verification.revisionFile`, the `PHONE_HOME_REVISION` environment variable, a `REVISION` file at the project root (which Envoyer and Capistrano-style deploys write), and finally `.git/HEAD` when the release is a git clone (which Forge produces). `.git` is looked for at the project root and then in each parent directory up to three levels above it, so a site that keeps Craft in a subdirectory such as `src/` with the repository above it is covered; a `.git` file left by a worktree is followed to the directory it names. Git is read as files; it is never run.
- `commit_source` names the source that answered, as `env:NAME`, `file:path` or `git`.

Set `PHONE_HOME_REVISION`, or the variable `revisionEnv` names, from the deploy itself, for each release. A value set once in a `.env` file that outlives releases goes on reporting the commit it was set to, and because a reported commit decides the runner's wait, every later comparison then waits until it times out.

The site verification runner waits for the commit when the environment reports one, for the lock hash when it reports only that, and for the Craft and plugin versions when it reports neither, which is what a site on an older plugin gives it. The commit must match the one the runner was given, or abbreviate it. An environment that has already moved on to a later commit does not match, so the comparison ends inconclusive rather than comparing code it was not asked about.

## Sample API Response

 ```json
{
    "api_version": "1.0.0",
    "timestamp": "2025-07-18T09:01:52-04:00",
    "php_version": "8.3.6",
    "craft_version": "5.8.6",
    "craft_edition": "Pro",
    "ip_address": "127.0.0.1",
    "environment": "development",
    "dev_mode": false,
    "composer_lock_updated": "2025-07-17T11:30:53-04:00",
    "revision": {
        "lock_hash": "3f2b6c0e8d1a4b5c9e7f60718293a4b5",
        "commit": "dca2ad2f0c6b8e1a4b3c5d7e9f0a1b2c3d4e5f60",
        "commit_source": "file:REVISION"
    },
    "npm": {
        "status": "ok",
        "package_manager": "npm",
        "manifest_path": ".",
        "lock_updated": "2025-07-17T11:30:53-04:00",
        "dependencies": {
            "vitepress": {
                "constraint": "^1.6.3",
                "version": "1.6.4"
            }
        },
        "dev_dependencies": {
            "auto-changelog": {
                "constraint": "^2.5.0",
                "version": "2.5.0"
            }
        }
    },
    "system": {
        "php": {
            "name": "PHP",
            "version": "8.8.6",
            "info": null
        },
        "os": {
            "name": "Linux",
            "version": "5.4.0-150-generic"
        },
        "database": {
            "name": "MySQL",
            "version": "8.0.42"
        },
        "image": {
            "name": "Imagick",
            "version": "3.7.0 (ImageMagick 6.9.10-23)"
        },
        "craft": {
            "version": "5.8.6",
            "edition": "Pro",
            "update_status": {
                "total_available_updates": 1,
                "pending_migrations": [],
                "was_craft_breakpoint_skipped": false,
                "is_update_pending": false,
                "is_craft_update_pending": false,
                "is_plugin_update_pending": false,
                "is_critical_update_available": false
            },
            "requirements": [
                {
                    "name": "PHP 8.2+",
                    "mandatory": true,
                    "condition": true,
                    "memo": "PHP 8.2 or later is required.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "MySQL 8.0.17+",
                    "mandatory": true,
                    "condition": true,
                    "memo": "MySQL 8.0.17 or higher is required to run Craft CMS.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "MySQL InnoDB support",
                    "mandatory": true,
                    "condition": true,
                    "memo": "Craft CMS requires the MySQL InnoDB storage engine to run.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "MySQL timezone support",
                    "mandatory": false,
                    "condition": false,
                    "memo": "MySQL should be configured with <a rel='noopener' target='_blank' href='https://dev.mysql.com/doc/refman/8.0/en/time-zone-support.html'>full timezone support</a>.",
                    "error": false,
                    "warning": true
                },
                {
                    "name": "Sensitive folders should not be publicly accessible",
                    "mandatory": false,
                    "condition": true,
                    "memo": "All of your Craft folders appear to be above your web root.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "BCMath extension",
                    "mandatory": true,
                    "condition": true,
                    "memo": "The <a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/book.bc.php\">BCMath</a> extension is required.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "ctype extension",
                    "mandatory": true,
                    "condition": true,
                    "memo": "The <a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/book.ctype.php\">ctype</a> extension is required.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "cURL extension",
                    "mandatory": true,
                    "condition": true,
                    "memo": "The <a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/book.curl.php\">cURL</a> extension is required.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "DOM extension",
                    "mandatory": true,
                    "condition": true,
                    "memo": "The <a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/book.dom.php\">DOM</a> extension is required.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "Fileinfo extension",
                    "mandatory": true,
                    "condition": true,
                    "memo": "The <a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/book.fileinfo.php\">Fileinfo</a> extension required.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "GD extension or ImageMagick extension",
                    "mandatory": false,
                    "condition": true,
                    "memo": "When using Craft's default image transformer, the <a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/book.image.php\">GD</a> or <a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/book.imagick.php\">ImageMagick</a> extension is required. ImageMagick is recommended as it adds animated GIF support, and preserves 8-bit and 24-bit PNGs during image transforms.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "iconv extension",
                    "mandatory": true,
                    "condition": true,
                    "memo": "<a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/book.iconv.php\">iconv</a> is required for more robust character set conversion support.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "Intl extension",
                    "mandatory": true,
                    "condition": true,
                    "memo": "The <a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/book.intl.php\">Intl</a> extension (version 1.0.2+) is recommended.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "JSON extension",
                    "mandatory": true,
                    "condition": true,
                    "memo": "The <a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/book.json.php\">JSON</a> extension is required for JSON encoding and decoding.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "Multibyte String extension (with Function Overloading disabled)",
                    "mandatory": true,
                    "condition": true,
                    "memo": "Craft CMS requires the <a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/book.mbstring.php\">Multibyte String</a> extension with <a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/mbstring.overload.php\">Function Overloading</a> disabled in order to run.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "OPcache extension (with save_comments)",
                    "mandatory": true,
                    "condition": true,
                    "memo": "The <a rel=\"noopener\" target=\"_blank\" href=\"https://www.php.net/manual/en/opcache.configuration.php#ini.opcache.save-comments\">opcache.save_comments</a> configuration setting must be enabled.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "OpenSSL extension",
                    "mandatory": true,
                    "condition": true,
                    "memo": "The <a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/book.openssl.php\">OpenSSL</a> extension is required.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "PCRE extension (with UTF-8 support)",
                    "mandatory": true,
                    "condition": true,
                    "memo": "The <a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/book.pcre.php\">PCRE</a> extension is required and it must be compiled to support UTF-8.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "PDO extension",
                    "mandatory": true,
                    "condition": true,
                    "memo": "The <a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/book.pdo.php\">PDO</a> extension is required.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "PDO MySQL extension",
                    "mandatory": true,
                    "condition": true,
                    "memo": "The <a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/ref.pdo-mysql.php\">PDO MySQL</a> extension is required.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "Reflection extension",
                    "mandatory": true,
                    "condition": true,
                    "memo": "The <a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/class.reflectionextension.php\">Reflection</a> extension is required.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "SPL extension",
                    "mandatory": true,
                    "condition": true,
                    "memo": "The <a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/book.spl.php\">SPL</a> extension is required.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "Zip extension",
                    "mandatory": true,
                    "condition": true,
                    "memo": "The <a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/book.zip.php\">zip</a> extension is required for zip and unzip operations.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "ignore_user_abort()",
                    "mandatory": false,
                    "condition": true,
                    "memo": "<a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/function.ignore-user-abort.php\">ignore_user_abort()</a> must be enabled in your PHP configuration for the native web-based queue runner to work.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "password_hash()",
                    "mandatory": true,
                    "condition": true,
                    "memo": "The <a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/function.password-hash.php\">password_hash()</a> function is required so Craft can create secure passwords.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "proc_close()",
                    "mandatory": false,
                    "condition": true,
                    "memo": "The <a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/function.proc-close.php\">proc_close()</a> function is required for Plugin Store operations as well as sending emails.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "proc_get_status()",
                    "mandatory": false,
                    "condition": true,
                    "memo": "The <a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/function.proc-get-status.php\">proc_get_status()</a> function is required for Plugin Store operations as well as sending emails.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "proc_open()",
                    "mandatory": false,
                    "condition": true,
                    "memo": "The <a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/function.proc-open.php\">proc_open()</a> function is required for Plugin Store operations as well as sending emails.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "proc_terminate()",
                    "mandatory": false,
                    "condition": true,
                    "memo": "The <a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/function.proc-terminate.php\">proc_terminate()</a> function is required for Plugin Store operations as well as sending emails.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "allow_url_fopen",
                    "mandatory": false,
                    "condition": "1",
                    "memo": "<a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/filesystem.configuration.php#ini.allow-url-fopen\">allow_url_fopen</a> must be enabled in your PHP configuration for Plugin Store and updating operations.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "ini_set calls",
                    "mandatory": true,
                    "condition": true,
                    "memo": "Calls to <a rel=\"noopener\" target=\"_blank\" href=\"https://php.net/manual/en/function.ini-set.php\">ini_set</a> are working correctly.",
                    "error": false,
                    "warning": false
                },
                {
                    "name": "Memory Limit",
                    "mandatory": false,
                    "condition": true,
                    "memo": "Craft requires a minimum PHP memory limit of 256M. The memory_limit directive in php.ini is currently set to 512M.",
                    "error": false,
                    "warning": false
                }
            ],
            "aliases": {
                "@app": "vendor/craftcms/cms/src",
                "@appicons": "vendor/craftcms/cms/src/icons/solid",
                "@web": "https://example.com",
                "@tmp": "(outside project root)",
                // ... other aliases
            }
        },
        "Yii": "2.0.52",
        "Twig": "v3.15.0",
        "Guzzle": "7.9.3"
    },
    "plugins": {
        "conventions": {
            "name": "Conventions",
            "handle": "conventions",
            "description": "Craft Conventions",
            "version": "5.1.0",
            "is_installed": true,
            "is_enabled": true,
            "is_upgrade_available": false
        },
        "imageguru": {
            "name": "Image Guru",
            "handle": "imageguru",
            "description": "Streamline your Image Transforms",
            "version": "5.1.1",
            "is_installed": true,
            "is_enabled": true,
            "is_upgrade_available": false
        },
        "phonehome": {
            "name": "Phone Home",
            "handle": "phonehome",
            "description": "Phone Home plugin for Craft CMS",
            "version": "dev-develop",
            "is_installed": true,
            "is_enabled": true,
            "is_upgrade_available": false
        },
        "readtime": {
            "name": "Read Time",
            "handle": "readtime",
            "description": "Craft Read Time",
            "version": "1.0.1",
            "is_installed": true,
            "is_enabled": true,
            "is_upgrade_available": false
        },
        "toolbelt": {
            "name": "Toolbelt",
            "handle": "toolbelt",
            "description": "Utility tools for CraftCMS projects",
            "version": "5.0.7",
            "is_installed": true,
            "is_enabled": true,
            "is_upgrade_available": true
        }
    },
    "modules": {
        "my-module": {
            "class": "modules\\Module"
        }
    },
    "updates": [
        {
            "name": "Toolbelt",
            "abandoned": false,
            "status": "available",
            "version": "5.1.0",
            "package": "zaengle/craft-toolbelt",
            "critical": false,
            "release_date": "2025-07-15T10:00:00-04:00"
        }
    ],
    "meta": []
}
```

### The npm section

The `npm` section is always an object, never `null`. Its `status` field says how collection went, so that a
site which genuinely has no npm dependencies can be told apart from a site whose dependencies could not be
read. When a status other than `ok` is reported, the remaining fields are still present, and `dependencies`
and `dev_dependencies` are empty objects if nothing could be read.

| `status` | Meaning |
| --- | --- |
| `ok` | The `package.json` was read, and the `package-lock.json` was read and parsed. |
| `no_manifest` | There is no `package.json`, so the site genuinely has no npm dependencies. |
| `unreadable_manifest` | The manifest could not be read or parsed, either because a `package.json` is present but unreadable or because the project root could not be resolved. |
| `no_lockfile` | The manifest was read, but no lockfile of any kind was found. |
| `unsupported_lockfile` | The manifest was read, and a `yarn.lock` or `pnpm-lock.yaml` was found. |
| `unreadable_lockfile` | The manifest was read, but the lockfile could not be read or parsed. |

When `status` is `unreadable_lockfile`, `package_manager` and `lock_updated` may both be `null`, because the
failure can happen before detection completes. A `null` `package_manager` therefore means either that no
lockfile was found or that detection could not be completed, and the `status` field is what distinguishes
the two.

#### Where the manifest is looked for

The npm manifest is not always beside `composer.json`. A common Craft convention puts the CMS in a
subdirectory, so `@root` resolves one level below the repository root where `package.json` and
`package-lock.json` actually live. The lookup order is:

1. The `npmPath` setting, when set. It may be absolute, or relative to `@root`. If no `package.json`
   is found there the section reports `no_manifest` rather than falling back to the search, so that a
   misconfigured path cannot look like it is working.
2. Otherwise `@root` itself, then each parent directory in turn, up to three levels above `@root`.
   The search stops at the first `package.json` found and never walks above the filesystem root.

The lockfile is always resolved from the same directory as the manifest that was read, never from
`@root`, so a manifest found by walking up is not paired with an unrelated lockfile.

`manifest_path` reports where the manifest was actually read from, relative to `@root`, for example
`.` or `..`. It is always relative, so no absolute server path is disclosed, and it makes a
misplaced or misconfigured manifest diagnosable from the report itself without shell access.

Only the one located `package.json` is read. A monorepo using npm workspaces therefore reports that
manifest only, and packages declared in its workspace manifests are not included.

Resolved versions come from `package-lock.json` only, and both the v1 layout and the v2 and v3 layouts are
supported. A `yarn.lock` or a `pnpm-lock.yaml` is detected and named in `package_manager`, but it is not
parsed, so every declared package reports a `version` of `null` in that case. If a project carries both a
`package-lock.json` and another lockfile, the `package-lock.json` is the one that is parsed.

Only top-level installs are matched, so a nested transitive copy of a package cannot clobber the version of
a package the project declares itself.

Credentials are stripped from URL constraints and resolved versions, so a `https://user:password@host/...`
value is reported as `https://host/...`. The conventional `git@` SSH user is preserved.
The query string is removed from URL values as well, because private registries often carry an access token
there. The fragment is kept, so a git dependency such as `git+https://host/repo.git#v1.2.3` still names its ref.

### Redaction

The report never includes an absolute server path in `system.craft.aliases`. An alias that points inside the
project root is given relative to it, and one that points anywhere else is given as `(outside project root)`.
A value starting with `/` outside the project root is left as it is only when the alias is named as a URL, which
means `@web` or any alias ending in `Url`, such as `@uploadsUrl` pointing at `/uploads`. Every other such value is
treated as a server path and given as `(outside project root)`.

As a last line of defence, any string anywhere in the report that contains one of the site's known secrets has
that value replaced with `[redacted]`. The known secrets are these:

- The plugin token, Craft's `securityKey` and the database password.
- The password of the Redis connection behind the cache component, the session component and a `redis`
  component, when any of them uses Redis.
- The settings of the system email transport whose names look sensitive, such as the SMTP password, resolved from
  any environment variable reference.
- The values of the `additionalEnvKeys` variables whose names look sensitive, using the same name check Craft
  uses to mask values elsewhere.

Each secret is matched as it is and in its URL-encoded, HTML-escaped and JSON-escaped forms. Secrets shorter than
eight characters are skipped, so that a trivial value cannot corrupt unrelated parts of the report. A secret that
cannot be read, because the component is missing or fails to load, is skipped and the failure is logged.

After that, the password in any URL of the form `scheme://user:password@host` is replaced with `[redacted]`, as is
the value of an `auth`, `password` or `pass` query parameter. The rest of the URL is kept, and a URL without
credentials is unchanged.
