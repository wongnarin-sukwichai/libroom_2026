<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ยกเลิก booking_groups ที่ token หมดอายุและยังไม่ครบ min_capacity ทุก 1 นาที
// withoutOverlapping: รอบก่อนยังไม่จบ → ข้ามรอบนี้ (กันซ้อนจน MySQL เต็ม — เหตุการณ์ host 2026-12-12)
// 10 = ล็อกหมดอายุเองใน 10 นาที เผื่อ process ตายกลางทางแล้วล็อกค้าง
Schedule::command('bookings:cancel-expired')->everyMinute()->withoutOverlapping(10);

// refresh faculty/branch จากระบบ patron เดือนละครั้ง (เผื่อย้ายคณะ/เปลี่ยนหลักสูตร)
Schedule::command('members:sync-patron --stale=25')->monthlyOn(1, '03:00');
