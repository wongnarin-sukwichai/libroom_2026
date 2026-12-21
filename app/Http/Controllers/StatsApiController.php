<?php

namespace App\Http\Controllers;

use App\Support\UsageStats;
use Carbon\Carbon;

/**
 * API สถิติสำหรับระบบภายนอก (Authorization: Bearer LIBROOM_STATS_API_TOKEN) — ยอดรวมเท่านั้น ไม่มีข้อมูลรายบุคคล
 * GET /api/stats/usage          เดือนปัจจุบัน
 * GET /api/stats/usage/summary  ทั้งปีปฏิทิน + เทียบเดือนก่อน + รายละเอียดราย zone (LibBoard)
 */
class StatsApiController extends Controller
{
    public function usage()
    {
        $now   = Carbon::now('Asia/Bangkok');
        $stats = UsageStats::monthly($now, $now);

        return response()->json([
            'month'        => $stats['from'],
            'label'        => UsageStats::monthLabel($now),
            'unit'         => $stats['unit'],
            'generated_at' => $now->toIso8601String(),
            'total'        => $stats['total'],
            'locations'    => $stats['locations']->map(fn ($loc) => [
                'id'    => $loc['id'],
                'title' => $loc['title'],
                'total' => $loc['total'],
                'zones' => $loc['zones']->map(fn ($z) => [
                    'id'    => $z['id'],
                    'title' => $z['title'],
                    'count' => $loc['rows'][0]['zones'][$z['id']] ?? 0,
                ])->values(),
            ])->values(),
        ]);
    }

    /** ทุกอย่างที่แดชบอร์ด LibBoard ใช้ ในการเรียกครั้งเดียว · monthly = 12 ช่อง ม.ค.–ธ.ค. ของปีนี้ */
    public function summary()
    {
        $now     = Carbon::now('Asia/Bangkok');
        $stats   = UsageStats::monthly($now->copy()->startOfYear(), $now->copy()->endOfYear());
        $details = UsageStats::zoneDetails($now);

        return response()->json([
            'generated_at'     => $now->toIso8601String(),
            'unit'             => $stats['unit'],
            'month'            => $now->format('Y-m'),
            'months'           => $stats['months'],
            'month_over_month' => UsageStats::monthOverMonth($now),
            'locations'        => $stats['locations']->map(fn ($loc) => [
                'id'    => $loc['id'],
                'title' => $loc['title'],
                'zones' => $loc['zones']->map(fn ($z) => [
                    'id'      => $z['id'],
                    'title'   => $z['title'],
                    'monthly' => $loc['rows']->map(fn ($r) => $r['zones'][$z['id']] ?? 0)->values(),
                ] + ($details[$z['id']] ?? ['rooms' => [], 'hourly' => [], 'bookings_today' => 0]))->values(),
            ])->values(),
        ]);
    }
}
