<?php

namespace zaengle\phonehome\controllers;

use Craft;
use craft\web\Controller;
use yii\web\BadRequestHttpException;
use yii\web\MethodNotAllowedHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;
use yii\web\UnauthorizedHttpException;
use zaengle\phonehome\enums\TokenDecision;
use zaengle\phonehome\helpers\FailedAttemptLog;
use zaengle\phonehome\helpers\TokenCheck;
use zaengle\phonehome\PhoneHome;
use function CraftCms\Cms\t;

class ApiController extends Controller
{
    /**
     * @inheritdoc
     *
     * Anonymous access is allowed while the system is offline as well as live, so that the token
     * check below always decides the answer. Without the offline flag, Craft would answer an offline
     * site with a 503 before the token was read, which a route that does not exist never gets.
     */
    protected array|bool|int $allowAnonymous = self::ALLOW_ANONYMOUS_LIVE | self::ALLOW_ANONYMOUS_OFFLINE;

    public $enableCsrfValidation = false;

    public function actionIndex(): Response
    {
        $this->checkToken();
        $this->requirePostRequest();
        $this->requireAcceptsJson();

        // phpinfo() output is no longer reported. An `expandPhpInfo` body parameter from an older
        // caller is ignored exactly as if it had not been sent.
        return $this->asJson(PhoneHome::$plugin->report->getInfo());
    }

    /**
     * @throws UnauthorizedHttpException
     * @throws MethodNotAllowedHttpException
     * @throws BadRequestHttpException
     */
    public function actionSchema(): Response
    {
        $this->checkToken();

        if ($this->request->method !== 'GET') {
            throw new MethodNotAllowedHttpException('This endpoint only accepts GET requests');
        }
        $this->requireAcceptsJson();

        return $this->asJson(PhoneHome::getSchema());
    }

    /**
     * Rejects the request unless its `X-Auth-Token` header matches the configured token.
     *
     * Outside dev mode every failure gets the same 404 that Craft gives an action route that does
     * not exist, whether the system is live or offline. Dev mode keeps descriptive 401s to make
     * setup easier. A configured token shorter than TokenCheck::MIN_LENGTH is refused, so every
     * request is rejected until it is replaced.
     *
     * @throws UnauthorizedHttpException
     * @throws NotFoundHttpException
     */
    protected function checkToken(): void
    {
        $request = Craft::$app->getRequest();
        $provided = $request->getHeaders()->get('X-Auth-Token');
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
                $this->logRejection($request->getUserIP() ?? 'unknown', $provided, $configured);

                throw new UnauthorizedHttpException(TokenCheck::failureReason($provided, $configured));
            case TokenDecision::RejectQuietly:
                $this->logRejection($request->getUserIP() ?? 'unknown', $provided, $configured);

                throw self::notFound();
        }
    }

    /**
     * Logs a rejected request without flooding the log. A failed attempt is logged at most once per
     * FailedAttemptLog::LOG_INTERVAL for each address, and a token that is too short at most once per
     * interval for the whole site. Neither the provided token nor the configured one is ever written
     * to the log.
     *
     * The address is the one Craft's `Request::getUserIP()` reports, which depends on the site's
     * `trustedHosts` and `ipHeaders` config, so it may not be the real client address.
     */
    private function logRejection(string $ip, ?string $provided, ?string $configured): void
    {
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
                $this->action?->getUniqueId() ?? 'phonehome/api',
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
     * Builds the exception Craft throws for an action route that does not exist, in
     * `craft\web\Application::_processActionRequest()`, so that both are rendered the same way.
     * Craft 6 translates it with its own `t()` function.
     */
    public static function notFound(): NotFoundHttpException
    {
        return new NotFoundHttpException(t('Page not found.'));
    }
}
