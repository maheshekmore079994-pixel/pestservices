<?php

use App\Http\Controllers\AccessRoleController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\AssetLinksController;
use App\Http\Controllers\BarcodeRegistryController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EquipmentController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\GetAppController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\OrganizationSetupController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\Preferences\LocaleController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoutePlanController;
use App\Http\Controllers\ServiceSiteController;
use App\Http\Controllers\ServiceVisitController;
use App\Http\Controllers\StockMovementController;
use App\Http\Controllers\SyncController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TrackingController;
use App\Http\Controllers\VisitMaterialController;
use App\Http\Controllers\WorkOrderController;
use App\Http\Middleware\EnsureActiveStaffMembership;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetUserLocale;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::get('/', fn (Request $request) => $request->user() === null
    ? to_route('login')
    : to_route('dashboard'))->name('home');

Route::get('/admin', fn (Request $request) => $request->user() === null
    ? to_route('login')
    : to_route('dashboard'))->name('admin.entry');

Route::patch('locale', [LocaleController::class, 'guest'])->name('locale.guest');
// A public JSON file for Android and Google's verifier: no session, no cookies, no Inertia.
Route::get('.well-known/assetlinks.json', AssetLinksController::class)
    ->withoutMiddleware([
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
        HandleAppearance::class,
        EnsureActiveStaffMembership::class,
        SetUserLocale::class,
        HandleInertiaRequests::class,
        AddLinkHeadersForPreloadedAssets::class,
    ])
    ->name('android.assetlinks');

// Client portal: read-only pages opened from a per-client capability link (ADR 0012). No session.
Route::prefix('portal')->middleware('throttle:120,1')->group(function () {
    Route::get('{token}', [PortalController::class, 'home'])->name('portal.home');
    Route::get('{token}/visits/{visit}', [PortalController::class, 'visit'])->name('portal.visit');
    Route::get('{token}/attachments/{attachment}', [PortalController::class, 'attachment'])->name('portal.attachment');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('organization/setup', [OrganizationSetupController::class, 'create'])->name('organization.setup');
    Route::post('organization/setup', [OrganizationSetupController::class, 'store'])->name('organization.store');
    Route::patch('preferences/locale', [LocaleController::class, 'update'])->name('preferences.locale');

    Route::get('clients', [ClientController::class, 'index'])->name('clients.index');
    Route::post('clients', [ClientController::class, 'store'])->name('clients.store');
    Route::put('clients/{client}', [ClientController::class, 'update'])->name('clients.update');
    Route::patch('clients/{client}/archive', [ClientController::class, 'archive'])->name('clients.archive');
    Route::post('clients/{client}/portal-link', [ClientController::class, 'portalLink'])->name('clients.portal-link');
    Route::post('clients/{client}/sites', [ServiceSiteController::class, 'store'])->name('clients.sites.store');
    Route::put('clients/{client}/sites/{site}', [ServiceSiteController::class, 'update'])->name('clients.sites.update');
    Route::patch('clients/{client}/sites/{site}/archive', [ServiceSiteController::class, 'archive'])->name('clients.sites.archive');
    Route::get('service-sites', [ServiceSiteController::class, 'index'])->name('service-sites.index');
    Route::get('schedule', [AppointmentController::class, 'index'])->name('appointments.index');
    Route::get('schedule/route', [RoutePlanController::class, 'index'])->name('appointments.route');
    Route::post('schedule/route/suggest', [RoutePlanController::class, 'suggest'])->name('appointments.route.suggest');
    Route::put('schedule/route', [RoutePlanController::class, 'update'])->name('appointments.route.update');
    Route::post('schedule', [AppointmentController::class, 'store'])->name('appointments.store');
    Route::put('schedule/{appointment}', [AppointmentController::class, 'update'])->name('appointments.update');
    Route::patch('schedule/{appointment}/status', [AppointmentController::class, 'status'])->name('appointments.status');
    Route::patch('schedule/{appointment}/cancel', [AppointmentController::class, 'cancel'])->name('appointments.cancel');
    Route::get('work-orders', [WorkOrderController::class, 'index'])->name('work-orders.index');
    Route::post('work-orders', [WorkOrderController::class, 'store'])->name('work-orders.store');
    Route::post('work-orders/{workOrder}/transitions', [WorkOrderController::class, 'transition'])->name('work-orders.transitions.store');
    Route::post('job-documents', [WorkOrderController::class, 'storeDocument'])->name('job-documents.store');
    Route::post('job-documents/{document}/transitions', [WorkOrderController::class, 'transitionDocument'])->name('job-documents.transitions.store');
    Route::get('visits', [ServiceVisitController::class, 'index'])->name('visits.index');
    Route::get('visit-reviews', [ServiceVisitController::class, 'reviews'])->name('visit-reviews.index');
    Route::post('service-visits/start', [ServiceVisitController::class, 'start'])->name('service-visits.start');
    Route::post('service-visits/{visit}/submit', [ServiceVisitController::class, 'submit'])->name('service-visits.submit');
    Route::post('service-visits/{visit}/review', [ServiceVisitController::class, 'review'])->name('service-visits.review');
    Route::post('service-visits/{visit}/complete', [ServiceVisitController::class, 'complete'])->name('service-visits.complete');
    Route::post('service-visits/{visit}/attachments', [ServiceVisitController::class, 'storeAttachment'])->name('service-visits.attachments.store');
    Route::get('visit-attachments/{attachment}', [ServiceVisitController::class, 'showAttachment'])->name('visit-attachments.show');
    Route::get('visit-materials', [VisitMaterialController::class, 'index'])->name('visit-materials.index');
    Route::post('visit-material-allocations', [VisitMaterialController::class, 'issue'])->name('visit-material-allocations.store');
    Route::post('visit-material-allocations/{allocation}/outcomes', [VisitMaterialController::class, 'outcome'])->name('visit-material-allocations.outcomes.store');
    Route::post('visit-material-losses/{lossReport}/decision', [VisitMaterialController::class, 'decideLoss'])->name('visit-material-losses.decision');
    Route::post('visit-material-adjustments/{adjustmentReport}/decision', [VisitMaterialController::class, 'decideAdjustment'])->name('visit-material-adjustments.decision');
    Route::post('visit-material-returns/{returnReport}/receive', [VisitMaterialController::class, 'receiveReturn'])->name('visit-material-returns.receive');
    Route::post('visit-material-allocations/{allocation}/reconcile', [VisitMaterialController::class, 'reconcile'])->name('visit-material-allocations.reconcile');
    Route::post('visit-material-outcomes/{outcome}/corrections', [VisitMaterialController::class, 'requestCorrection'])->name('visit-material-outcomes.corrections.store');
    Route::post('visit-material-corrections/{correctionRequest}/decision', [VisitMaterialController::class, 'decideCorrection'])->name('visit-material-corrections.decision');
    Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');
    Route::post('inventory/products', [InventoryController::class, 'storeProduct'])->name('inventory.products.store');
    Route::put('inventory/products/{product}', [InventoryController::class, 'updateProduct'])->name('inventory.products.update');
    Route::post('inventory/locations', [InventoryController::class, 'storeLocation'])->name('inventory.locations.store');
    Route::post('inventory/receipts', [InventoryController::class, 'receive'])->name('inventory.receipts.store');
    Route::get('inventory/barcodes/lookup', [InventoryController::class, 'lookupBarcode'])->name('inventory.barcodes.lookup');
    Route::get('inventory/movements', StockMovementController::class)->name('inventory.movements.index');
    Route::get('inventory/barcodes', BarcodeRegistryController::class)->name('inventory.barcodes.index');
    Route::get('equipment', [EquipmentController::class, 'index'])->name('equipment.index');
    Route::post('equipment', [EquipmentController::class, 'store'])->name('equipment.store');
    Route::patch('equipment/{asset}', [EquipmentController::class, 'update'])->name('equipment.update');
    Route::post('equipment/{asset}/transitions', [EquipmentController::class, 'transition'])->name('equipment.transitions.store');
    Route::post('equipment/{asset}/corrections', [EquipmentController::class, 'correct'])->name('equipment.corrections.store');
    Route::get('equipment/barcodes/lookup', [EquipmentController::class, 'lookup'])->name('equipment.barcodes.lookup');
    Route::get('team', [TeamController::class, 'index'])->name('team.index');
    Route::post('team', [TeamController::class, 'store'])->name('team.store');
    Route::patch('team/{user}', [TeamController::class, 'update'])->name('team.update');
    Route::get('messages', MessageController::class)->name('messages.index');
    Route::get('get-app', GetAppController::class)->name('get-app');
    Route::get('team/live', [TrackingController::class, 'live'])->name('team.live');
    Route::post('tracking/duty/start', [TrackingController::class, 'clockOn'])->name('tracking.duty.start');
    Route::post('tracking/duty/end', [TrackingController::class, 'clockOff'])->name('tracking.duty.end');
    Route::post('tracking/pings', [TrackingController::class, 'pings'])->name('tracking.pings');
    Route::get('roles', [AccessRoleController::class, 'index'])->name('roles.index');
    Route::post('roles', [AccessRoleController::class, 'store'])->name('roles.store');
    Route::patch('roles/{role}', [AccessRoleController::class, 'update'])->name('roles.update');
    Route::patch('roles/{role}/archive', [AccessRoleController::class, 'archive'])->name('roles.archive');
    Route::get('activity', ActivityController::class)->name('activity.index');
    Route::get('finance', [FinanceController::class, 'index'])->name('finance.index');
    Route::post('finance/documents', [FinanceController::class, 'storeDocument'])->name('finance.documents.store');
    Route::put('finance/documents/{document}', [FinanceController::class, 'updateDocument'])->name('finance.documents.update');
    Route::post('finance/documents/{document}/{transition}', [FinanceController::class, 'transitionDocument'])->whereIn('transition', ['issue', 'discard', 'decline', 'convert'])->name('finance.documents.transition');
    Route::post('finance/documents/{document}/credit-notes', [FinanceController::class, 'creditDocument'])->name('finance.documents.credit');
    Route::post('finance/documents/{document}/payments', [FinanceController::class, 'storePayment'])->name('finance.payments.store');
    Route::post('finance/payments/{payment}/refunds', [FinanceController::class, 'refundPayment'])->name('finance.payments.refund');
    Route::post('finance/cash-declarations', [FinanceController::class, 'declareCash'])->name('finance.cash.declare');
    Route::post('finance/cash-declarations/{declaration}/settle', [FinanceController::class, 'settleCash'])->name('finance.cash.settle');
    Route::post('finance/expenses', [FinanceController::class, 'storeExpense'])->name('finance.expenses.store');
    Route::post('finance/expenses/{expense}/decision', [FinanceController::class, 'decideExpense'])->name('finance.expenses.decide');
    Route::post('finance/period-locks', [FinanceController::class, 'lockPeriod'])->name('finance.periods.lock');
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::post('reports/exports', [ReportController::class, 'export'])->name('reports.exports.store');
    Route::get('reports/exports/{exportJob}', [ReportController::class, 'download'])->name('reports.exports.download');
    Route::post('sync', [SyncController::class, 'replay'])->name('sync.replay');
    Route::get('sync/receipts', [SyncController::class, 'receipts'])->name('sync.receipts');
    Route::post('sync/devices/{device}/revoke', [SyncController::class, 'revokeDevice'])->name('sync.devices.revoke');
});

require __DIR__.'/settings.php';
