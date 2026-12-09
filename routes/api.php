<?php

use App\Http\Controllers\Api\TenantDataController;
use App\Http\Controllers\Api\NewsApiController;
use App\Http\Controllers\Api\AdsApiController;
use App\Http\Controllers\Api\FrontendAuthController;
use Illuminate\Support\Facades\Route;

// Token in the URL path:  GET /api/get_categories/{token}
Route::get('get_categories/{token}', [TenantDataController::class, 'categories'])
    ->middleware('portal.api')->where('token', '[A-Za-z0-9_\-]+');

// More URL-token endpoints (same token-in-path style as get_categories)
Route::middleware('portal.api')->group(function () {
    Route::get('get_tables/{token}', [TenantDataController::class, 'tableList'])->where('token', '[A-Za-z0-9_\\-]+');
    Route::get('get_table/{table}/{token}', [TenantDataController::class, 'rows'])
        ->where(['table' => '[A-Za-z0-9_]+', 'token' => '[A-Za-z0-9_\\-]+']);
    Route::get('get_all_data/{token}', [TenantDataController::class, 'everything'])->where('token', '[A-Za-z0-9_\\-]+');

    // News API aliases used by existing homepage integrations. Send the token in
    // Authorization: Bearer <token> (or X-API-Token); it is tenant-scoped by middleware.
    Route::get('get-news-by-status/{status}/{limit?}', [NewsApiController::class, 'byStatus'])
        ->where(['status' => '[A-Za-z0-9_-]+', 'limit' => '[0-9]+']);
    Route::get('get-news-by-type/{type}/{limit?}', [NewsApiController::class, 'byType'])
        ->where(['type' => '[A-Za-z0-9_-]+', 'limit' => '[0-9]+']);
    Route::get('get-news-by-category/{categoryId}/{limit?}', [NewsApiController::class, 'byCategory'])
        ->where(['categoryId' => '[0-9]+', 'limit' => '[0-9]+']);
    Route::get('get-news-photos-info/{newsId}', [NewsApiController::class, 'media'])->whereNumber('newsId');
});

// Public, read-only, token-protected API. Served under /api (see bootstrap/app.php).
Route::prefix('v1')->middleware('portal.api')->group(function () {
    Route::get('/', [TenantDataController::class, 'index']);
    Route::get('/site-settings', [TenantDataController::class, 'siteSettings']);
    Route::get('/news/search', [NewsApiController::class, 'search']);
    Route::get('/ads', [AdsApiController::class, 'index']);
    Route::get('/news', [NewsApiController::class, 'index']);
    Route::get('/news/status/{status}', [NewsApiController::class, 'byStatus'])->where('status', '[A-Za-z0-9_-]+');
    Route::get('/news/type/{type}', [NewsApiController::class, 'byType'])->where('type', '[A-Za-z0-9_-]+');
    Route::get('/news/category/{categoryId}', [NewsApiController::class, 'byCategory'])->whereNumber('categoryId');
    Route::get('/reporters/{reporterId}/news', [NewsApiController::class, 'byReporter'])->whereNumber('reporterId');
    Route::get('/news/{newsId}/media', [NewsApiController::class, 'media'])->whereNumber('newsId');
    Route::get('/news/{newsId}', [NewsApiController::class, 'show'])->whereNumber('newsId');

    // Reader accounts are tenant-scoped. Portal API token selects the portal; reader bearer tokens authorize a user.
    Route::prefix('auth')->group(function () {
        Route::post('/register', [FrontendAuthController::class, 'register']);
        Route::post('/login', [FrontendAuthController::class, 'login']);
    });
    Route::middleware('frontend.user')->group(function () {
        Route::get('/me', [FrontendAuthController::class, 'me']);
        Route::post('/auth/logout', [FrontendAuthController::class, 'logout']);
        Route::get('/me/saved-news', [FrontendAuthController::class, 'savedNews']);
        Route::get('/me/saved-news/{newsId}', [FrontendAuthController::class, 'savedNewsStatus'])->whereNumber('newsId');
        Route::put('/me/saved-news/{newsId}', [FrontendAuthController::class, 'saveNews'])->whereNumber('newsId');
        Route::delete('/me/saved-news/{newsId}', [FrontendAuthController::class, 'unsaveNews'])->whereNumber('newsId');
    });
    Route::get('/tables', [TenantDataController::class, 'tableList']);
    Route::get('/tables/{table}', [TenantDataController::class, 'rows'])->where('table', '[A-Za-z0-9_]+');
    Route::get('/tables/{table}/{id}', [TenantDataController::class, 'find'])->where('table', '[A-Za-z0-9_]+');
});

// Anything else under /api answers JSON (the web fallback would redirect to the dashboard).
Route::any('{any?}', fn () => response()->json(['error' => 'not_found', 'message' => 'Unknown API endpoint.'], 404))
    ->where('any', '.*');
