<?php

use App\Http\Controllers\Agency\AdsController;
use App\Http\Controllers\Agency\BrandController;
use App\Http\Controllers\Agency\CalendarController;
use App\Http\Controllers\Agency\ConnectionController;
use App\Http\Controllers\Agency\ContentController;
use App\Http\Controllers\Agency\GrowthController;
use App\Http\Controllers\Agency\InboxController;
use App\Http\Controllers\Agency\InsightController;
use App\Http\Controllers\Agency\SettingsController;
use App\Http\Controllers\Agency\SmartLinkController;
use App\Http\Controllers\Agency\TeamController;
use App\Http\Controllers\Agency\WorkController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Console\ConsoleController;
use App\Http\Controllers\Console\IntegrationController;
use App\Http\Controllers\Site\PublicConnectController;
use App\Http\Controllers\Site\PublicMediaController;
use App\Http\Controllers\Site\PublicSmartLinkController;
use App\Http\Controllers\Site\SiteController;
use Illuminate\Support\Facades\Route;

// FUN-01 · Salud de la API (sin datos sensibles)
Route::get('health', fn () => response()->json(['status' => 'ok', 'time' => now()->toIso8601String()]));

// ---------------------------------------------------------------- Sitio público (sin sesión)
Route::prefix('public')->group(function () {
    Route::middleware('throttle:public-read')->group(function () {
        Route::get('site', [SiteController::class, 'site']);
        Route::get('sitemap', [SiteController::class, 'sitemap']);
        Route::get('pages/{slug}', [SiteController::class, 'page'])->where('slug', '.*');
        Route::get('legal/{doc}', [SiteController::class, 'legal']);
        Route::get('demo-slots', [SiteController::class, 'demoSlots']);
        Route::post('pageview', [SiteController::class, 'pageview']);
        Route::post('cookies', [SiteController::class, 'cookies']);
    });
    // Las redes descargan de aquí las fotos y videos con una dirección firmada que vence.
    Route::get('media/{tenant}/{file}.{ext}', [PublicMediaController::class, 'show'])->middleware('throttle:media')->where(['tenant' => '[0-9a-f-]{36}', 'file' => '[0-9a-f-]{36}', 'ext' => '[a-z0-9]{2,4}']);
    Route::middleware('throttle:public-read')->group(function () {
        Route::get('l/{slug}', [PublicSmartLinkController::class, 'show']);
        Route::post('l/{slug}/view', [PublicSmartLinkController::class, 'view']);
        Route::get('l/{slug}/go/{button?}', [PublicSmartLinkController::class, 'go']);
    });
    Route::middleware('throttle:public-connect')->group(function () {
        Route::get('connect/{token}', [PublicConnectController::class, 'show']);
        Route::post('connect/{token}/start', [PublicConnectController::class, 'start']);
        Route::post('connect/{token}/complete', [PublicConnectController::class, 'complete']);
        Route::post('connect/{token}/select', [PublicConnectController::class, 'select']);
    });
    Route::middleware('throttle:public-forms')->group(function () {
        Route::post('leads', [SiteController::class, 'lead']);
        Route::post('demo-bookings', [SiteController::class, 'bookDemo']);
        Route::post('complaints', [SiteController::class, 'complaint']);
        Route::post('subscribe', [SiteController::class, 'subscribe']);
        Route::post('subscribe/confirm', [SiteController::class, 'confirmSubscription']);
        Route::post('unsubscribe', [SiteController::class, 'unsubscribe']);
        Route::post('chat', [SiteController::class, 'chat']);
        Route::post('coupon', [SiteController::class, 'coupon']);
    });
});

// ---------------------------------------------------------------- Acceso
Route::prefix('auth')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('mfa', [AuthController::class, 'mfa'])->middleware('throttle:login');
    Route::middleware('throttle:public-forms')->group(function () {
        Route::post('register', [AuthController::class, 'register']);
        Route::post('forgot', [AuthController::class, 'forgot']);
        Route::post('reset', [AuthController::class, 'reset']);
        Route::post('verify-email', [AuthController::class, 'verifyEmail']);
        Route::get('invitations/{token}', [AuthController::class, 'invitation']);
        Route::post('invitations/{token}/accept', [AuthController::class, 'acceptInvitation']);
    });
});

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::get('me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::post('auth/select-agency', [AuthController::class, 'selectAgency']);
    Route::get('sessions', [AuthController::class, 'sessions']);
    Route::delete('sessions', [AuthController::class, 'revokeOtherSessions']);
    Route::delete('sessions/{id}', [AuthController::class, 'revokeSession']);
    Route::post('mfa/setup', [AuthController::class, 'mfaSetup']);
    Route::post('mfa/enable', [AuthController::class, 'mfaEnable']);
    Route::post('mfa/disable', [AuthController::class, 'mfaDisable']);
    Route::put('profile', [AuthController::class, 'updateProfile']);
    Route::put('profile/password', [AuthController::class, 'changePassword']);

    // ------------------------------------------------------------ Agencia y portal (con agencia fijada y RLS)
    Route::middleware('tenant')->group(function () {
        Route::get('summary', [InsightController::class, 'summary']);
        Route::get('reports/overview', [InsightController::class, 'report']);
        Route::get('inbox', [InboxController::class, 'index']);
        Route::put('alerts/{alert}/dismiss', [SettingsController::class, 'dismissAlert']);
        Route::post('inbox/sync', [InboxController::class, 'sync']);
        Route::get('inbox/{thread}', [InboxController::class, 'show']);
        Route::put('inbox/{thread}', [InboxController::class, 'update']);
        Route::post('inbox/{thread}/reply', [InboxController::class, 'reply']);
        Route::get('glossary', [InsightController::class, 'glossary']);
        Route::get('search', [WorkController::class, 'search']);
        Route::get('notifications', [WorkController::class, 'notifications']);
        Route::post('notifications/read', [WorkController::class, 'readNotifications']);

        Route::get('brands', [BrandController::class, 'index']);
        Route::post('brands', [BrandController::class, 'store']);
        Route::get('brands/{brand}', [BrandController::class, 'show']);
        Route::put('brands/{brand}', [BrandController::class, 'update']);
        Route::post('brands/{brand}/archive', [BrandController::class, 'archive']);
        Route::post('brands/{brand}/restore', [BrandController::class, 'restore']);
        Route::post('brands/{brand}/hashtag-sets', [BrandController::class, 'saveHashtagSet']);
        Route::get('brands/{brand}/metrics', [InsightController::class, 'brand']);
        Route::get('brands/{brand}/analyses', [InsightController::class, 'analyses']);
        Route::post('brands/{brand}/analyses', [InsightController::class, 'analyze']);
        Route::get('brands/{brand}/connections', [ConnectionController::class, 'index']);
        Route::post('brands/{brand}/connections/{group}/start', [ConnectionController::class, 'start']);
        Route::post('brands/{brand}/connection-requests', [ConnectionController::class, 'requestLink']);
        Route::post('connections/complete', [ConnectionController::class, 'complete']);
        Route::post('connections/select', [ConnectionController::class, 'select']);
        Route::post('connections/{account}/sync', [ConnectionController::class, 'sync']);
        Route::get('connections/{account}/creator-info', [ConnectionController::class, 'creatorInfo']);
        Route::put('brands/{brand}/ai-limit', [InsightController::class, 'setAiLimit']);

        Route::get('smartlinks', [SmartLinkController::class, 'index']);
        Route::post('smartlinks', [SmartLinkController::class, 'store']);
        Route::get('smartlinks/{link}', [SmartLinkController::class, 'show']);
        Route::put('smartlinks/{link}', [SmartLinkController::class, 'update']);
        Route::post('smartlinks/{link}/status', [SmartLinkController::class, 'setStatus']);
        Route::delete('smartlinks/{link}', [SmartLinkController::class, 'destroy']);

        Route::get('hashtags', [GrowthController::class, 'hashtags']);
        Route::put('hashtag-sets/{set}', [GrowthController::class, 'updateCollection']);
        Route::delete('hashtag-sets/{set}', [GrowthController::class, 'destroyCollection']);
        Route::get('competitors', [GrowthController::class, 'competitors']);
        Route::post('competitors', [GrowthController::class, 'storeCompetitor']);
        Route::get('competitors/{competitor}', [GrowthController::class, 'competitor']);
        Route::delete('competitors/{competitor}', [GrowthController::class, 'destroyCompetitor']);
        Route::post('competitors/{competitor}/sync', [GrowthController::class, 'syncCompetitor']);
        Route::post('competitors/{competitor}/metrics', [GrowthController::class, 'competitorMetrics']);
        Route::post('competitors/{competitor}/notes', [GrowthController::class, 'competitorNote']);

        Route::get('ads/{platform}', [AdsController::class, 'index'])->where('platform', 'meta_ads|google_ads');
        Route::post('ads/accounts/{account}/sync', [AdsController::class, 'sync']);
        Route::post('ads/accounts/{account}/campaigns', [AdsController::class, 'store']);
        Route::put('ads/campaigns/{campaign}', [AdsController::class, 'update']);
        Route::get('connections/expiring', [ConnectionController::class, 'expiring']);
        Route::delete('connections/{account}', [ConnectionController::class, 'disconnect']);

        Route::get('clients', [BrandController::class, 'clients']);
        Route::post('clients', [BrandController::class, 'storeClient']);
        Route::put('clients/{client}', [BrandController::class, 'updateClient']);
        Route::delete('clients/{client}', [BrandController::class, 'destroyClient']);

        Route::get('team', [TeamController::class, 'index']);
        Route::get('team/roles', [TeamController::class, 'roles']);
        Route::post('team/invitations', [TeamController::class, 'invite']);
        Route::delete('team/invitations/{invitation}', [TeamController::class, 'revokeInvitation']);
        Route::put('team/{membership}', [TeamController::class, 'update']);

        Route::get('calendar/dates', [CalendarController::class, 'dates']);
        Route::get('campaigns', [CalendarController::class, 'campaigns']);
        Route::post('campaigns', [CalendarController::class, 'storeCampaign']);
        Route::put('campaigns/{campaign}', [CalendarController::class, 'updateCampaign']);
        Route::get('brands/{brand}/best-times', [CalendarController::class, 'bestTimes']);
        Route::post('content/adapt', [CalendarController::class, 'adapt']);
        Route::post('content/import/preview', [CalendarController::class, 'previewImport']);
        Route::post('content/import', [CalendarController::class, 'import']);
        Route::post('content/import/undo', [CalendarController::class, 'undoImport']);

        Route::get('content', [ContentController::class, 'index']);
        Route::post('content', [ContentController::class, 'store']);
        Route::get('content/{content}', [ContentController::class, 'show']);
        Route::put('content/{content}', [ContentController::class, 'update']);
        Route::delete('content/{content}', [ContentController::class, 'destroy']);
        Route::post('content/{content}/move', [ContentController::class, 'move']);
        Route::post('content/{content}/schedule', [ContentController::class, 'schedule']);
        Route::post('content/{content}/publish-now', [ContentController::class, 'publishNow']);
        Route::post('content/{content}/cancel', [ContentController::class, 'cancel']);
        Route::post('content/{content}/restore', [ContentController::class, 'restore']);
        Route::post('content/{content}/duplicate', [ContentController::class, 'duplicate']);
        Route::post('content/{content}/request-approval', [ContentController::class, 'requestApproval']);
        Route::post('content/{content}/remind', [ContentController::class, 'remind']);
        Route::post('content/{content}/approve', [ContentController::class, 'approve']);
        Route::post('content/{content}/request-changes', [ContentController::class, 'requestChanges']);
        Route::post('content/{content}/comments', [ContentController::class, 'comment']);
        Route::get('approvals', [ContentController::class, 'pendingApprovals']);
        Route::get('queue', [ContentController::class, 'queue']);
        Route::post('queue/{variant}/retry', [ContentController::class, 'retry']);

        Route::get('tasks', [WorkController::class, 'tasks']);
        Route::post('tasks', [WorkController::class, 'storeTask']);
        Route::put('tasks/{task}', [WorkController::class, 'updateTask']);
        Route::delete('tasks/{task}', [WorkController::class, 'destroyTask']);

        Route::get('media', [WorkController::class, 'media']);
        Route::post('media', [WorkController::class, 'uploadMedia']);
        // Un mes del calendario pide decenas de miniaturas: llevan su propio límite para no agotar el de la aplicación.
        Route::get('media/{asset}/file', [WorkController::class, 'mediaFile'])->withoutMiddleware('throttle:api')->middleware('throttle:media');
        Route::delete('media/{asset}', [WorkController::class, 'destroyMedia']);
        Route::post('media/{asset}/restore', [WorkController::class, 'restoreMedia']);

        Route::get('settings', [SettingsController::class, 'show']);
        Route::put('settings', [SettingsController::class, 'update']);
        Route::put('settings/branding', [SettingsController::class, 'branding']);
        Route::put('settings/alert-rules/{rule}', [SettingsController::class, 'alertRule']);
        Route::put('settings/onboarding', [SettingsController::class, 'onboarding']);
        Route::get('billing', [SettingsController::class, 'billing']);
        Route::post('billing/plan-request', [SettingsController::class, 'requestPlan']);
        Route::get('audit', [SettingsController::class, 'audit']);
    });

    // ------------------------------------------------------------ Consola de la plataforma (conexión «platform»)
    Route::prefix('console')->group(function () {
        $c = ConsoleController::class;
        Route::get('agencies', [$c, 'agencies'])->middleware('staff:agencies.view');
        Route::post('agencies/{tenant}/status', [$c, 'agencyStatus'])->middleware('staff:agencies.suspend');
        Route::get('plans', [$c, 'plans'])->middleware('staff:plans.view');
        Route::put('plans/{code}', [$c, 'updatePlan'])->middleware('staff:plans.edit');
        Route::get('coupons', [$c, 'coupons'])->middleware('staff:coupons.view');
        Route::post('coupons', [$c, 'storeCoupon'])->middleware('staff:coupons.manage');
        Route::put('coupons/{coupon}', [$c, 'toggleCoupon'])->middleware('staff:coupons.manage');
        Route::get('leads', [$c, 'leads'])->middleware('staff:leads.view');
        Route::get('complaints', [$c, 'complaints'])->middleware('staff:complaints.view');
        Route::post('complaints/{complaint}/answer', [$c, 'answerComplaint'])->middleware('staff:complaints.answer');
        Route::get('team', [$c, 'team'])->middleware('staff:staff.view');
        Route::post('team', [$c, 'inviteStaff'])->middleware('staff:staff.manage');
        Route::put('team/{user}', [$c, 'updateStaff'])->middleware('staff:staff.manage');
        Route::get('integrations', [IntegrationController::class, 'index'])->middleware('staff:integrations.view');
        Route::middleware('staff:integrations.manage')->group(function () {
            Route::put('integrations/ai/{provider}', [IntegrationController::class, 'updateAi']);
            Route::post('integrations/ai/{provider}/verify', [IntegrationController::class, 'verifyAi']);
            Route::put('integrations/{group}', [IntegrationController::class, 'update']);
            Route::post('integrations/{group}/verify', [IntegrationController::class, 'verify']);
        });
        Route::get('site', [$c, 'siteContent'])->middleware('staff:site.view');
        Route::put('site/company', [$c, 'saveCompany'])->middleware('staff:site.edit');
        Route::put('site/content/{key}', [$c, 'saveSiteContent'])->middleware('staff:site.edit');
        Route::get('pages', [$c, 'pages'])->middleware('staff:pages.view');
        Route::post('pages', [$c, 'savePage'])->middleware('staff:pages.edit');
        Route::put('pages/{page}', [$c, 'savePage'])->middleware('staff:pages.edit');
        Route::get('legal', [$c, 'legal'])->middleware('staff:site.view');
        Route::post('legal', [$c, 'saveLegal'])->middleware('staff:site.edit');
        Route::get('agenda', [$c, 'agenda'])->middleware('staff:agenda.view');
        Route::put('agenda/bookings/{booking}', [$c, 'bookingStatus'])->middleware('staff:agenda.manage');
        Route::get('crm', [$c, 'crm'])->middleware('staff:crm.view');
        Route::put('crm', [$c, 'updateCrm'])->middleware('staff:crm.manage');
        Route::get('site-metrics', [$c, 'siteMetrics'])->middleware('staff:metrics.view');
        Route::get('audit', [$c, 'audit'])->middleware('staff:audit.view');
    });
});
