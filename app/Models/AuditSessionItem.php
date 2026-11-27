<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AuditSessionItem extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['scanned' => 'array', 'counted_at' => 'datetime', 'counted_qty' => 'integer', 'seq_at_count' => 'integer', 'round' => 'integer', 'needs_recount' => 'boolean'];
    }
}
