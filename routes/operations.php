<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\User\SiteTransferController;
use App\Http\Controllers\User\ClientChangeController;
use App\Http\Controllers\User\MeasurementController;
use App\Http\Controllers\User\RaBillController;
use App\Http\Controllers\User\WageStatementController;
use App\Http\Controllers\User\DayCloseController;
use App\Http\Controllers\User\AccountantCloseController;
use App\Http\Controllers\User\DeliveryCaseController;
use App\Http\Controllers\User\OperationsFileController;

// Included inside the existing authenticated, company- and project-guarded group.
Route::get('wage-statement',[WageStatementController::class,'index'])->name('wage_statement');
Route::get('transfers',[SiteTransferController::class,'index'])->name('material_transfers');
Route::post('transfers',[SiteTransferController::class,'dispatch'])->name('dispatch_transfer');
Route::get('transfers/{id}',[SiteTransferController::class,'show'])->name('transfer');
Route::post('transfers/{id}/receive',[SiteTransferController::class,'receive'])->name('receive_transfer');
Route::get('client-changes',[ClientChangeController::class,'index'])->name('client_changes');
Route::post('client-changes',[ClientChangeController::class,'save'])->name('record_client_change');
Route::get('client-changes/{id}',[ClientChangeController::class,'show'])->name('client_change');
Route::post('client-changes/{id}',[ClientChangeController::class,'save'])->name('update_client_change');
Route::post('client-changes/{id}/decision',[ClientChangeController::class,'decide'])->name('review_client_change');
Route::get('measurements',[MeasurementController::class,'index'])->name('measurements');
Route::post('measurements',[MeasurementController::class,'save'])->name('record_measurement');
Route::get('measurements/{id}',[MeasurementController::class,'show'])->name('measurement');
Route::post('measurements/{id}',[MeasurementController::class,'save'])->name('update_measurement');
Route::post('measurements/{id}/review',[MeasurementController::class,'review'])->name('approve_measurement');
Route::get('ra-bills',[RaBillController::class,'index'])->name('ra_bills');
Route::post('ra-bills',[RaBillController::class,'create'])->name('create_ra_bill');
Route::get('ra-bills/{id}',[RaBillController::class,'show'])->name('ra_bill');
Route::post('ra-bills/{id}/decision',[RaBillController::class,'decide'])->name('issue_ra_bill');
Route::get('day-close',[DayCloseController::class,'index'])->name('day_close');
Route::post('day-close',[DayCloseController::class,'store'])->name('record_day_close');
Route::get('accountant-close',[AccountantCloseController::class,'index'])->name('accountant_close');
Route::post('accountant-close/review',[AccountantCloseController::class,'review'])->name('close_accountant_week');
Route::post('accountant-close/expense',[AccountantCloseController::class,'expense'])->name('record_site_expense');
Route::post('accountant-close/attachment',[AccountantCloseController::class,'attachment'])->name('record_accounting_attachment');
Route::get('delivery-cases/{id}',[DeliveryCaseController::class,'show'])->name('delivery_case');
Route::post('delivery-cases/{id}/supplier',[DeliveryCaseController::class,'acknowledge'])->name('record_supplier_response');
Route::get('operations/files/{id}',[OperationsFileController::class,'show'])->name('operations_file');
