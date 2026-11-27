<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#14213d">
    <title>{{ $title ?? 'นับสต็อก' }} · Stock Audit</title>
    <link rel="stylesheet" href="{{ asset('app.css') }}?v=1">
</head>
<body>
    @if (session('main.token'))
        <header class="top">
            <div>
                <b>นับสต็อก</b>
                <small>{{ session('main.shop_name') }} · {{ session('main.user.name') }}</small>
            </div>
            <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit">ออกจากระบบ</button></form>
        </header>
    @endif
    <main>
        @if (session('ok'))<div class="flash flash-ok" role="status">{{ session('ok') }}</div>@endif
        @if (session('error'))<div class="flash flash-err" role="alert">{{ session('error') }}</div>@endif
        @if ($errors->any())<div class="flash flash-err" role="alert">{{ $errors->first() }}</div>@endif
        @yield('content')
    </main>
    @stack('end')
</body>
</html>
