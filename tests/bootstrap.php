<?php

/**
 * PHPUnit bootstrap.
 *
 * These are unit tests, so they deliberately do not boot a Craft application. They exercise the pure
 * data-mapping methods on the Report service, which need only the Craft class itself for its alias
 * helpers. Neither Yii nor Craft is in Composer's classmap, so both are required directly, the same
 * way Craft's own bootstrap does it.
 *
 * Craft 6 keeps path aliases and the current request in Laravel's container, so those two are bound.
 */

// Set before the autoloader runs: several of Craft's own dependencies emit deprecation notices on
// PHP 8.4 that are unrelated to this plugin and would otherwise drown out the test output.
error_reporting(E_ALL & ~E_DEPRECATED);

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../vendor/yiisoft/yii2/Yii.php';
require __DIR__ . '/../vendor/craftcms/yii2-adapter/legacy/Craft.php';

$container = Illuminate\Container\Container::getInstance();
$container->singleton(Yiisoft\Aliases\Aliases::class);
$container->instance('request', Illuminate\Http\Request::create('/'));
// DateTimeHelper asks the request this, through a macro that Craft registers on boot.
Illuminate\Http\Request::macro('isCpRequest', fn() => false);

// Translation returns the message unchanged, which is what an untranslated English site does.
$container->instance(CraftCms\Cms\Translation\I18N::class, new class() {
    public function translate(string $message): string
    {
        return $message;
    }
});
Illuminate\Support\Facades\Facade::setFacadeApplication($container);
$container->instance(Illuminate\Contracts\Events\Dispatcher::class, new Illuminate\Events\Dispatcher($container));
$container->alias(Illuminate\Contracts\Events\Dispatcher::class, 'events');
