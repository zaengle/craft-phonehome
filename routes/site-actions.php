<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use zaengle\phonehome\Http\Controllers\ApiController;

// Loaded by PhoneHome::registerSiteActionRoutes(). The file is not named actions.php, because Craft
// would also register that one under the control panel, where a login redirect would show that the
// plugin is installed.
//
// Every method reaches the controller, so that the token is checked before the method is. The routes
// stay up while the system is offline for the same reason.
Route::allowDuringMaintenance()
    ->withoutMiddleware(PreventRequestForgery::class)
    ->group(function(): void {
        Route::any('api', [ApiController::class, 'index']);
        Route::any('api/index', [ApiController::class, 'index']);
        Route::any('api/schema', [ApiController::class, 'schema']);
    });
