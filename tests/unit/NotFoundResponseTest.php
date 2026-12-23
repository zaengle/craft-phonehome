<?php

namespace zaengle\phonehome\tests\unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use zaengle\phonehome\Http\Controllers\ApiController;
use function CraftCms\Cms\t;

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
     * @return string The message, which Craft translates with its `t()` function
     */
    private static function craftNotFoundMessage(): string
    {
        $source = file_get_contents(__DIR__ . '/../../vendor/craftcms/yii2-adapter/legacy/web/Application.php');
        self::assertIsString($source);

        $matched = preg_match(
            '/function _processActionRequest\(.*?InvalidRouteException.*?new NotFoundHttpException\(t\(\'([^\']+)\'\)/s',
            $source,
            $matches,
        );
        self::assertSame(1, $matched, 'Craft no longer throws a translated NotFoundHttpException for an unknown action route.');

        return $matches[1];
    }

    public function testMatchesCraftsUnknownActionException(): void
    {
        $message = self::craftNotFoundMessage();
        $exception = ApiController::notFound();

        self::assertSame(NotFoundHttpException::class, $exception::class);
        self::assertSame(404, $exception->getStatusCode());
        self::assertSame(0, $exception->getCode());
        self::assertSame(t($message), $exception->getMessage());
    }

    public function testCraftsMessageIsTheOneThePluginUses(): void
    {
        self::assertSame('Page not found.', self::craftNotFoundMessage());
    }

    /**
     * An offline site answers with a 503 before the token is read, unless the route says otherwise,
     * whereas an unknown action route still gets a 404.
     */
    public function testTheRoutesStayUpWhileTheSystemIsOffline(): void
    {
        $routes = file_get_contents(__DIR__ . '/../../routes/site-actions.php');
        self::assertIsString($routes);

        self::assertStringContainsString('Route::allowDuringMaintenance()', $routes);
        self::assertFileDoesNotExist(__DIR__ . '/../../routes/actions.php', 'Craft would register it under the control panel too.');
    }
}
