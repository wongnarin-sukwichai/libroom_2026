<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ApiToken;

/** ตั้งค่าระบบ › API token — token ของ API สถิติ (admin เท่านั้น) */
class AdminApiTokenController extends Controller
{
    public function index()
    {
        return response()->json($this->payload());
    }

    /** สร้าง token ใหม่ (อันเก่าใช้ไม่ได้ทันที) · ตัว token ส่งกลับไปแสดงครั้งเดียว */
    public function store()
    {
        $plain = ApiToken::generate();

        return response()->json([...$this->payload(), 'new_token' => $plain]);
    }

    public function destroy()
    {
        ApiToken::revoke();

        return response()->json($this->payload());
    }

    private function payload(): array
    {
        return [
            ...ApiToken::info(),
            'endpoints' => [
                ['url' => url('/api/stats/usage'), 'desc' => 'สถิติการเข้าใช้งานเดือนปัจจุบัน แยกอาคาร/โซน'],
                ['url' => url('/api/stats/usage/summary'), 'desc' => 'ชุดสำหรับแดชบอร์ด: รายเดือนทั้งปี + เทียบเดือนก่อน + รายละเอียดราย zone'],
            ],
        ];
    }
}
