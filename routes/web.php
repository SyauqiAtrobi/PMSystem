<?php

use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ComplaintController;
use App\Http\Controllers\DailyTaskController;
use App\Http\Controllers\DamageReportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\FinancialReportController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectReportController;
use App\Http\Controllers\RefundController;
use App\Http\Controllers\ReturnController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\ShipmentController;
use App\Http\Controllers\UiKitController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/data', [DashboardController::class, 'data'])->name('dashboard.data');
    Route::get('/dashboard/board', [DashboardController::class, 'board'])->name('dashboard.board');

    Route::get('/profile', [ProfileController::class, 'index'])->name('profile.index');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/data', [UserController::class, 'data'])->name('users.data');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::patch('/users/{user}/status', [UserController::class, 'status'])->name('users.status');
    Route::patch('/users/{user}/password', [UserController::class, 'resetPassword'])->name('users.password');
    Route::put('/roles/{role}/permissions', [UserController::class, 'updatePermissions'])->name('roles.permissions');

    Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
    Route::put('/settings', [SettingController::class, 'update'])->name('settings.update');

    Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::get('/projects/data', [ProjectController::class, 'data'])->name('projects.data');
    Route::post('/projects/bulk', [ProjectController::class, 'bulk'])->name('projects.bulk');
    Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::get('/projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
    Route::get('/projects/{project}/edit', [ProjectController::class, 'editData'])->name('projects.edit');
    Route::put('/projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
    Route::delete('/projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');
    Route::patch('/projects/{project}/archive', [ProjectController::class, 'archive'])->name('projects.archive');
    Route::post('/projects/{project}/complete', [ProjectController::class, 'complete'])->name('projects.complete');
    Route::post('/projects/{project}/cancel', [ProjectController::class, 'cancel'])->name('projects.cancel');
    Route::post('/projects/{project}/reopen', [ProjectController::class, 'reopen'])->name('projects.reopen');
    Route::get('/projects/{project}/complaints', [ComplaintController::class, 'index'])->name('projects.complaints.index');
    Route::post('/projects/{project}/complaints', [ComplaintController::class, 'store'])->name('projects.complaints.store');
    Route::put('/complaints/{complaint}', [ComplaintController::class, 'update'])->name('complaints.update');
    Route::get('/projects/{project}/losses', [DamageReportController::class, 'projectLosses'])->name('projects.losses.index');
    Route::post('/projects/{project}/losses', [DamageReportController::class, 'storeForProject'])->name('projects.losses.store');
    Route::get('/projects/{project}/order-items', [ExpenseController::class, 'orderItems'])->name('projects.order-items');
    Route::get('/projects/{project}/orders/create', [OrderController::class, 'create'])->name('orders.create');

    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/data', [OrderController::class, 'data'])->name('orders.data');
    Route::post('/orders/bulk', [OrderController::class, 'bulk'])->name('orders.bulk');
    Route::get('/orders/print/labels', [OrderController::class, 'printLabels'])->name('orders.print.labels');
    Route::post('/orders', [OrderController::class, 'store'])->name('orders.store');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::get('/orders/{order}/print/spk', [OrderController::class, 'printSpk'])->name('orders.print.spk');
    Route::get('/orders/{order}/print/label', [OrderController::class, 'printLabel'])->name('orders.print.label');
    Route::put('/orders/{order}', [OrderController::class, 'update'])->name('orders.update');
    Route::patch('/orders/{order}/status', [OrderController::class, 'status'])->name('orders.status');
    Route::patch('/order-items/{item}/check', [OrderController::class, 'check'])->name('order-items.check');
    Route::post('/orders/{order}/attachments', [OrderController::class, 'attach'])->name('orders.attachments.store');
    Route::post('/orders/{order}/deliveries', [OrderController::class, 'storeDelivery'])->name('orders.deliveries.store');
    Route::put('/orders/{order}/deliveries/{delivery}', [OrderController::class, 'updateDelivery'])->name('orders.deliveries.update');
    Route::delete('/orders/{order}/deliveries/{delivery}', [OrderController::class, 'destroyDelivery'])->name('orders.deliveries.destroy');
    Route::post('/orders/{order}/complete', [OrderController::class, 'complete'])->name('orders.complete');
    Route::post('/orders/{order}/reopen', [OrderController::class, 'reopen'])->name('orders.reopen');
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
    Route::get('/orders/{order}/stock', [InventoryController::class, 'orderItems'])->name('orders.stock');

    Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::get('/expenses/create', [ExpenseController::class, 'create'])->name('expenses.create');
    Route::get('/expenses/data', [ExpenseController::class, 'data'])->name('expenses.data');
    Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
    Route::get('/expenses/{expense}', [ExpenseController::class, 'show'])->name('expenses.show');
    Route::put('/expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
    Route::patch('/expenses/{expense}/void', [ExpenseController::class, 'void'])->name('expenses.void');
    Route::post('/expenses/{expense}/attachments', [ExpenseController::class, 'attach'])->name('expenses.attachments.store');
    Route::get('/order-items/{item}/purchase-suggestion', [ExpenseController::class, 'suggestion'])->name('order-items.suggestion');

    Route::get('/shipments', [ShipmentController::class, 'index'])->name('shipments.index');
    Route::get('/shipments/data', [ShipmentController::class, 'data'])->name('shipments.data');
    Route::post('/shipments/bulk-receive', [ShipmentController::class, 'bulkReceive'])->name('shipments.bulk-receive');
    Route::get('/expense-items/{item}/receipts', [ShipmentController::class, 'history'])->name('shipments.history');
    Route::post('/goods-receipts', [ShipmentController::class, 'store'])->name('goods-receipts.store');
    Route::put('/goods-receipts/{receipt}', [ShipmentController::class, 'update'])->name('goods-receipts.update');
    Route::patch('/goods-receipts/{receipt}/void', [ShipmentController::class, 'void'])->name('goods-receipts.void');

    Route::get('/returns', [ReturnController::class, 'index'])->name('returns.index');
    Route::get('/returns/data', [ReturnController::class, 'data'])->name('returns.data');
    Route::get('/projects/{project}/returnable-items', [ReturnController::class, 'options'])->name('returns.options');
    Route::get('/returns/{return}', [ReturnController::class, 'show'])->name('returns.show');
    Route::post('/returns/{return}/attachments', [ReturnController::class, 'attach'])->name('returns.attachments.store');
    Route::post('/returns', [ReturnController::class, 'store'])->name('returns.store');
    Route::patch('/returns/{return}', [ReturnController::class, 'update'])->name('returns.update');
    Route::patch('/returns/{return}/close', [ReturnController::class, 'close'])->name('returns.close');
    Route::patch('/returns/{return}/cancel', [ReturnController::class, 'cancel'])->name('returns.cancel');

    Route::get('/refunds/data', [RefundController::class, 'data'])->name('refunds.data');
    Route::post('/refunds', [RefundController::class, 'store'])->name('refunds.store');
    Route::get('/refunds/{refund}', [RefundController::class, 'show'])->name('refunds.show');
    Route::patch('/refunds/{refund}', [RefundController::class, 'update'])->name('refunds.update');
    Route::patch('/refunds/{refund}/realize', [RefundController::class, 'realize'])->name('refunds.realize');
    Route::patch('/refunds/{refund}/cancel', [RefundController::class, 'cancel'])->name('refunds.cancel');

    Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
    Route::get('/inventory/data', [InventoryController::class, 'data'])->name('inventory.data');
    Route::get('/inventory/movements', [InventoryController::class, 'movements'])->name('inventory.movements');
    Route::post('/inventory/transfer', [InventoryController::class, 'transfer'])->name('inventory.transfer');
    Route::post('/projects/{project}/stock/transfer-all', [InventoryController::class, 'transferAll'])->name('inventory.transfer-all');
    Route::post('/inventory/manual', [InventoryController::class, 'manual'])->name('inventory.manual');
    Route::post('/inventory/adjust', [InventoryController::class, 'adjust'])->name('inventory.adjust');
    Route::post('/stock-allocations', [InventoryController::class, 'allocate'])->name('stock-allocations.store');
    Route::delete('/stock-allocations/{allocation}', [InventoryController::class, 'release'])->name('stock-allocations.destroy');

    Route::get('/damage-reports', [DamageReportController::class, 'index'])->name('damage-reports.index');
    Route::get('/damage-reports/data', [DamageReportController::class, 'data'])->name('damage-reports.data');
    Route::post('/damage-reports', [DamageReportController::class, 'store'])->name('damage-reports.store');
    Route::get('/damage-reports/{loss}', [DamageReportController::class, 'show'])->name('damage-reports.show');
    Route::post('/damage-reports/{loss}/attachments', [DamageReportController::class, 'attach'])->name('damage-reports.attachments.store');
    Route::put('/damage-reports/{loss}', [DamageReportController::class, 'update'])->name('damage-reports.update');
    Route::put('/losses/{loss}', [DamageReportController::class, 'update'])->name('losses.update');
    Route::patch('/losses/{loss}/verify', [DamageReportController::class, 'verify'])->name('losses.verify');
    Route::patch('/losses/{loss}/reject', [DamageReportController::class, 'reject'])->name('losses.reject');
    Route::patch('/losses/{loss}/void', [DamageReportController::class, 'void'])->name('losses.void');

    Route::get('/financial-reports', [FinancialReportController::class, 'index'])->name('financial-reports.index');
    Route::get('/financial-reports/data', [FinancialReportController::class, 'data'])->name('financial-reports.data');
    Route::get('/financial-reports/summary', [FinancialReportController::class, 'summary'])->name('financial-reports.summary');
    Route::post('/financial-transactions', [FinancialReportController::class, 'store'])->name('financial-transactions.store');
    Route::put('/financial-transactions/{transaction}', [FinancialReportController::class, 'update'])->name('financial-transactions.update');
    Route::patch('/financial-transactions/{transaction}/void', [FinancialReportController::class, 'void'])->name('financial-transactions.void');
    Route::get('/financial-categories', [FinancialReportController::class, 'categories'])->name('financial-categories.index');
    Route::post('/financial-categories', [FinancialReportController::class, 'storeCategory'])->name('financial-categories.store');
    Route::put('/financial-categories/{category}', [FinancialReportController::class, 'updateCategory'])->name('financial-categories.update');

    Route::get('/project-reports', [ProjectReportController::class, 'index'])->name('project-reports.index');
    Route::get('/project-reports/data', [ProjectReportController::class, 'data'])->name('project-reports.data');
    Route::get('/project-reports/{project}', [ProjectReportController::class, 'show'])->name('project-reports.show');

    Route::get('/daily-tasks', [DailyTaskController::class, 'index'])->name('daily-tasks.index');
    Route::get('/daily-tasks/data', [DailyTaskController::class, 'data'])->name('daily-tasks.data');
    Route::post('/daily-tasks', [DailyTaskController::class, 'store'])->name('daily-tasks.store');
    Route::get('/daily-tasks/{task}', [DailyTaskController::class, 'show'])->name('daily-tasks.show');
    Route::put('/daily-tasks/{task}', [DailyTaskController::class, 'update'])->name('daily-tasks.update');
    Route::delete('/daily-tasks/{task}', [DailyTaskController::class, 'destroy'])->name('daily-tasks.destroy');
    Route::patch('/daily-tasks/{task}/progress', [DailyTaskController::class, 'progress'])->name('daily-tasks.progress');
    Route::post('/daily-tasks/{task}/notes', [DailyTaskController::class, 'note'])->name('daily-tasks.notes');
    Route::post('/daily-tasks/{task}/attachments', [DailyTaskController::class, 'attach'])->name('daily-tasks.attachments');

    Route::get('/attachments/{attachment}', [AttachmentController::class, 'show'])->name('attachments.show');
    Route::get('/attachments/{attachment}/download', [AttachmentController::class, 'download'])->name('attachments.download');
    Route::delete('/attachments/{attachment}', [AttachmentController::class, 'destroy'])->name('attachments.destroy');
});

if (app()->environment('local')) {
    Route::middleware(['auth', 'active'])->group(function () {
        Route::get('/ui-kit', [UiKitController::class, 'index'])->name('ui-kit');
        Route::get('/ui-kit/data', [UiKitController::class, 'data'])->name('ui-kit.data');
    });
}
