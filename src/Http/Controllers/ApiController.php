<?php

namespace zaengle\phonehome\Http\Controllers;

use Craft;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use zaengle\phonehome\enums\TokenDecision;
use zaengle\phonehome\helpers\FailedAttemptLog;
use zaengle\phonehome\helpers\TokenCheck;
use zaengle\phonehome\PhoneHome;
use function CraftCms\Cms\t;

class ApiController
{
    public function index(Request $request): JsonResponse
    {
        $this->checkToken($request);
        abort_unless($request->isMethod('POST'), 405, 'Post request required');
        $this->requireAcceptsJson($request);

        // phpinfo() output is no longer reported. An `expandPhpInfo` body parameter from an older
        // caller is ignored exactly as if it had not been sent.
        return response()->json(PhoneHome::$plugin->report->getInfo());
    }

    public function schema(Request $request): JsonResponse
    {
        $this->checkToken($request);
        abort_unless($request->getRealMethod() === 'GET', 405, 'This endpoint only accepts GET requests');
        $this->requireAcceptsJson($request);

        return response()->json(PhoneHome::getSchema());
    }

    /**
     * Requires `application/json` to be named. A wildcard Accept header is not enough.
     */
    private function requireAcceptsJson(Request $request): void
    {
        abort_unless(
            in_array('application/json', $request->getAcceptableContentTypes(), true),
            400,
            'Request must accept JSON in response',
        );
    }

    /**
     * Rejects the request unless its `X-Auth-Token` header matches the configured token.
     *
     * Outside dev mode every failure gets the same 404 that Craft gives an action route that does
     * not exist, whether the system is live or offline. Dev mode keeps descriptive 401s to make
     * setup easier. A configured token shorter than TokenCheck::MIN_LENGTH is refused, so every
     * request is rejected until it is replaced.
     *
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException
     */
    protected function checkToken(Request $request): void
    {
        $provided = $request->headers->get('X-Auth-Token');
        $provided = is_string($provided) ? $provided : null;
        $settings = PhoneHome::$plugin->getSettings();
        $configured = $settings->getToken();

        switch (TokenCheck::decide($provided, $configured, app()->hasDebugModeEnabled())) {
            case TokenDecision::Accept:
                if ($settings->getTokenStoredAsLiteral()) {
                    PhoneHome::warning('The Phone Home token is saved in project config as a value. Store it in an environment variable and enter it on the plugin settings page as $VARIABLE_NAME, or set it in config/craft/phonehome.php.');
                }

                return;
            case TokenDecision::RejectLoudly:
                $this->logRejection($request, $provided, $configured);

                abort(401, TokenCheck::failureReason($provided, $configured));
                // no break: abort() throws
            case TokenDecision::RejectQuietly:
                $this->logRejection($request, $provided, $configured);

                throw self::notFound();
        }
    }

    /**
     * Logs a rejected request without flooding the log. A failed attempt is logged at most once per
     * FailedAttemptLog::LOG_INTERVAL for each address, and a token that is too short at most once per
     * interval for the whole site. Neither the provided token nor the configured one is ever written
     * to the log.
     *
     * The address is the one Laravel's `Request::ip()` reports, which depends on the site's trusted
     * proxies, so it may not be the real client address.
     */
    private function logRejection(Request $request, ?string $provided, ?string $configured): void
    {
        $ip = $request->ip() ?? 'unknown';
        $log = new FailedAttemptLog(Craft::$app->getCache());

        if ($configured !== null && $configured !== '' && TokenCheck::isShort($configured)) {
            if ($log->shouldLogConfigProblem('short-token')) {
                PhoneHome::error(sprintf(
                    'The configured Phone Home token is too short to be accepted, so every request is refused. Replace it with a random value of at least %d characters.',
                    TokenCheck::MIN_LENGTH,
                ));
            }
        } elseif ($log->shouldLog($ip)) {
            PhoneHome::warning(sprintf(
                'Failed authentication attempt from %s to %s (%s). Further failed attempts from this address are not logged for %d seconds.',
                $ip,
                'phonehome/' . ($request->is('*/schema') ? 'api/schema' : 'api/index'),
                self::rejectionReason($provided, $configured),
                FailedAttemptLog::LOG_INTERVAL,
            ));
        }

        $failure = $log->failed();

        if ($failure !== null) {
            PhoneHome::error(sprintf(
                'The cache could not be used to throttle failed authentication attempt logging, so this attempt was not logged: %s',
                $failure->getMessage(),
            ));
        }
    }

    /**
     * Names the category of a rejection for the log, without any part of either token.
     */
    private static function rejectionReason(?string $provided, ?string $configured): string
    {
        if ($configured === null || $configured === '') {
            return 'no token configured';
        }

        return $provided === null || $provided === '' ? 'missing token' : 'wrong token';
    }

    /**
     * The exception for a rejected token. It is meant to render like an action route that does not
     * exist.
     */
    public static function notFound(): NotFoundHttpException
    {
        return new NotFoundHttpException(t('Page not found.'));
    }
}
