<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * bookings.group_id ไม่เคยมี index → ทุก UPDATE/SELECT ตาม group ต้องสแกนทั้งตาราง
 * ทำให้ cron bookings:cancel-expired ช้าจนรันซ้อนกันและ MySQL "Too many connections" (host 2026-12-12)
 * host เพิ่ม index นี้ด้วย SQL ไปแล้ว → เช็คก่อน ถ้ามีอยู่แล้วให้ข้าม
 */
return new class extends Migration
{
    private const NAME = 'bookings_group_id_status_index';

    public function up(): void
    {
        if ($this->exists()) {
            return;
        }

        Schema::table('bookings', function (Blueprint $table) {
            $table->index(['group_id', 'status'], self::NAME);
        });
    }

    public function down(): void
    {
        if (! $this->exists()) {
            return;
        }

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(self::NAME);
        });
    }

    private function exists(): bool
    {
        return collect(Schema::getIndexes('bookings'))->contains(fn ($i) => $i['name'] === self::NAME);
    }
};
