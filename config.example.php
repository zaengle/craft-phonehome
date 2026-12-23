<?php
/**
 * Phonehome plugin for Craft CMS 6.x
 *
 * This file belongs at config/craft/phonehome.php
 *
 * @link      https://zaengle.com/
 * @copyright Copyright (c) 2025 Zaengle Corp
 *
 */

return [
//    // The name of the environment variable holding the token, in single quotes. The plugin resolves
//    // it when it checks a request, so the secret itself never sits in settings or the control panel.
//    // Use a random value of at least 32 characters, e.g. the output of `openssl rand -hex 32`.
//    // A shorter token is refused, and the site rejects every request until it is replaced.
//    'token' => '$PHONEHOME_TOKEN',
//
//    // Directory holding the npm package.json, if it is not at or above @root.
//    // Absolute, or relative to @root. Leave unset to search @root and up to three parents.
//    'npmPath' => 'frontend',
//
//    // Return the full report instead of only the fields the Phone Home dashboard uses. The full
//    // report adds the `meta` section and the rest of `system`: PHP, the image driver, Craft's
//    // update status, requirements and aliases, and the Yii, Twig and Guzzle versions. It is meant
//    // as a troubleshooting aid, so turn it on while you need it and off again afterwards. It is
//    // read only from this file, and no request can turn it on.
//    'fullReport' => false,
//
//    // Environment variables to report in the API's `meta` section, which only the full report
//    // carries, so this has no effect unless `fullReport` is true. This and the `verification`
//    // setting are read only from this file.
//    // Sensitive-looking values are masked, and credentials are stripped from URLs.
//    'additionalEnvKeys' => [
//        'MY_CUSTOM_ENV_KEY',
//    ],
//
//    // Queue Status Check Thresholds
//    'queueFailedWarningThreshold' => 3,
//    'queueFailedCriticalThreshold' => 6,
//    'queueDelayedWarningThreshold' => 20,
//    'queueDelayedCriticalThreshold' => 50,
//    'queuePendingWarningThreshold' => 20,
//    'queuePendingCriticalThreshold' => 50,
//
//    // Opt-in deployment verification. A runner reads these pages from the API and captures and
//    // asserts each one before and after a deployment. Paths are site-relative; the runner is told
//    // which origin to resolve them against separately. Leave unset to report verification as
//    // disabled. Any invalid page invalidates the whole manifest rather than silently reducing
//    // coverage, so a typo fails the run instead of shrinking it.
//    'verification' => [
//        // Where the report reads the deployed commit from, when the host records it somewhere the
//        // default sources do not look. Both are optional. Without them the report tries
//        // PHONE_HOME_REVISION, a REVISION file at the project root and then .git/HEAD. The file
//        // path is relative to the project root and may not contain "..".
//        'revisionEnv' => 'DEPLOYED_COMMIT',
//        'revisionFile' => 'storage/release-sha',
//        'pages' => [
//            ['id' => 'home', 'path' => '/', 'assert' => ['visible' => '[data-testid="site-header"]']],
//            ['id' => 'contact', 'path' => '/contact', 'assert' => ['visible' => '[data-testid="contact-form"]']],
//            // Anything that legitimately differs between two runs -- a rotating testimonial, a
//            // relative date, a visitor counter -- has to be masked or it reports a change every
//            // time, and a check that cries wolf is a check nobody reads. A mask is coverage given
//            // up, so keep the list short and never mask the element being asserted on.
//            [
//                'id' => 'home',
//                'path' => '/',
//                'assert' => ['visible' => '[data-testid="site-header"]'],
//                'mask' => ['[data-testid="rotating-testimonial"]', '.published-ago'],
//            ],
//        ],
//    ],
];
