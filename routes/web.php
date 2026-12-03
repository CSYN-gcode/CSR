<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\CustomersController;
use App\Http\Controllers\CsrDocumentController;
use App\Http\Controllers\CsrMonitoringController;
use App\Http\Controllers\YecEmailRecipientsController;
// use App\Http\Controllers\SituationsController;
// use App\Http\Controllers\CsrDocumentController;

use App\Http\Controllers\UserController;
// use App\Http\Controllers\DmrpqcTsController;
// use App\Http\Controllers\DiesetConditionController;
// use App\Http\Controllers\ExportPdfController;

use Illuminate\Support\Facades\Response;
/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', function () {
    return view('dashboard');
})->name('dashboard');

Route::get('/dashboard', function () {
    return view('dashboard');
})->name('dashboard');

Route::get('/users', function () {
    return view('users');
})->name('users');

Route::get('/customers', function () {
    return view('customers');
})->name('customers');

Route::get('/situations', function () {
    return view('situations');
})->name('situations');

Route::get('/csr_documents', function () {
    return view('csr_documents');
})->name('csr_documents');

// User CONTROLLER
Route::controller(UserController::class)->group(function () {
    Route::get('/view_users', 'viewUsersInfo')->name('view_users');
    Route::post('/add_users', 'addUsersInfo')->name('add_users');
    Route::get('/get_users_by_id', 'getUsersById')->name('get_users_by_id');
    Route::post('/update_users_status', 'updateUsersStatus')->name('update_users_status');
    Route::get('/get_rapidx_users', 'getRapidxUsers')->name('get_rapidx_users');
});

// Customers CONTROLLER
Route::controller(CustomersController::class)->group(function () {
    Route::get('/view_customers', 'viewCustomersInfo')->name('view_customers');
    Route::post('/add_customers', 'addCustomersInfo')->name('add_customers');
    Route::get('/get_customers_by_id', 'getCustomersById')->name('get_customers_by_id');
    Route::post('/update_customers_status', 'updateCustomersStatus')->name('update_customers_status');
    // Route::get('/get_customers', 'getCustomers')->name('get_customers');
    Route::get('/get_customer_dropdown_list', 'getCustomersDropdownList')->name('get_customer_dropdown_list');
});

// CSR Document CONTROLLER
Route::controller(CsrDocumentController::class)->group(function () {
    Route::get('/view_csr_document', 'viewCsrDocumentInfo')->name('view_csr_document');
    Route::post('/add_csr_document', 'addCsrDocumentInfo')->name('add_csr_document');
    Route::get('/get_csr_document_by_id', 'getCsrDocumentById')->name('get_csr_document_by_id');
    Route::post('/update_csr_document_status', 'updateCsrDocumentStatus')->name('update_csr_document_status');
    Route::post('/act_csr_approval', 'actCsrApproval')->name('act_csr_approval');
    Route::get('/download_file/{id}/{type}', 'downloadFile')->name('download_file');
    Route::get('/download_evidence_file/{id}/{type}', 'downloadEvidenceFile')->name('download_evidence_file');
    Route::get('/view_images', 'viewImages')->name('view_images');
    Route::get('/get_csr_document_list', 'getCsrDocumentList')->name('get_csr_document_list');
    Route::get('/get_csr_email_recipients', 'getCsrEmailRecipients')->name('get_csr_email_recipients');
    Route::get('/get_csr_section_heads', 'getCsrSectionHeads')->name('get_csr_section_heads');
    Route::get('/get_csr_dashboard_counts', 'getCsrDashboardCounts')->name('get_csr_dashboard_counts');

    // Step 3 (QAS Review) and Step 4 (SCM Approval)
    Route::post('/upload_csr_matrix_version', 'uploadCsrMatrixVersion')->name('upload_csr_matrix_version');
    Route::post('/submit_csr_to_scm', 'submitCsrToScm')->name('submit_csr_to_scm');
    Route::post('/act_csr_scm_approval', 'actCsrScmApproval')->name('act_csr_scm_approval');
    // Logged downloads; {version} is a CSR Matrix version number (1 = DCC file) or "latest"
    Route::get('/download_csr_matrix/{id}/{version}', 'downloadCsrMatrix')->name('download_csr_matrix');
    Route::get('/download_csr_manual/{id}', 'downloadCsrManual')->name('download_csr_manual');
});

// Step 10: Dashboard monitoring table (annual review)
Route::controller(CsrMonitoringController::class)->group(function () {
    Route::get('/view_csr_monitoring', 'viewCsrMonitoring')->name('view_csr_monitoring');
    Route::get('/get_csr_monitoring_filters', 'getCsrMonitoringFilters')->name('get_csr_monitoring_filters');
});

// YEC Email Recipients CONTROLLER (access limited to YecEmailRecipientsController::ALLOWED_POSITIONS)
Route::controller(YecEmailRecipientsController::class)->group(function () {
    Route::get('/yec_email_recipients', 'index')->name('yec_email_recipients');
    Route::get('/view_yec_email_recipients', 'viewYecEmailRecipientsInfo')->name('view_yec_email_recipients');
    Route::post('/add_yec_email_recipients', 'addYecEmailRecipientsInfo')->name('add_yec_email_recipients');
    Route::get('/get_yec_email_recipients_by_id', 'getYecEmailRecipientsById')->name('get_yec_email_recipients_by_id');
    Route::post('/update_yec_email_recipients_status', 'updateYecEmailRecipientsStatus')->name('update_yec_email_recipients_status');
});
