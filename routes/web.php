<?php

use App\Support\Docs\OpenApi;
use Illuminate\Support\Facades\Route;

// The web UI is the separate SPA in frontend/. The API lives in routes/api.php.

// This address is the API, so it has no page of its own. Locally, opening it
// sends you to the app; on a server the web server serves the app from here.
Route::get('/', function () {
    abort_unless(app()->environment('local'), 404);

    return redirect()->away(config()->string('app.frontend_url'));
})->name('home');

// The API reference is for developers: shown while developing and testing, never in production.
Route::prefix('docs/api')->group(function () {
    Route::get('/', function (OpenApi $openApi) {
        abort_if(app()->environment('production'), 404);

        return view('api-docs', ['spec' => $openApi->build()]);
    })->name('docs.api');

    Route::get('openapi.json', function (OpenApi $openApi) {
        abort_if(app()->environment('production'), 404);

        return response()->json($openApi->build());
    })->name('docs.api.json');
});
