<?php

namespace zaengle\phonehome\tests\unit;

use Craft;
use craft\web\Controller;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use yii\web\NotFoundHttpException;
use zaengle\phonehome\controllers\ApiController;

/**
 * Covers the response to a request that fails authentication outside dev mode, which must match the
 * response Craft gives an action route that does not exist.
 */
class NotFoundResponseTest extends TestCase
{
    /**
     * Reads the exception Craft throws for an unknown action route from the installed Craft source, so
     * that a change in Craft makes this test fail rather than leaving the two responses apart.
     *
     * @return array{string, string} The translation category and message
     */
    private static function craftNotFoundMessage(): array
    {
        $source = file_get_contents(__DIR__ . '/../../vendor/craftcms/cms/src/web/Application.php');
        self::assertIsString($source);

        $matched = preg_match(
            '/function _processActionRequest\(.*?InvalidRouteException\).*?new NotFoundHttpException\(Craft::t\(\'(\w+)\', \'([^\']+)\'\)/s',
            $source,
            $matches,
        );
        self::assertSame(1, $matched, 'Craft no longer throws a translated NotFoundHttpException for an unknown action route.');

        return [$matches[1], $matches[2]];
    }

    public function testMatchesCraftsUnknownActionException(): void
    {
        [$category, $message] = self::craftNotFoundMessage();
        $exception = ApiController::notFound();

        self::assertSame(NotFoundHttpException::class, $exception::class);
        self::assertSame(404, $exception->statusCode);
        self::assertSame(0, $exception->getCode());
        self::assertSame(Craft::t($category, $message), $exception->getMessage());
    }

    public function testCraftsMessageIsTheOneThePluginUses(): void
    {
        self::assertSame(['yii', 'Page not found.'], self::craftNotFoundMessage());
    }

    /**
     * Craft checks `$allowAnonymous` before the action runs. Unless anonymous requests are allowed while
     * the system is offline, an offline site answers with a 503 before the token is read, whereas an
     * unknown action route still gets a 404. Allowing both states leaves the answer to the token check.
     */
    public function testAllowsAnonymousRequestsWhetherTheSystemIsLiveOrOffline(): void
    {
        $allowAnonymous = (new ReflectionProperty(ApiController::class, 'allowAnonymous'))->getDefaultValue();

        self::assertSame(Controller::ALLOW_ANONYMOUS_LIVE | Controller::ALLOW_ANONYMOUS_OFFLINE, $allowAnonymous);
    }
}
