<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Append-only record of everything done in the app. */
class AuditLog extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['data' => 'array', 'created_at' => 'datetime'];
    }

    public static function record(string $event, array $data = [], ?AuditSession $session = null): void
    {
        $who = session('main.user');
        static::query()->create(['event' => $event, 'data' => $data, 'audit_session_id' => $session?->id,
            'shop_id' => $session?->shop_id ?? session('main.shop_id'), 'user_name' => $who['name'] ?? null,
            'ip' => request()->ip()]);
    }
}
