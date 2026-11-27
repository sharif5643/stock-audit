<?php

use App\Models\Shop;
use Illuminate\Support\Facades\Artisan;

// The counter's own list of shops (each one = a shop system that gave him a "ผู้ตรวจนับสต็อก" account).
Artisan::command('shop:add {name} {url}', function (string $name, string $url) {
    $url = rtrim($url, '/');
    if (! preg_match('#^https://#', $url) && ! app()->environment('local', 'testing')) {
        $this->error('ต้องเป็น https://');

        return 1;
    }
    $shop = Shop::query()->updateOrCreate(['api_base_url' => $url], ['name' => $name, 'is_active' => true]);
    $this->info("เพิ่มร้าน {$shop->name} ({$shop->api_base_url}) แล้ว");
})->purpose('เพิ่มร้านที่ใช้แอปตรวจนับ');

Artisan::command('shop:list', function () {
    $this->table(['ชื่อร้าน', 'ที่อยู่ระบบร้าน', 'ใช้งาน'], Shop::query()->orderBy('name')->get(['name', 'api_base_url', 'is_active'])->toArray());
});
