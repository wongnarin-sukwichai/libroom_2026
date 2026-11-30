<?php

namespace App\Support;

use App\Models\Location;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * สถิติการเข้าใช้งานรายเดือน แยกตาม location → zone (หน่วย: คน)
 *
 * นับ "คน" = bookings.status = checked_in, 1 คน × 1 ห้อง × 1 วัน = 1 (จองหลายชั่วโมงติดกันก็นับ 1)
 * staff booking (source=staff) ไม่มีแถว bookings จึงไม่ถูกนับ
 * ใช้ร่วมกันใน AdminStatsController (หน้า admin) และ Api\StatsController (API ภายนอก)
 */
class UsageStats
{
    public const COUNTED_STATUSES = ['checked_in'];

    private const THAI_MONTHS = [
        1 => 'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน',
        'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม',
    ];

    /**
     * @param  Carbon  $from  วันใดก็ได้ในเดือนเริ่ม
     * @param  Carbon  $to    วันใดก็ได้ในเดือนสุดท้าย
     */
    public static function monthly(Carbon $from, Carbon $to): array
    {
        $start = $from->copy()->startOfMonth();
        $end   = $to->copy()->endOfMonth();

        $counts = DB::table('bookings')
            ->join('booking_groups', 'booking_groups.id', '=', 'bookings.group_id')
            ->join('rooms', 'rooms.id', '=', 'booking_groups.room_id')
            ->whereIn('bookings.status', self::COUNTED_STATUSES)
            ->whereBetween('booking_groups.date', [$start->toDateString(), $end->toDateString()])
            ->groupBy('ym', 'rooms.zone_id')
            ->select(
                DB::raw("DATE_FORMAT(booking_groups.date, '%Y-%m') as ym"),
                'rooms.zone_id',
                DB::raw('COUNT(DISTINCT bookings.user_id, booking_groups.room_id, booking_groups.date) as people'),
            )
            ->get()
            ->groupBy('ym')
            ->map(fn ($rows) => $rows->pluck('people', 'zone_id')->map(fn ($v) => (int) $v));

        $months = [];
        for ($m = $start->copy(); $m->lte($end); $m->addMonth()) {
            $months[] = [
                'key'   => $m->format('Y-m'),
                'label' => self::monthLabel($m),
            ];
        }

        $locations = Location::with(['zones' => fn ($q) => $q->orderBy('id')])
            ->orderBy('id')
            ->get()
            ->map(function ($loc) use ($months, $counts) {
                $zones = $loc->zones->map(fn ($z) => ['id' => $z->id, 'title' => $z->title, 'icon' => $z->icon])->values();

                $rows = collect($months)->map(function ($mo) use ($zones, $counts) {
                    $byZone = $zones->mapWithKeys(fn ($z) => [$z['id'] => $counts[$mo['key']][$z['id']] ?? 0]);
                    return [
                        'month' => $mo['key'],
                        'label' => $mo['label'],
                        'zones' => $byZone,
                        'total' => $byZone->sum(),
                    ];
                })->values();

                return [
                    'id'    => $loc->id,
                    'title' => $loc->title,
                    'zones' => $zones,
                    'rows'  => $rows,
                    'total' => $rows->sum('total'),
                ];
            })
            ->filter(fn ($loc) => $loc['zones']->isNotEmpty())
            ->values();

        return [
            'from'      => $start->format('Y-m'),
            'to'        => $end->format('Y-m'),
            'months'    => $months,
            'unit'      => 'คน',
            'locations' => $locations,
            'total'     => $locations->sum('total'),
        ];
    }

    /**
     * เดือนนี้ (วันที่ 1 → วันนี้) เทียบ "ช่วงวันเดียวกัน" ของเดือนก่อน แยกตาม location
     * เดือนนี้ยังไม่จบ → เทียบกับทั้งเดือนก่อนจะดูลดลงเสมอ จึงตัดเดือนก่อนให้ยาวเท่ากัน
     * (เดือนก่อนสั้นกว่า เช่น 31 มี.ค. → ก.พ. ถึงสิ้นเดือน)
     */
    public static function monthOverMonth(Carbon $today): array
    {
        $curStart  = $today->copy()->startOfMonth();
        $curEnd    = $today->copy()->startOfDay();
        $prevStart = $curStart->copy()->subMonthNoOverflow();
        $prevEnd   = $prevStart->copy()->day(min($today->day, $prevStart->daysInMonth));

        $count = fn (Carbon $a, Carbon $b) => DB::table('bookings')
            ->join('booking_groups', 'booking_groups.id', '=', 'bookings.group_id')
            ->join('rooms', 'rooms.id', '=', 'booking_groups.room_id')
            ->join('zones', 'zones.id', '=', 'rooms.zone_id')
            ->whereIn('bookings.status', self::COUNTED_STATUSES)
            ->whereBetween('booking_groups.date', [$a->toDateString(), $b->toDateString()])
            ->groupBy('zones.loc_id')
            ->select('zones.loc_id', DB::raw('COUNT(DISTINCT bookings.user_id, booking_groups.room_id, booking_groups.date) as people'))
            ->pluck('people', 'zones.loc_id');

        $cur  = $count($curStart, $curEnd);
        $prev = $count($prevStart, $prevEnd);

        // เฉพาะ location ที่มี zone — ลำดับเดียวกับ monthly() (สีอาคารจะตรงกัน)
        $locations = Location::has('zones')->orderBy('id')->get(['id', 'title'])
            ->map(fn ($l) => [
                'id'      => $l->id,
                'title'   => $l->title,
                'current' => (int) ($cur[$l->id] ?? 0),
                'previous'=> (int) ($prev[$l->id] ?? 0),
            ])->values();

        $range = fn (Carbon $a, Carbon $b) => $a->day === $b->day
            ? $a->day . ' ' . self::monthLabel($a)
            : $a->day . '–' . $b->day . ' ' . self::monthLabel($a);

        return [
            'unit'           => 'คน',
            'current_label'  => self::monthLabel($curStart),
            'previous_label' => self::monthLabel($prevStart),
            'current_range'  => $range($curStart, $curEnd),
            'previous_range' => $range($prevStart, $prevEnd),
            'locations'      => $locations,
        ];
    }

    /** "ตุลาคม 2569" */
    public static function monthLabel(Carbon $m): string
    {
        return self::THAI_MONTHS[$m->month] . ' ' . ($m->year + 543);
    }
}
