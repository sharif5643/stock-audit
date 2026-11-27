<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\AuditSession;
use App\Models\Shop;
use App\Support\RoundService;
use App\Support\ShopApi;
use App\Support\ShopApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RoundController extends Controller
{
    public function __construct(private RoundService $rounds) {}

    /** My rounds in the shop I am signed in to. */
    public function index(): View
    {
        return view('rounds.index', ['rounds' => AuditSession::query()->where('shop_id', session('main.shop_id'))
            ->where('counter_user_id', session('main.user.id'))->latest()->limit(50)->get()]);
    }

    public function create(): View
    {
        return view('rounds.create', ['branches' => ShopApi::current()->get('/audit/branches')['data']]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['warehouse_id' => ['required', 'uuid'], 'scope' => ['required', 'in:full,phones']]);
        $api = ShopApi::current();
        $branch = collect($api->get('/audit/branches')['data'])
            ->first(fn ($b) => collect($b['warehouses'])->contains('warehouse_id', $data['warehouse_id']));
        abort_if($branch === null, 403, 'ไม่มีสิทธิ์นับคลังนี้');
        $warehouse = collect($branch['warehouses'])->firstWhere('warehouse_id', $data['warehouse_id']);

        $session = $this->rounds->start($api, Shop::query()->findOrFail(session('main.shop_id')), session('main.user'),
            $branch, $warehouse, $data['scope']);

        return redirect()->route('rounds.count', $session)->with('ok', 'เริ่มรอบนับแล้ว ร้านขายต่อได้ตามปกติ');
    }

    /** Counting screen — the shop's numbers are never shown here (blind count). */
    public function count(AuditSession $round): View|RedirectResponse
    {
        $this->own($round);
        if (! $round->isCounting()) {
            return redirect()->route('rounds.show', $round);
        }
        $items = $round->items()->get()->keyBy('main_variant_id');
        $snaps = $round->snapshots()->orderBy('name')->get();

        return view('rounds.count', ['round' => $round, 'snaps' => $snaps, 'items' => $items,
            'recount' => $items->where('needs_recount', true)->count(),
            'todo' => $snaps->filter(fn ($s) => ($s->system_qty !== 0 || $s->added_during_count)
                && (! isset($items[$s->main_variant_id]) || $items[$s->main_variant_id]->needs_recount))->count()]);
    }

    public function scan(Request $request, AuditSession $round): JsonResponse
    {
        $this->own($round);
        $data = $request->validate(['code' => ['required', 'string', 'max:80']]);

        return response()->json($this->rounds->scan(ShopApi::current(), $round, $data['code']));
    }

    public function setQty(Request $request, AuditSession $round): RedirectResponse
    {
        $this->own($round);
        $data = $request->validate(['variant_id' => ['required', 'uuid'], 'qty' => ['required', 'integer', 'min:0', 'max:1000000']]);
        $res = $this->rounds->setQty(ShopApi::current(), $round, $data['variant_id'], (int) $data['qty']);

        return back()->with('ok', $res['message']);
    }

    public function removeUnit(Request $request, AuditSession $round): RedirectResponse
    {
        $this->own($round);
        abort_unless($round->isCounting(), 422);
        $data = $request->validate(['variant_id' => ['required', 'uuid'], 'value' => ['required', 'string', 'max:80']]);
        $this->rounds->removeUnit($round, $data['variant_id'], $data['value']);

        return back()->with('ok', 'เอาเครื่อง '.$data['value'].' ออกแล้ว');
    }

    public function removeExtra(Request $request, AuditSession $round): RedirectResponse
    {
        $this->own($round);
        abort_unless($round->isCounting(), 422);
        $this->rounds->removeExtra($round, (string) $request->validate(['value' => ['required', 'string', 'max:80']])['value']);

        return back();
    }

    /** Results: matched / short / over, against the shop's ledger at the moment each item was counted. */
    public function show(AuditSession $round): View
    {
        $this->own($round);

        return view('rounds.show', ['round' => $round, 'cmp' => $this->rounds->compare(ShopApi::current(), $round)]);
    }

    public function recount(Request $request, AuditSession $round): RedirectResponse
    {
        $this->own($round);
        abort_unless($round->isCounting(), 422);
        $ids = $request->validate(['variant_ids' => ['required', 'array', 'min:1'], 'variant_ids.*' => ['uuid']])['variant_ids'];
        $this->rounds->markRecount($round, $ids, session('main.user.name'));

        return redirect()->route('rounds.count', $round)->with('ok', 'นับซ้ำ '.count($ids).' รายการ: นับใหม่ตั้งแต่ศูนย์');
    }

    public function submit(Request $request, AuditSession $round): RedirectResponse
    {
        $this->own($round);
        abort_unless($round->isCounting() || $round->status === 'submitted', 422);
        $notes = $request->validate(['notes' => ['nullable', 'string', 'max:300']])['notes'] ?? null;
        try {
            $res = $this->rounds->submit(ShopApi::current(), $round, session('main.user.name'), $notes);
        } catch (ShopApiException $e) {
            if ($e->isAuth()) {
                throw $e;
            }

            return back()->with('error', 'ส่งไม่สำเร็จ: '.$e->getMessage());
        }

        return redirect()->route('rounds.show', $round)->with('ok', ($res['result'] ?? '') === 'matched'
            ? 'ส่งแล้ว ตรงทั้งหมด ไม่ต้องปรับยอด' : 'ส่งแล้ว รอเจ้าของร้านอนุมัติในระบบร้าน');
    }

    public function refresh(AuditSession $round): RedirectResponse
    {
        $this->own($round);
        abort_if($round->isCounting(), 422);
        $this->rounds->refresh(ShopApi::current(), $round, session('main.user.name'));

        return back()->with('ok', 'อัปเดตสถานะแล้ว: '.$round->statusLabel());
    }

    public function cancel(AuditSession $round): RedirectResponse
    {
        $this->own($round);
        abort_unless($round->isCounting(), 422, 'ส่งไปแล้ว ยกเลิกไม่ได้');
        $round->update(['status' => 'cancelled']);
        AuditLog::record('round.cancelled', [], $round);

        return redirect()->route('rounds.index')->with('ok', 'ยกเลิกรอบ '.$round->audit_no.' แล้ว');
    }

    /** Printable report (the phone's "พิมพ์ / บันทึกเป็น PDF"). */
    public function report(AuditSession $round): View
    {
        $this->own($round);

        return view('rounds.report', ['round' => $round, 'cmp' => $this->rounds->compare(ShopApi::current(), $round)]);
    }

    /** A round belongs to the counter who started it, in that shop. */
    private function own(AuditSession $round): void
    {
        abort_unless($round->shop_id === session('main.shop_id') && $round->counter_user_id === session('main.user.id'), 404);
    }
}
