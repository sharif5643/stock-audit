<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AuditSession extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['snapshot_at' => 'datetime', 'submitted_at' => 'datetime', 'extra_scans' => 'array',
            'main_result' => 'array', 'snapshot_seq' => 'integer'];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(AuditStockSnapshot::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(AuditSessionItem::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(AuditApproval::class)->orderBy('created_at');
    }

    public function isCounting(): bool
    {
        return $this->status === 'counting';
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'counting' => 'กำลังนับ', 'submitted' => 'ส่งแล้ว รอร้านอนุมัติ', 'approved' => 'ร้านอนุมัติแล้ว',
            'rejected' => 'ร้านไม่อนุมัติ', 'matched' => 'ตรงทั้งหมด', 'cancelled' => 'ยกเลิก', default => $this->status,
        };
    }
}
