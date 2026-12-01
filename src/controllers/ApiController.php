<?php

namespace zaengle\phonehome\controllers;

use Craft;
use craft\helpers\App;
use craft\web\Controller;
use yii\web\BadRequestHttpException;
use yii\web\MethodNotAllowedHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;
use yii\web\UnauthorizedHttpException;
use zaengle\phonehome\enums\TokenDecision;
use zaengle\phonehome\helpers\TokenCheck;
use zaengle\phonehome\PhoneHome;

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

        // Honoured only when the config file allows it. Otherwise the parameter is ignored exactly as
        // if it had not been sent, so a token alone is never enough to read the PHP environment.
        $expandPhpInfo = PhoneHome::$plugin->getSettings()->getAllowPhpInfo()
            && filter_var($this->request->getBodyParam('expandPhpInfo', false), FILTER_VALIDATE_BOOLEAN);

        return $this->asJson(PhoneHome::$plugin->report->getInfo($expandPhpInfo));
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
     * setup easier.
     *
     * @throws UnauthorizedHttpException
     * @throws NotFoundHttpException
     */
    protected function checkToken(): void
    {
        $provided = Craft::$app->getRequest()->getHeaders()->get('X-Auth-Token');
        $provided = is_string($provided) ? $provided : null;
        $settings = PhoneHome::$plugin->getSettings();
        $configured = $settings->getToken();

        switch (TokenCheck::decide($provided, $configured, App::devMode())) {
            case TokenDecision::Accept:
                if ($settings->getTokenStoredAsLiteral()) {
                    PhoneHome::warning('The Phone Home token is saved in project config as a value. Store it in an environment variable and enter it on the plugin settings page as $VARIABLE_NAME, or set it in config/phonehome.php.');
                }

                if ($configured !== null && TokenCheck::isShort($configured)) {
                    PhoneHome::warning(sprintf(
                        'The Phone Home token is shorter than %d characters. Replace it with a longer random value.',
                        TokenCheck::MIN_LENGTH,
                    ));
                }

                return;
            case TokenDecision::RejectLoudly:
                throw new UnauthorizedHttpException(TokenCheck::failureReason($provided, $configured));
            case TokenDecision::RejectQuietly:
                throw self::notFound();
        }
    }

    /**
     * Builds the exception Craft throws for an action route that does not exist, in
     * `craft\web\Application::_processActionRequest()`, so that both are rendered the same way.
     */
    public static function notFound(): NotFoundHttpException
    {
        return new NotFoundHttpException(Craft::t('yii', 'Page not found.'));
    }
}
