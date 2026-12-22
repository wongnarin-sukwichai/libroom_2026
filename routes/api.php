<?php

use App\Http\Controllers\Admin\AdminOverviewController;
use App\Http\Controllers\KioskController;
use App\Http\Controllers\StatsApiController;
use Illuminate\Support\Facades\Route;

Route::middleware('api.token')->group(function () {
    Route::get('/overview-service',          [AdminOverviewController::class, 'serviceStats']);
    Route::get('/overview-most',             [AdminOverviewController::class, 'mostStats']);
    Route::get('/getAccess/{roomId}/{code}', [KioskController::class, 'getAccess']);
});

// สถิติให้ระบบอื่นดึงไปใช้ — token แยกจาก kiosk, admin จัดการที่ ตั้งค่าระบบ › API token (App\Support\ApiToken)
// ไม่เกิน 60 ครั้ง/นาที เหมือน libwork_new
Route::middleware(['throttle:60,1', 'api.token:stats_api_token'])->group(function () {
    // เดือนปัจจุบัน
    Route::get('/stats/usage', [StatsApiController::class, 'usage']);
    // ทั้งปี + เทียบเดือนก่อน + ราย zone (แดชบอร์ด LibBoard)
    Route::get('/stats/usage/summary', [StatsApiController::class, 'summary']);
});
