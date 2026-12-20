<?php

use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\BlogDisplayController;
use App\Http\Controllers\Admin\CollectionController;
use App\Http\Controllers\Admin\ContentController;
use App\Http\Controllers\Admin\ContentMediaController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DonationReportController;
use App\Http\Controllers\Admin\InboxController;
use App\Http\Controllers\Admin\RequireStaff;
use App\Http\Controllers\Admin\SessionController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\StaffToolsController;
use App\Http\Controllers\Admin\UserController;
use App\Support\StaffAudit;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->group(function (): void {
    Route::get('login', [SessionController::class, 'create'])->middleware('guest')->name('login');
    Route::post('login', [SessionController::class, 'store'])->middleware(['guest', 'throttle:8,1', StaffAudit::class])->name('admin.login.store');
    Route::post('logout', [SessionController::class, 'destroy'])->middleware('auth')->name('admin.logout');

    Route::name('admin.')->middleware(['auth', 'auth.session', RequireStaff::class, StaffAudit::class])->group(function (): void {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('search', [StaffToolsController::class, 'search'])->name('search');
        Route::get('content/{content}/preview', [ContentController::class, 'preview'])->name('content.preview');
        Route::post('content/{content}/duplicate', [ContentController::class, 'duplicate'])->name('content.duplicate');
        Route::patch('content/{id}/restore', [ContentController::class, 'restore'])->whereNumber('id')->name('content.restore');
        Route::patch('content/{content}/revisions/{revision}', [ContentController::class, 'restoreRevision'])->whereNumber('revision')->name('content.revision');
        Route::post('content/bulk', [ContentController::class, 'bulk'])->name('content.bulk');
        Route::resource('content', ContentController::class)->except('show');
        Route::prefix('content/{content}/media')->name('content.media.')->controller(ContentMediaController::class)
            ->group(function (): void {
                Route::get('/', 'edit')->name('edit');
                Route::patch('featured', 'featured')->name('featured');
                Route::patch('banner', 'header')->name('header');
                Route::patch('section/{image}', 'section')->where('image', '[0-9a-f]{64}')->name('section');
                Route::patch('slide/{slide}', 'slide')->whereNumber('slide')->name('slide');
            });
        Route::prefix('manage/{collection}')
            ->where(['collection' => 'gallery|events|causes'])
            ->name('collections.')
            ->controller(CollectionController::class)
            ->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::get('create', 'create')->name('create');
                Route::post('/', 'store')->name('store');
                Route::get('{record}/edit', 'edit')->whereNumber('record')->name('edit');
                Route::patch('{record}', 'update')->whereNumber('record')->name('update');
                Route::delete('{record}', 'destroy')->whereNumber('record')->name('destroy');
            });

        Route::middleware(RequireStaff::class.':admin')->group(function (): void {
            Route::get('analytics', [AnalyticsController::class, 'index'])->name('analytics');
            Route::get('analytics/export', [AnalyticsController::class, 'export'])->middleware('throttle:10,1')->name('analytics.export');
            Route::get('analytics/sessions/{session}', [AnalyticsController::class, 'session'])->whereNumber('session')->name('analytics.session');
            Route::patch('analytics/settings', [AnalyticsController::class, 'settings'])->name('analytics.settings');
            Route::get('notifications', [StaffToolsController::class, 'notifications'])->name('notifications');
            Route::post('notifications/read', [StaffToolsController::class, 'markRead'])->name('notifications.read');
            Route::post('notifications/{alert}/retry-email', [StaffToolsController::class, 'retryEmail'])->whereNumber('alert')->middleware('throttle:10,1')->name('notifications.retry-email');
            Route::get('notifications/pulse', [StaffToolsController::class, 'pulse'])->middleware('throttle:120,1,admin-notifications-pulse')->name('notifications.pulse');
            Route::get('activity', [StaffToolsController::class, 'activity'])->name('activity');
            Route::get('donations', [DonationReportController::class, 'index'])->name('donations.index');
            Route::get('donations/{donation}', [DonationReportController::class, 'show'])->name('donations.show');
            Route::get('inbox', [InboxController::class, 'index'])->name('inbox.index');
            Route::get('inbox/{message}', [InboxController::class, 'show'])->name('inbox.show');
            Route::patch('inbox/{message}', [InboxController::class, 'update'])->name('inbox.update');
            Route::post('inbox/{message}/reply', [InboxController::class, 'reply'])->middleware('throttle:12,1,community-inbox-reply')->name('inbox.reply');
            Route::delete('inbox/{message}', [InboxController::class, 'destroy'])->name('inbox.destroy');
            Route::get('blog-display', [BlogDisplayController::class, 'edit'])->name('blog-display');
            Route::patch('blog-display', [BlogDisplayController::class, 'update'])->name('blog-display.update');
            Route::post('blog-display/blocks', [BlogDisplayController::class, 'updateBlock'])->name('blog-display.blocks');
            Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
            Route::patch('settings', [SettingsController::class, 'update'])->name('settings.update');
            Route::post('settings/pesapal', [SettingsController::class, 'payments'])->middleware('throttle:6,1')->name('settings.payments');
            Route::get('settings/accommodation-mail', static fn () => redirect()->to(route('admin.settings.edit').'#accommodation-email'));
            Route::post('settings/accommodation-mail', [SettingsController::class, 'accommodationMail'])->middleware('throttle:admin-accommodation-mail')->name('settings.accommodation-mail');
            Route::resource('users', UserController::class)->except('show');
        });
    });
});
