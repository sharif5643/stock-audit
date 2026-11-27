<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Shop;
use App\Support\ShopApi;
use App\Support\ShopApiException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/** Sign in with the counter's own account in the shop's system (role "ผู้ตรวจนับสต็อก"). */
class AuthController extends Controller
{
    public function show(): View|RedirectResponse
    {
        if (session()->has('main.token')) {
            return redirect()->route('rounds.index');
        }

        return view('login', ['shops' => Shop::query()->where('is_active', true)->orderBy('name')->get()]);
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'shop_id' => ['required', 'uuid'], 'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:200'], 'otp' => ['nullable', 'string', 'max:20'],
        ]);
        $key = 'login:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return back()->withInput($request->except('password'))->with('error', 'ลองหลายครั้งเกินไป รอสักครู่แล้วลองใหม่');
        }
        $shop = Shop::query()->where('is_active', true)->findOrFail($data['shop_id']);

        try {
            $res = (new ShopApi($shop))->login($data['username'], $data['password'], $data['otp'] ?? null);
        } catch (ShopApiException $e) {
            RateLimiter::hit($key, 300);

            return back()->withInput($request->except('password'))->with('error', $e->getMessage())
                ->with('need_otp', (bool) ($e->body['two_factor'] ?? false));
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->put('main', ['shop_id' => $shop->id, 'shop_name' => $shop->name, 'token' => $res['token'],
            'expires_at' => $res['expires_at'], 'user' => $res['user']]);
        AuditLog::record('login', ['shop' => $shop->name, 'username' => $res['user']['username']]);

        return redirect()->route('rounds.index');
    }

    public function logout(Request $request): RedirectResponse
    {
        if ($request->session()->has('main.token')) {
            ShopApi::current()->logout();
            AuditLog::record('logout');
        }
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
