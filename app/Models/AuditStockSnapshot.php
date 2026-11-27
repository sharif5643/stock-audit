<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AuditStockSnapshot extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['barcodes' => 'array', 'units' => 'array', 'system_qty' => 'integer', 'added_during_count' => 'boolean'];
    }

    public function isUnit(): bool
    {
        return $this->count_by === 'unit';
    }
}
