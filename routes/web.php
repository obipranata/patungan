<?php

use App\Http\Controllers\BillController;
use App\Http\Controllers\ScanReceipt;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome');
Route::view('/periksa', 'review')->name('review');
Route::post('/pindai', ScanReceipt::class)->name('scan');

Route::pattern('host', '[a-f0-9]{64}');
Route::pattern('token', '[a-f0-9]{64}');
Route::pattern('participant', '[1-9][0-9]*');
Route::view('/b/{token}', 'bills.claim')->name('claim');
Route::get('/b/{token}/summary', [BillController::class, 'summary'])->name('summary');
Route::prefix('/manage/{host}')->group(function () {
    Route::get('/', [BillController::class, 'manage'])->name('manage');
    Route::view('/struk', 'review')->name('edit-receipt');
    Route::view('/pesanan/{participant}', 'bills.claim')->name('correct');
    Route::post('/hapus/{participant}', [BillController::class, 'remove'])->name('remove');
    Route::post('/reset', [BillController::class, 'remove'])->name('reset');
});
