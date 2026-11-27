<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Signed in = the session holds a shop-system audit token that has not expired. */
class EnsureShopLogin
{
    public function handle(Request $request, Closure $next): Response
    {
        $expires = $request->session()->get('main.expires_at');
        if (! $request->session()->has('main.token') || ($expires && now()->greaterThan($expires))) {
            $request->session()->forget('main');

            return redirect()->route('login')->with('error', $expires ? 'หมดเวลาเข้าระบบ กรุณาเข้าสู่ระบบใหม่' : null);
        }

        return $next($request);
    }
}
