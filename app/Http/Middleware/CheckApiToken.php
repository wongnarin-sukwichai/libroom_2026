<?php

namespace App\Http\Middleware;

use App\Support\ApiToken;
use Closure;
use Illuminate\Http\Request;

class CheckApiToken
{
    /**
     * @param  string  $key  ชื่อ token ใน config('services.libroom.*') — เช่น `api.token:stats_api_token`
     *                       แยก token ต่อผู้ใช้ API จะได้เพิกถอนทีละรายได้
     *                       stats_api_token จัดการจากหน้าเว็บ (App\Support\ApiToken) — ยังไม่เคยสร้าง = ใช้ค่าใน .env
     */
    public function handle(Request $request, Closure $next, string $key = 'v2_api_token')
    {
        if ($key === 'stats_api_token') {
            return ApiToken::check($request->bearerToken())
                ? $next($request)
                : response()->json(['message' => 'Unauthorized'], 401);
        }

        $token = config("services.libroom.{$key}");

        if (!$token || !is_string($request->bearerToken()) || !hash_equals($token, $request->bearerToken())) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        return $next($request);
    }
}
