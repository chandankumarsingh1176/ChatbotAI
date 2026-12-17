<?php

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\ActivityController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\SetupController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DataSourceController;
use App\Http\Controllers\Admin\FaqController;
use App\Http\Controllers\Admin\KnowledgeController;
use App\Http\Controllers\Admin\MediaContentController;
use App\Http\Controllers\Admin\TenantController;
use App\Http\Controllers\Admin\SessionController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SuggestionController;
use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\VisitorController;
use App\Http\Controllers\Api\ChatApiController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::match(['get', 'post'], '/API/chat.php', [ChatApiController::class, 'handle']);

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit');

    Route::get('/setup', [SetupController::class, 'index'])->name('setup');
    Route::post('/setup', [SetupController::class, 'store'])->name('setup.submit');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/tenants', [TenantController::class, 'index'])->name('tenants');
    Route::post('/tenants', [TenantController::class, 'action'])->name('tenants.action');

    Route::get('/sessions', [SessionController::class, 'index'])->name('sessions');
    Route::post('/sessions', [SessionController::class, 'action'])->name('sessions.action');

    Route::get('/visitors', [VisitorController::class, 'index'])->name('visitors');
    Route::post('/visitors', [VisitorController::class, 'action'])->name('visitors.action');

    Route::get('/faqs', [FaqController::class, 'index'])->name('faqs');
    Route::post('/faqs', [FaqController::class, 'action'])->name('faqs.action');

    Route::get('/suggestions', [SuggestionController::class, 'index'])->name('suggestions');

    Route::get('/datasources', [DataSourceController::class, 'index'])->name('datasources');
    Route::post('/datasources', [DataSourceController::class, 'action'])->name('datasources.action');

    Route::get('/users', [UserController::class, 'index'])->name('users');
    Route::post('/users', [UserController::class, 'action'])->name('users.action');

    Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
    Route::post('/settings', [SettingsController::class, 'action'])->name('settings.action');

    Route::get('/activity', [ActivityController::class, 'index'])->name('activity');

    Route::get('/account', [AccountController::class, 'index'])->name('account');
    Route::post('/account', [AccountController::class, 'action'])->name('account.action');

    Route::get('/system', [SystemController::class, 'index'])->name('system');
    Route::post('/system', [SystemController::class, 'action'])->name('system.action');

    Route::get('/knowledge', [KnowledgeController::class, 'index'])->name('knowledge');
    Route::post('/knowledge', [KnowledgeController::class, 'action'])->name('knowledge.action');

    Route::get('/media', [MediaContentController::class, 'index'])->name('media');
    Route::post('/media/action', [MediaContentController::class, 'action'])->name('media.action');

    Route::match(['get', 'post'], '/logout', [AuthController::class, 'logout'])->name('logout');
});
