<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bảo vệ API gói đề mã hoá (v3) bằng token bearer. Token rỗng => coi như không có API (404).
 * Đây chỉ là lớp phụ — đề đã mã hoá bằng mã 6 ký tự nên an toàn không phụ thuộc token này.
 */
class VerifyExamToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) config('exampkg.token');
        if ($token === '') {
            abort(404);
        }
        if (strlen($token) < 32) {
            return response()->json(['ok' => false, 'message' => 'EXAM_PKG_TOKEN phải dài tối thiểu 32 ký tự.'], 503);
        }

        $key = 'exampkg-auth:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return response()->json(['ok' => false, 'message' => 'Sai token quá nhiều lần, thử lại sau.'], 429);
        }
        if (! hash_equals($token, (string) $request->bearerToken())) {
            RateLimiter::hit($key, 600);

            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 401);
        }

        return $next($request);
    }
}
