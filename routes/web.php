<?php

use App\Http\Controllers\Admin\ItemMasterController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BudgetCreateController;
use App\Http\Controllers\BudgetDocumentApiController;
use App\Http\Controllers\BudgetListController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ManualController;
use App\Http\Controllers\SummaryBreakdownController;
use App\Http\Controllers\SummaryController;
use App\Services\BudgetBreakdownService;
use App\Http\Controllers\DiagnosisController;
use App\Http\Controllers\SystemController;
use Illuminate\Support\Facades\Route;

// System Diagnostics routes (supports both /dianosis and /diagnosis)
Route::get('/dianosis', DiagnosisController::class)->name('system_dianosis');
Route::get('/diagnosis', DiagnosisController::class)->name('system_diagnosis');

// Guest / Authentication routes
Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('guest');
Route::match(['get', 'post'], '/logout', [AuthController::class, 'logout'])->name('logout');

// Authenticated Budget routes
Route::middleware('auth')->group(function () {
    // Budget List
    Route::get('/', [BudgetListController::class, 'index'])->name('budget_list');
    Route::get('/budget_list', [BudgetListController::class, 'index']);

    // User manual: readable while the system is frozen, so it stays outside not_frozen.
    Route::get('/manual', [ManualController::class, 'index'])->name('user_manual');

    // Budget Create & Mutation routes (protected by not_frozen middleware)
    Route::middleware('not_frozen')->group(function () {
        Route::get('/add_budget', [BudgetCreateController::class, 'home'])->name('budget_add_home');
        Route::match(['get', 'post'], '/add', [BudgetCreateController::class, 'vetManpower'])->name('budget_add');
        Route::match(['get', 'post'], '/add_non_vet', [BudgetCreateController::class, 'nonVetManpower'])->name('budget_add_non_vet');
        Route::match(['get', 'post'], '/add_adjustment', [BudgetCreateController::class, 'positionAdjustment'])->name('budget_add_adjustment');
        Route::match(['get', 'post'], '/add_medical_equipment', [BudgetCreateController::class, 'medicalEquipment'])->name('budget_add_medical_equipment');
        Route::match(['get', 'post'], '/add_computer_equipment', [BudgetCreateController::class, 'computerEquipment'])->name('budget_add_computer_equipment');
        Route::match(['get', 'post'], '/add_furniture', [BudgetCreateController::class, 'furniture'])->name('budget_add_furniture');
        Route::match(['get', 'post'], '/add_tools_equipment', [BudgetCreateController::class, 'toolsEquipment'])->name('budget_add_tools_equipment');
        Route::match(['get', 'post'], '/add_car', [BudgetCreateController::class, 'car'])->name('budget_add_car');
        Route::match(['get', 'post'], '/add_renovate', [BudgetCreateController::class, 'renovate'])->name('budget_add_renovate');
        Route::match(['get', 'post'], '/add_software', [BudgetCreateController::class, 'software'])->name('budget_add_software');
        Route::match(['get', 'post'], '/add_gl_entry', [BudgetCreateController::class, 'glEntry'])->name('budget_add_gl_entry');
        Route::match(['get', 'post'], '/add_revenue', [BudgetCreateController::class, 'revenue'])->name('budget_add_revenue');
        Route::match(['get', 'post'], '/add_budget_plan', [BudgetCreateController::class, 'budgetPlan'])->name('budget_add_budget_plan');
        Route::match(['get', 'post'], '/add_gl_actual_template', [BudgetCreateController::class, 'glActualTemplate'])->name('budget_add_gl_actual_template');

        Route::post('/api/document/update/{doc_type}/{doc_no}', [BudgetDocumentApiController::class, 'updateDocument'])->name('api_document_update');
        Route::post('/api/document/approve/{doc_type}/{doc_no}', [BudgetDocumentApiController::class, 'approveDocument'])->name('api_document_approve');
        Route::post('/api/document/cancel/{doc_type}/{doc_no}', [BudgetDocumentApiController::class, 'cancelDocument'])->name('api_document_cancel');
    });

    /*
    |--------------------------------------------------------------------------
    | Dashboard Routes
    |--------------------------------------------------------------------------
    */
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('budget_dashboard');
    Route::get('/api/dashboard/data', [DashboardController::class, 'data'])->name('api_dashboard_data');
    Route::get('/api/dashboard/export', [DashboardController::class, 'export'])->name('api_dashboard_export');
    Route::get('/summary', [SummaryController::class, 'home'])->name('budget_summary');
    Route::get('/summary/overview', [SummaryController::class, 'index'])->name('budget_summary_overview');
    Route::get('/api/summary/data', [SummaryController::class, 'data'])->name('api_summary_data');
    Route::get('/api/summary/export', [SummaryController::class, 'export'])->name('api_summary_export');
    Route::get('/summary/{report}', [SummaryBreakdownController::class, 'index'])
        ->whereIn('report', BudgetBreakdownService::slugs())->name('budget_summary_breakdown');
    Route::get('/api/summary/{report}/data', [SummaryBreakdownController::class, 'data'])
        ->whereIn('report', BudgetBreakdownService::slugs())->name('api_summary_breakdown_data');
    Route::get('/api/summary/{report}/export', [SummaryBreakdownController::class, 'export'])
        ->whereIn('report', BudgetBreakdownService::slugs())->name('api_summary_breakdown_export');

    // Budget Document APIs
    Route::get('/api/get_documents/{category_code}', [BudgetDocumentApiController::class, 'getDocuments'])->name('api_get_documents');
    Route::get('/api/document/{doc_type}/{doc_no}', [BudgetDocumentApiController::class, 'getDocumentDetail'])->name('api_document_detail');
    Route::get('/api/general_ledgers', [BudgetDocumentApiController::class, 'getGeneralLedgers'])->name('api_general_ledgers');
    Route::get('/api/check_duplicate_document', [BudgetDocumentApiController::class, 'checkDuplicate'])->name('api_check_duplicate_document');
    Route::match(['get', 'post'], '/api/session/keepalive', [BudgetDocumentApiController::class, 'keepalive'])->name('api_session_keepalive');

    // Admin: item master upkeep. Outside not_frozen because admins work while the system is frozen.
    Route::middleware('admin')->group(function () {
        Route::get('/admin/item-master', [ItemMasterController::class, 'index'])->name('admin_item_master');
        Route::get('/api/admin/item-master', [ItemMasterController::class, 'list'])->name('api_admin_item_master_list');
        Route::post('/api/admin/item-master', [ItemMasterController::class, 'store'])->name('api_admin_item_master_store');
        Route::put('/api/admin/item-master/{item}', [ItemMasterController::class, 'update'])->whereNumber('item')->name('api_admin_item_master_update');
        Route::delete('/api/admin/item-master/{item}', [ItemMasterController::class, 'destroy'])->whereNumber('item')->name('api_admin_item_master_destroy');
    });

    // System Control APIs
    Route::post('/system/toggle_freeze', [SystemController::class, 'toggleFreeze'])->name('toggle_freeze');
    Route::post('/system/set_active_year', [SystemController::class, 'setActiveYear'])->name('set_active_year');
});
