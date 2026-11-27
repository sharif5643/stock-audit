<?php

use App\Http\Middleware\SecurityHeaders;
use App\Support\ShopApiException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        // Render's proxy has no fixed address; elsewhere only a proxy on the same host is trusted.
        $middleware->trustProxies(at: env('TRUSTED_PROXIES') === '*' ? '*' : ['127.0.0.1', '::1']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport(ShopApiException::class);   // an answer from the shop (wrong password, expired), not a fault here
        // the shop's system is another website: say plainly when it cannot be reached or the sign-in ran out
        $exceptions->render(function (ShopApiException $e, Request $request) {
            if ($e->isAuth()) {
                $request->session()->forget('main');

                return $request->expectsJson() ? response()->json(['ok' => false, 'message' => $e->getMessage(), 'login' => true], 401)
                    : redirect()->route('login')->with('error', $e->getMessage());
            }

            return $request->expectsJson() ? response()->json(['ok' => false, 'message' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        });
        $exceptions->render(function (ConnectionException $e, Request $request) {
            $message = 'ติดต่อระบบร้านไม่ได้ ตรวจสอบอินเทอร์เน็ตแล้วลองใหม่';

            return $request->expectsJson() ? response()->json(['ok' => false, 'message' => $message], 503) : back()->with('error', $message);
        });
    })->create();
