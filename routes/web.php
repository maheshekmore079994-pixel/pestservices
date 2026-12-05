<?php

use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\OrganizationSetupController;
use App\Http\Controllers\Preferences\LocaleController;
use App\Http\Controllers\ServiceSiteController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', fn (Request $request) => $request->user() === null
    ? to_route('login')
    : to_route('dashboard'))->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('organization/setup', [OrganizationSetupController::class, 'create'])->name('organization.setup');
    Route::post('organization/setup', [OrganizationSetupController::class, 'store'])->name('organization.store');
    Route::patch('preferences/locale', [LocaleController::class, 'update'])->name('preferences.locale');

    Route::get('clients', [ClientController::class, 'index'])->name('clients.index');
    Route::post('clients', [ClientController::class, 'store'])->name('clients.store');
    Route::put('clients/{client}', [ClientController::class, 'update'])->name('clients.update');
    Route::patch('clients/{client}/archive', [ClientController::class, 'archive'])->name('clients.archive');
    Route::post('clients/{client}/sites', [ServiceSiteController::class, 'store'])->name('clients.sites.store');
    Route::put('clients/{client}/sites/{site}', [ServiceSiteController::class, 'update'])->name('clients.sites.update');
    Route::patch('clients/{client}/sites/{site}/archive', [ServiceSiteController::class, 'archive'])->name('clients.sites.archive');
    Route::get('schedule', [AppointmentController::class, 'index'])->name('appointments.index');
    Route::post('schedule', [AppointmentController::class, 'store'])->name('appointments.store');
    Route::put('schedule/{appointment}', [AppointmentController::class, 'update'])->name('appointments.update');
    Route::patch('schedule/{appointment}/status', [AppointmentController::class, 'status'])->name('appointments.status');
    Route::patch('schedule/{appointment}/cancel', [AppointmentController::class, 'cancel'])->name('appointments.cancel');
    Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');
    Route::post('inventory/products', [InventoryController::class, 'storeProduct'])->name('inventory.products.store');
    Route::put('inventory/products/{product}', [InventoryController::class, 'updateProduct'])->name('inventory.products.update');
    Route::post('inventory/locations', [InventoryController::class, 'storeLocation'])->name('inventory.locations.store');
    Route::post('inventory/receipts', [InventoryController::class, 'receive'])->name('inventory.receipts.store');
    Route::get('inventory/barcodes/lookup', [InventoryController::class, 'lookupBarcode'])->name('inventory.barcodes.lookup');
    Route::inertia('equipment', 'module', [
        'module' => ['key' => 'equipment', 'title' => 'Equipment', 'description' => 'Permanent asset tags, custody, condition, maintenance, and calibration.'],
    ])->name('equipment.index');
    Route::inertia('team', 'module', [
        'module' => ['key' => 'team', 'title' => 'Team', 'description' => 'Employees, roles, branch scopes, licences, training, and availability.'],
    ])->name('team.index');
    Route::inertia('finance', 'module', [
        'module' => ['key' => 'finance', 'title' => 'Finance', 'description' => 'Invoices, receipts, payments, expenses, settlements, and approvals.'],
    ])->name('finance.index');
    Route::inertia('reports', 'module', [
        'module' => ['key' => 'reports', 'title' => 'Reports & audit', 'description' => 'Traceability, variance, expiry, profitability, receivables, and evidence exports.'],
    ])->name('reports.index');
});

require __DIR__.'/settings.php';
