@extends('layouts.app', ['title' => 'เข้าสู่ระบบ'])

@section('content')
    <h1 style="margin-top:32px">นับสต็อก</h1>
    <p class="muted">ใช้บัญชี "ผู้ตรวจนับสต็อก" ที่ร้านสร้างให้ในระบบของร้าน</p>
    @if ($shops->isEmpty())
        <div class="card">ยังไม่มีร้านในแอป เพิ่มร้านด้วยคำสั่ง <code>php artisan shop:add "ชื่อร้าน" https://ที่อยู่ระบบร้าน</code></div>
    @else
        <form method="POST" action="{{ route('login') }}" class="card">
            @csrf
            <label for="shop_id">ร้าน</label>
            <select id="shop_id" name="shop_id" required>
                @foreach ($shops as $shop)<option value="{{ $shop->id }}" @selected(old('shop_id') === $shop->id)>{{ $shop->name }}</option>@endforeach
            </select>
            <label for="username">ชื่อผู้ใช้</label>
            <input id="username" name="username" value="{{ old('username') }}" autocomplete="username" autocapitalize="none" required>
            <label for="password">รหัสผ่าน</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
            @if (session('need_otp') || old('otp'))
                <label for="otp">รหัสยืนยันสองขั้น (6 หลัก)</label>
                <input id="otp" name="otp" inputmode="numeric" autocomplete="one-time-code">
            @endif
            <button type="submit" class="btn btn-go btn-block" style="margin-top:16px">เข้าสู่ระบบ</button>
        </form>
    @endif
@endsection
