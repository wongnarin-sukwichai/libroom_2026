<?php

use App\Http\Controllers\Admin\AdminBannerController;
use App\Http\Controllers\Admin\AdminBookingController;
use App\Http\Controllers\Admin\AdminHolidayController;
use App\Http\Controllers\Admin\AdminKioskController;
use App\Http\Controllers\Admin\AdminMemberController;
use App\Http\Controllers\Admin\AdminOverviewController;
use App\Http\Controllers\Admin\AdminRoomController;
use App\Http\Controllers\Admin\AdminSettingController;
use App\Http\Controllers\Admin\AdminApiTokenController;
use App\Http\Controllers\Admin\AdminStatsController;
use App\Http\Controllers\Admin\AdminTimeController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\LocationController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', [LocationController::class, 'index'])->name('welcome');
Route::get('/welcome-test', [LocationController::class, 'indexTest'])->name('welcome.test'); // หน้าทดลอง layout/โทนสีใหม่ — ลบทิ้งได้เมื่อสรุปผลแล้ว

// TEMP: หน้าเทียบ badge A vs B — ลบทั้งบรรทัดนี้ + resources/js/Pages/Test.vue เมื่อเลือกเสร็จ
//Route::get('/badge-preview', fn() => Inertia::render('Test'))->name('badge.preview');

Route::get('/dashboard', fn() => Inertia::render('Dashboard'))
    ->middleware('auth:admin')
    ->name('admin.dashboard');

Route::middleware(['auth:admin', 'role.admin'])->group(function () {
    Route::get('/admin/users', [AdminUserController::class, 'index']);
    Route::post('/admin/users', [AdminUserController::class, 'store']);
    Route::put('/admin/users/{user}', [AdminUserController::class, 'update']);
    Route::delete('/admin/users/{user}', [AdminUserController::class, 'destroy']);

    Route::get('/admin/kiosk-bypass',              [AdminKioskController::class, 'index']);
    Route::post('/admin/kiosk-bypass',             [AdminKioskController::class, 'store']);
    Route::post('/admin/kiosk-bypass/{bypass}/toggle',  [AdminKioskController::class, 'toggle']);
    Route::delete('/admin/kiosk-bypass/{bypass}',  [AdminKioskController::class, 'destroy']);

    // โมดูล "ตั้งค่าระบบ" — admin เท่านั้น
    Route::get('/admin/members',                      [AdminMemberController::class, 'index']);
    Route::put('/admin/members/{member}/code',        [AdminMemberController::class, 'updateCode']);
    Route::post('/admin/members/{member}/block',      [AdminMemberController::class, 'block']);
    Route::post('/admin/members/{member}/unblock',    [AdminMemberController::class, 'unblock']);

    Route::get('/admin/holidays',              [AdminHolidayController::class, 'index']);
    Route::post('/admin/holidays',             [AdminHolidayController::class, 'store']);
    Route::delete('/admin/holidays/{holiday}', [AdminHolidayController::class, 'destroy']);

    Route::get('/admin/settings',  [AdminSettingController::class, 'index']);
    Route::put('/admin/settings',  [AdminSettingController::class, 'update']);

    // token ของ API สถิติ (ให้ LibBoard ฯลฯ) — สร้าง/เปลี่ยน/ยกเลิก
    Route::get('/admin/api-token',    [AdminApiTokenController::class, 'index']);
    Route::post('/admin/api-token',   [AdminApiTokenController::class, 'store']);
    Route::delete('/admin/api-token', [AdminApiTokenController::class, 'destroy']);

    Route::get('/admin/banners',            [AdminBannerController::class, 'index']);
    Route::post('/admin/banners',           [AdminBannerController::class, 'store']);
    Route::put('/admin/banners/reorder',    [AdminBannerController::class, 'reorder']);
    Route::put('/admin/banners/{banner}',   [AdminBannerController::class, 'update']);
    Route::delete('/admin/banners/{banner}',[AdminBannerController::class, 'destroy']);

    Route::get('/admin/times',          [AdminTimeController::class, 'index']);
    Route::post('/admin/times',         [AdminTimeController::class, 'store']);
    Route::put('/admin/times/{time}',   [AdminTimeController::class, 'update']);
    Route::delete('/admin/times/{time}', [AdminTimeController::class, 'destroy']);

    Route::post('/admin/locations/{location}/toggle',       [AdminRoomController::class, 'toggleLocation']);
    Route::post('/admin/zones/{zone}/toggle',               [AdminRoomController::class, 'toggleZone']);
    Route::post('/admin/rooms/{room}/toggle',               [AdminRoomController::class, 'toggleRoom']);
    Route::post('/admin/rooms/{room}/toggle-access',        [AdminRoomController::class, 'toggleRoomAccessControl']);
    Route::post('/admin/rooms/{room}/toggle-confirm-type',  [AdminRoomController::class, 'toggleRoomConfirmType']);
    Route::put('/admin/zones/{zone}/settings',              [AdminRoomController::class, 'updateZoneSettings']);
    Route::put('/admin/zones/{zone}/tools',                 [AdminRoomController::class, 'updateZoneTools']);
    Route::put('/admin/rooms/{room}/tools',                 [AdminRoomController::class, 'updateRoomTools']);
    Route::post('/admin/tools',                             [AdminRoomController::class, 'toolStore']);
    Route::put('/admin/tools/{tool}',                       [AdminRoomController::class, 'toolUpdate']);
    Route::delete('/admin/tools/{tool}',                    [AdminRoomController::class, 'toolDestroy']);
    Route::put('/admin/zones/{zone}/scan-prefix',           [AdminRoomController::class, 'updateZonePrefix']);
    Route::post('/admin/rooms/{room}/scan-code',            [AdminRoomController::class, 'generateRoomScanCode']);
    Route::put('/admin/rooms/{room}/scan-code',             [AdminRoomController::class, 'updateRoomScanCode']);
    Route::get('/admin/zones/{zone}/qr-sheet',              [AdminRoomController::class, 'qrSheet'])->name('admin.qr-sheet');
});

// admin + staff — งานหน้าเคาน์เตอร์
Route::middleware('auth:admin')->group(function () {
    Route::get('/admin/overview-stats',   [AdminOverviewController::class, 'stats']);
    Route::get('/admin/overview-service', [AdminOverviewController::class, 'serviceStats']);
    Route::get('/admin/overview-most',    [AdminOverviewController::class, 'mostStats']);
    Route::get('/admin/bookings',              [AdminBookingController::class, 'index']);
    Route::get('/admin/bookings/room-day',     [AdminBookingController::class, 'roomDay']);
    Route::get('/admin/bookings/board-summary', [AdminBookingController::class, 'boardSummary']);
    Route::get('/admin/bookings/pending-count', [AdminBookingController::class, 'pendingCount']);
    Route::post('/admin/bookings/staff',   [AdminBookingController::class, 'staffStore']);
    Route::post('/admin/bookings/approve', [AdminBookingController::class, 'approveSession']);
    Route::post('/admin/bookings/reject',  [AdminBookingController::class, 'rejectSession']);
    Route::post('/admin/bookings/checkin', [AdminBookingController::class, 'checkinSession']);
    Route::post('/admin/bookings/cancel',  [AdminBookingController::class, 'cancelSession']);
    Route::post('/admin/bookings/end-early', [AdminBookingController::class, 'endEarly']);
    Route::get('/admin/bookings/walkin-lookup', [AdminBookingController::class, 'walkinLookup']);
    Route::post('/admin/bookings/walkin', [AdminBookingController::class, 'walkinStore']);

    Route::get('/admin/stats/usage', [AdminStatsController::class, 'usage']);
    Route::get('/admin/stats/usage/mom', [AdminStatsController::class, 'monthOverMonth']);

    // ผังห้อง (BookingBoard) ใช้รายการห้อง — read-only
    Route::get('/admin/rooms', [AdminRoomController::class, 'index']);
});

// Dev only — simulate member/admin/staff login (ทำงานเฉพาะ APP_ENV=local)
if (app()->environment('local')) {
    // member ทดสอบ 3 คน — ยังไม่มีในฐานข้อมูลก็สร้างให้เลย (ใช้ทดสอบ join กลุ่มหลายบัญชี)
    $devMember = fn (string $email, string $name) => \App\Models\Member::firstOrCreate(
        ['email' => $email],
        ['name' => $name, 'google_id' => 'dev-' . md5($email)],
    );

    Route::get('/dev/login-as-member', function () use ($devMember) {
        \Illuminate\Support\Facades\Auth::login($devMember('test.member@msu.ac.th', 'Test Member'));
        return redirect()->route('welcome');
    })->name('dev.login-member');

    Route::get('/dev/login-as-member2', function () use ($devMember) {
        \Illuminate\Support\Facades\Auth::login($devMember('test.member2@msu.ac.th', 'Test Member 2'));
        return redirect()->route('welcome');
    })->name('dev.login-member2');

    Route::get('/dev/login-as-member3', function () use ($devMember) {
        \Illuminate\Support\Facades\Auth::login($devMember('test.member3@msu.ac.th', 'Test Member 3'));
        return redirect()->route('welcome');
    })->name('dev.login-member3');

    // staff ทดสอบ — เห็นแค่ ภาพรวม / จัดการคำขอจอง / สถิติ (ไม่เห็นหมวด "ตั้งค่าระบบ")
    Route::get('/dev/login-as-staff', function () {
        $staff = \App\Models\User::firstOrCreate(
            ['email' => 'test.staff@msu.ac.th'],
            ['name' => 'Test Staff', 'role' => 'staff', 'google_id' => 'dev-staff'],
        );
        \Illuminate\Support\Facades\Auth::guard('admin')->login($staff);
        return redirect()->route('admin.dashboard');
    })->name('dev.login-staff');

    Route::get('/dev/login-as-admin', function () {
        $admin = \App\Models\User::where('email', 'wongnarin.s@msu.ac.th')->firstOrFail();
        \Illuminate\Support\Facades\Auth::guard('admin')->login($admin);
        return redirect()->route('admin.dashboard');
    })->name('dev.login-admin');
}

// สแกน QR ที่ตัว unit → จอง + เช็คอิน (auth เช็คภายใน controller)
Route::get('/s/{code}',       [\App\Http\Controllers\ScanBookController::class, 'show'])->name('scan.show');
Route::post('/s/{code}/book', [\App\Http\Controllers\ScanBookController::class, 'book'])->middleware('auth')->name('scan.book');

Route::get('/rooms/{room}/slots', [BookingController::class, 'slots'])->name('booking.slots');
Route::post('/bookings', [BookingController::class, 'store'])->middleware('auth')->name('booking.store');
Route::get('/my-bookings', [BookingController::class, 'myBookings'])->middleware('auth')->name('my-bookings');
Route::post('/booking-groups/{group}/cancel', [BookingController::class, 'cancel'])->middleware('auth')->name('booking.cancel');
Route::get('/join/{token}', [BookingController::class, 'joinPage'])->middleware('auth')->name('booking.join');
Route::post('/join/{token}', [BookingController::class, 'join'])->middleware('auth')->name('booking.join.submit');

// เจ้าหน้าที่จองแทน (walk-in) — หัวหน้ากลุ่มยืนยัน/ปฏิเสธเองภายใน 10 นาที
Route::get('/walkin/{token}', [BookingController::class, 'walkinShow'])->middleware('auth')->name('walkin.show');
Route::post('/walkin/{token}/accept', [BookingController::class, 'walkinAccept'])->middleware('auth')->name('walkin.accept');
Route::post('/walkin/{token}/decline', [BookingController::class, 'walkinDecline'])->middleware('auth')->name('walkin.decline');

Route::get('/api/locations', [LocationController::class, 'forBooking'])->middleware('auth:admin');

Route::get('/auth/google', [GoogleController::class, 'redirect'])->name('auth.google');
Route::get('/auth/google/callback', [GoogleController::class, 'callback']);
Route::post('/logout', [GoogleController::class, 'logout'])->name('logout');
