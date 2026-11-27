<?php

namespace App\Support;

use App\Models\AuditApproval;
use App\Models\AuditLog;
use App\Models\AuditSession;
use App\Models\AuditSessionItem;
use App\Models\AuditStockSnapshot;
use App\Models\Shop;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One counting round, from the snapshot to sending the result to the shop.
 *
 * Blind count: what the shop's system says is kept in the snapshot but never shown while counting.
 * Every counted item remembers the shop's ledger position (seq_at_count) at its last count, so the shop
 * can compare it with the right moment even though the branch keeps selling. The shop recomputes
 * everything itself when the result arrives — numbers here are for the counter's screen only.
 */
class RoundService
{
    public function start(ShopApi $api, Shop $shop, array $user, array $branch, array $warehouse, string $scope): AuditSession
    {
        $stock = $api->all('/audit/stock', ['warehouse_id' => $warehouse['warehouse_id']]);
        $seq = $stock['as_of_seq'];
        $units = $api->all('/audit/stock/units', ['warehouse_id' => $warehouse['warehouse_id'], 'as_of_seq' => $seq]);
        $unitsByVariant = collect($units['data'])->groupBy('variant_id');

        return DB::transaction(function () use ($shop, $user, $branch, $warehouse, $scope, $stock, $seq, $unitsByVariant) {
            $session = AuditSession::query()->create([
                'shop_id' => $shop->id, 'audit_no' => $this->nextNo($warehouse['code']),
                'main_location_id' => $branch['location_id'], 'location_name' => $branch['name'],
                'main_warehouse_id' => $warehouse['warehouse_id'], 'warehouse_code' => $warehouse['code'],
                'scope' => $scope, 'snapshot_seq' => $seq, 'snapshot_at' => now(),
                'counter_user_id' => $user['id'], 'counter_name' => $user['name'], 'extra_scans' => [],
                'idempotency_key' => (string) Str::uuid(),
            ]);
            foreach ($stock['data'] as $row) {
                if ($scope === 'phones' && $row['count_by'] !== 'unit') {
                    continue;
                }
                $this->snapshotRow($session, $row, (int) $row['system_qty'], $unitsByVariant[$row['variant_id']] ?? collect());
            }
            AuditLog::record('round.started', ['scope' => $scope, 'items' => $session->snapshots()->count(), 'seq' => $seq], $session);

            return $session;
        });
    }

    /**
     * A barcode / SKU / IMEI from the scanner or the keyboard.
     *
     * @return array{ok: bool, kind: string, message: string, name?: string, counted?: int}
     */
    public function scan(ShopApi $api, AuditSession $session, string $raw): array
    {
        $value = self::normalize($raw);
        if ($value === '') {
            return ['ok' => false, 'kind' => 'empty', 'message' => 'ยังไม่ได้สแกนอะไร'];
        }
        $snapshots = $session->snapshots()->get();

        // 1) one of the phones the shop expects here
        foreach ($snapshots as $snap) {
            foreach ($snap->units ?? [] as $unit) {
                if (in_array($value, $unit['values'], true)) {
                    return $this->countUnit($api, $session, $snap, $unit['values'][0]);
                }
            }
        }
        // 2) a product already in the round, by barcode or SKU
        $snap = $snapshots->first(fn ($s) => in_array($value, array_map([self::class, 'normalize'], $s->barcodes), true)
            || self::normalize($s->sku) === $value);
        // 3) a product of the shop that had no stock here at the start
        if ($snap === null && $session->scope === 'full') {
            $snap = $this->productFromShop($api, $session, $raw);
        }
        if ($snap !== null) {
            if ($snap->isUnit()) {
                return ['ok' => false, 'kind' => 'need_imei', 'name' => $snap->name,
                    'message' => $snap->name.' นับเป็นรายเครื่อง ให้สแกน IMEI หรือเลขเครื่องแทน'];
            }

            return $this->addQty($api, $session, $snap, 1);
        }

        // 4) anything else is written down for a person to check, never added to stock
        $note = 'ไม่พบในระบบร้าน';
        try {
            $unit = $api->get('/audit/units/'.rawurlencode($value), ['warehouse_id' => $session->main_warehouse_id])['data'];
            $note = $unit['in_this_warehouse'] ? 'เครื่องนี้รับเข้าหลังเริ่มนับ' : 'เครื่องนี้ในระบบไม่ได้อยู่สาขานี้ (สถานะ '.$unit['status'].')';
        } catch (ShopApiException $e) {
            if ($e->status !== 404) {
                throw $e;
            }
        }
        $shown = strtoupper(trim($raw));
        $extra = collect($session->extra_scans ?? []);
        if (! $extra->contains('value', $shown)) {
            $session->update(['extra_scans' => $extra->push(['value' => $shown, 'note' => $note, 'at' => now()->toIso8601String()])->values()->all()]);
        }
        AuditLog::record('scan.extra', ['value' => $shown, 'note' => $note], $session);

        return ['ok' => false, 'kind' => 'extra', 'message' => "{$shown}: {$note} (จดไว้ให้ตรวจสอบ)"];
    }

    /** Typed quantity for one product (replaces what was scanned). */
    public function setQty(ShopApi $api, AuditSession $session, string $variantId, int $qty): array
    {
        $snap = $session->snapshots()->where('main_variant_id', $variantId)->firstOrFail();
        abort_if($snap->isUnit(), 422, 'สินค้านี้นับเป็นรายเครื่อง');

        return $this->addQty($api, $session, $snap, $qty, true);
    }

    public function removeUnit(AuditSession $session, string $variantId, string $value): void
    {
        $item = $session->items()->where('main_variant_id', $variantId)->firstOrFail();
        $item->update(['scanned' => array_values(array_diff($item->scanned ?? [], [$value])),
            'counted_qty' => max(0, $item->counted_qty - 1)]);
        AuditLog::record('unit.removed', ['variant' => $variantId, 'value' => $value], $session);
    }

    public function removeExtra(AuditSession $session, string $value): void
    {
        $session->update(['extra_scans' => collect($session->extra_scans ?? [])->reject(fn ($e) => $e['value'] === $value)->values()->all()]);
    }

    /**
     * Compare every product with the shop's ledger at the moment it was counted (for the results screen).
     *
     * @return array{rows: list<array>, extra: list<array>, summary: array<string, int|float>}
     */
    public function compare(ShopApi $api, AuditSession $session): array
    {
        $moves = $this->movementsSince($api, $session);
        $items = $session->items()->get()->keyBy('main_variant_id');
        $rows = [];
        foreach ($session->snapshots()->orderBy('name')->get() as $snap) {
            /** @var AuditSessionItem|null $item */
            $item = $items[$snap->main_variant_id] ?? null;
            $counted = $item !== null && ! $item->needs_recount;
            $atCount = $snap->system_qty + collect($moves)->where('variant_id', $snap->main_variant_id)
                ->filter(fn ($m) => $counted && $m['seq'] <= $item->seq_at_count)->sum('quantity');
            $row = ['variant_id' => $snap->main_variant_id, 'sku' => $snap->sku, 'name' => $snap->name, 'unit' => $snap->isUnit(),
                'counted' => $counted ? $item->counted_qty : null, 'system' => $counted ? (int) $atCount : $snap->system_qty,
                'round' => $item?->round ?? 1, 'missing' => [], 'needs_recount' => (bool) $item?->needs_recount];
            if ($snap->isUnit() && $counted) {
                $gone = collect($moves)->filter(fn ($m) => $m['quantity'] < 0 && $m['seq'] <= $item->seq_at_count)->pluck('imei_record_id')->all();
                foreach ($snap->units ?? [] as $unit) {
                    if (! in_array($unit['id'], $gone, true) && array_intersect($unit['values'], $item->scanned ?? []) === []) {
                        $row['missing'][] = $unit['values'][0];
                    }
                }
            }
            $row['diff'] = $counted ? $row['counted'] - $row['system'] : null;
            $row['status'] = ! $counted ? ($snap->system_qty === 0 ? 'zero' : 'not_counted')
                : ($row['diff'] === 0 && $row['missing'] === [] ? 'match' : ($row['diff'] < 0 || $row['missing'] ? 'short' : 'over'));
            $rows[] = $row;
        }
        $rows = collect($rows)->reject(fn ($r) => $r['status'] === 'zero')->sortBy(fn ($r) => [
            ['short' => 0, 'over' => 1, 'not_counted' => 2, 'match' => 3][$r['status']], $r['name']])->values()->all();

        return ['rows' => $rows, 'extra' => $session->extra_scans ?? [], 'summary' => [
            'match' => collect($rows)->where('status', 'match')->count(),
            'short' => collect($rows)->where('status', 'short')->count(),
            'over' => collect($rows)->where('status', 'over')->count(),
            'not_counted' => collect($rows)->where('status', 'not_counted')->count(),
            'missing_units' => collect($rows)->sum(fn ($r) => count($r['missing'])),
            'moves_during_count' => count($moves),
        ]];
    }

    /** @param list<string> $variantIds */
    public function markRecount(AuditSession $session, array $variantIds, string $by): void
    {
        $session->items()->whereIn('main_variant_id', $variantIds)->update(['needs_recount' => true]);
        AuditApproval::query()->create(['audit_session_id' => $session->id, 'action' => 'recount', 'by_name' => $by,
            'note' => 'นับซ้ำ '.count($variantIds).' รายการ', 'created_at' => now()]);
        AuditLog::record('round.recount', ['variants' => $variantIds], $session);
    }

    /** Send to the shop. Safe to press twice: same Idempotency-Key and the same audit_ref. */
    public function submit(ShopApi $api, AuditSession $session, string $by, ?string $notes): array
    {
        $items = $session->items()->where('needs_recount', false)->get();
        $snaps = $session->snapshots()->get()->keyBy('main_variant_id');
        if ($items->isEmpty()) {
            throw new ShopApiException('ยังไม่ได้นับสินค้าเลย');
        }
        $payload = [
            'audit_ref' => $session->audit_no, 'warehouse_id' => $session->main_warehouse_id,
            'snapshot_seq' => $session->snapshot_seq, 'scope' => $session->scope, 'notes' => $notes,
            'lines' => $items->map(fn (AuditSessionItem $i) => array_filter([
                'variant_id' => $i->main_variant_id, 'seq_at_count' => $i->seq_at_count,
                'counted_qty' => $snaps[$i->main_variant_id]->isUnit() ? null : $i->counted_qty,
                'scanned' => $snaps[$i->main_variant_id]->isUnit() ? array_values($i->scanned ?? []) : null,
            ], fn ($v) => $v !== null))->values()->all(),
            'extra_scans' => collect($session->extra_scans ?? [])->pluck('value')->values()->all(),
        ];
        $res = $api->submit($payload, $session->idempotency_key)['data'];
        $this->applyResult($session, $res);
        $session->update(['submitted_at' => now()]);
        AuditApproval::query()->create(['audit_session_id' => $session->id, 'action' => 'submit', 'by_name' => $by,
            'note' => $notes, 'main_response' => $res, 'created_at' => now()]);
        AuditLog::record('round.submitted', ['count_no' => $res['count_no'] ?? null, 'result' => $res['result'] ?? null], $session);

        return $res;
    }

    public function refresh(ShopApi $api, AuditSession $session, string $by): array
    {
        $res = $api->get('/audit/submissions/'.rawurlencode($session->audit_no))['data'];
        $before = $session->status;
        $this->applyResult($session, $res);
        if ($session->status !== $before) {
            AuditApproval::query()->create(['audit_session_id' => $session->id, 'action' => 'status', 'by_name' => $by,
                'note' => $session->statusLabel().($res['reject_reason'] ? ' · '.$res['reject_reason'] : ''), 'main_response' => $res, 'created_at' => now()]);
        }

        return $res;
    }

    public static function normalize(string $raw): string
    {
        return strtoupper((string) preg_replace('/[\s\-]+/', '', trim($raw)));
    }

    private function applyResult(AuditSession $session, array $res): void
    {
        $session->update([
            'status' => match ($res['result'] ?? null) {
                'approved' => 'approved', 'rejected' => 'rejected', 'matched' => 'matched', default => 'submitted',
            },
            'main_count_no' => $res['count_no'] ?? null, 'main_adjustment_no' => $res['adjustment_no'] ?? null, 'main_result' => $res,
        ]);
    }

    private function countUnit(ShopApi $api, AuditSession $session, AuditStockSnapshot $snap, string $value): array
    {
        $item = $this->item($session, $snap);
        $scanned = $item->exists ? ($item->scanned ?? []) : [];
        if (in_array($value, $scanned, true)) {
            return ['ok' => false, 'kind' => 'duplicate', 'name' => $snap->name, 'counted' => count($scanned), 'message' => 'เครื่องนี้สแกนไปแล้ว'];
        }
        $scanned[] = $value;
        $item->fill(['scanned' => $scanned, 'counted_qty' => count($scanned),
            'seq_at_count' => $api->currentSeq($session->main_warehouse_id, $snap->main_variant_id), 'counted_at' => now()])->save();

        return ['ok' => true, 'kind' => 'unit', 'variant_id' => $snap->main_variant_id, 'value' => $value, 'name' => $snap->name, 'counted' => count($scanned), 'message' => $snap->name.' · เครื่องที่ '.count($scanned)];
    }

    private function addQty(ShopApi $api, AuditSession $session, AuditStockSnapshot $snap, int $qty, bool $replace = false): array
    {
        $item = $this->item($session, $snap);
        $counted = $replace ? $qty : ($item->exists ? $item->counted_qty : 0) + $qty;
        $item->fill(['counted_qty' => $counted, 'seq_at_count' => $api->currentSeq($session->main_warehouse_id, $snap->main_variant_id),
            'counted_at' => now()])->save();

        return ['ok' => true, 'kind' => 'qty', 'variant_id' => $snap->main_variant_id, 'name' => $snap->name, 'counted' => $counted, 'message' => $snap->name.' · นับได้ '.$counted];
    }

    /** The counted row for a product; a row marked "นับซ้ำ" starts again from zero as round 2. */
    private function item(AuditSession $session, AuditStockSnapshot $snap): AuditSessionItem
    {
        abort_unless($session->isCounting(), 422, 'รอบนี้ส่งไปแล้ว แก้ไม่ได้');
        $item = $session->items()->firstOrNew(['main_variant_id' => $snap->main_variant_id]);
        if ($item->exists && $item->needs_recount) {
            $item->fill(['counted_qty' => 0, 'scanned' => [], 'round' => 2, 'needs_recount' => false]);
        }

        return $item;
    }

    private function productFromShop(ShopApi $api, AuditSession $session, string $raw): ?AuditStockSnapshot
    {
        try {
            $product = $api->get('/audit/products/barcode/'.rawurlencode(trim($raw)))['data'];
        } catch (ShopApiException $e) {
            if ($e->status === 404) {
                return null;
            }

            throw $e;
        }
        $existing = $session->snapshots()->where('main_variant_id', $product['variant_id'])->first();
        if ($existing !== null) {
            return $existing;
        }
        $at = $api->get('/audit/stock', ['warehouse_id' => $session->main_warehouse_id, 'variant_ids' => [$product['variant_id']],
            'as_of_seq' => $session->snapshot_seq])['data'][0] ?? null;

        return $this->snapshotRow($session, $product, (int) ($at['system_qty'] ?? 0), collect(), true);
    }

    private function snapshotRow(AuditSession $session, array $row, int $qty, $units, bool $added = false): AuditStockSnapshot
    {
        return AuditStockSnapshot::query()->create([
            'audit_session_id' => $session->id, 'main_variant_id' => $row['variant_id'], 'sku' => $row['sku'],
            'name' => $row['name'], 'barcodes' => $row['barcodes'] ?? [], 'count_by' => $row['count_by'],
            'system_qty' => $qty, 'added_during_count' => $added,
            'units' => $row['count_by'] === 'unit' ? collect($units)->map(fn ($u) => ['id' => $u['imei_record_id'],
                'values' => collect($u['identifiers'])->pluck('value')->map(fn ($v) => self::normalize($v))->all()])->values()->all() : null,
        ]);
    }

    /** @return list<array{seq: int, variant_id: string, imei_record_id: ?string, quantity: int, type: string}> */
    private function movementsSince(ShopApi $api, AuditSession $session): array
    {
        $moves = [];
        $after = $session->snapshot_seq;
        do {
            $res = $api->get('/audit/movements', ['warehouse_id' => $session->main_warehouse_id, 'after_seq' => $after]);
            array_push($moves, ...$res['data']);
            $after = $res['next_after_seq'] ?? null;
        } while ($after !== null);

        return $moves;
    }

    private function nextNo(string $warehouseCode): string
    {
        $prefix = 'AUD-'.Str::upper(preg_replace('/[^A-Za-z0-9]/', '', $warehouseCode)).'-'.now()->format('ymd').'-';
        $n = AuditSession::query()->where('audit_no', 'like', $prefix.'%')->count() + 1;

        // the shop keeps audit_ref unique across all counters, so add a short random tail
        return $prefix.str_pad((string) $n, 2, '0', STR_PAD_LEFT).'-'.Str::upper(Str::random(4));
    }
}
