<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Str;

/**
 * token ของ API สถิติ (/api/stats/usage, /api/stats/usage/summary) ให้ระบบอื่น เช่น LibBoard
 * admin สร้าง/เปลี่ยน/ยกเลิกเองที่ ตั้งค่าระบบ › API token (แบบเดียวกับ libwork_new)
 *
 * - เก็บเฉพาะ hash (sha256) ในตาราง settings · ตัว token เห็นได้ครั้งเดียวตอนสร้าง · มีได้ทีละ 1 อัน
 * - ยังไม่เคยสร้างจากหน้าเว็บ (ไม่มีแถว stats_api_token_hash) → ใช้ LIBROOM_STATS_API_TOKEN ใน .env ต่อ (token เดิม)
 *   สร้างใหม่หรือกดยกเลิกเมื่อไร ค่าใน .env จะไม่ถูกใช้อีก
 */
class ApiToken
{
    private const HASH    = 'stats_api_token_hash';
    private const CREATED = 'stats_api_token_created_at';
    private const USED    = 'stats_api_token_last_used_at';

    public static function generate(): string
    {
        $plain = 'lr_' . Str::random(48);
        Setting::put(self::HASH, hash('sha256', $plain));
        Setting::put(self::CREATED, now()->toIso8601String());
        Setting::put(self::USED, '');

        return $plain;
    }

    public static function revoke(): void
    {
        Setting::put(self::HASH, '');   // แถวยังอยู่ = เลิกใช้ค่าจาก .env ด้วย
        Setting::put(self::CREATED, '');
        Setting::put(self::USED, '');
    }

    public static function check(?string $plain): bool
    {
        if (! is_string($plain) || $plain === '') {
            return false;
        }

        $ok = match (self::source()) {
            'web'   => hash_equals((string) Setting::get(self::HASH), hash('sha256', $plain)),
            'env'   => hash_equals((string) self::envToken(), $plain),
            default => false,
        };

        if ($ok) {
            // บันทึกเวลาใช้ล่าสุด ไม่เกินทุก 10 นาที
            $last = Setting::get(self::USED);
            if (! $last || now()->diffInMinutes($last, true) >= 10) {
                Setting::put(self::USED, now()->toIso8601String());
            }
        }

        return $ok;
    }

    /** web = สร้างจากหน้าเว็บ · env = token เดิมใน .env · none = ไม่มี token (เรียก API ไม่ได้) */
    public static function source(): string
    {
        $row = Setting::query()->where('key', self::HASH)->first();

        if ($row) {
            return filled($row->value) ? 'web' : 'none';
        }

        return filled(self::envToken()) ? 'env' : 'none';
    }

    public static function info(): array
    {
        $source = self::source();

        return [
            'exists'       => $source !== 'none',
            'source'       => $source,
            'created_at'   => $source === 'web' ? (Setting::get(self::CREATED) ?: null) : null,
            'last_used_at' => $source !== 'none' ? (Setting::get(self::USED) ?: null) : null,
        ];
    }

    private static function envToken(): ?string
    {
        return config('services.libroom.stats_api_token');
    }
}
