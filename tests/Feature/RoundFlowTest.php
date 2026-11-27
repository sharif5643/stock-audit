<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\AuditSession;
use App\Models\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The counting app against a FAKE shop system (Http::fake) — no real shop data. The real shop API is
 * tested in the shop's own repo (StockAuditApiTest / StockAuditSubmissionTest).
 */
class RoundFlowTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://shop.test/api/v1';

    private const W = '01a00000-0000-7000-8000-0000000000a1';

    private const FILM = '01a00000-0000-7000-8000-0000000000b1';

    private const PHONE = '01a00000-0000-7000-8000-0000000000c1';

    private Shop $shop;

    /** ledger position the fake shop answers with; a "sale" during the count moves it on */
    private int $seq = 100;

    private array $moves = [];

    private array $submitted = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = Shop::query()->create(['name' => 'ร้านทดสอบ', 'api_base_url' => 'https://shop.test']);
        Http::preventStrayRequests();
        Http::fake(function (Request $r) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
            $auth = $r->header('Authorization')[0] ?? '';

            if ($path === '/api/v1/auth/token') {
                return $r['password'] === 'password'
                    ? Http::response(['token' => '1|secret', 'expires_at' => now()->addHours(12)->toIso8601String(), 'abilities' => ['audit'],
                        'user' => ['id' => '01a00000-0000-7000-8000-0000000000d1', 'username' => 'sha', 'name' => 'SHa']], 201)
                    : Http::response(['message' => 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง'], 422);
            }
            if ($auth !== 'Bearer 1|secret') {
                return Http::response(['message' => 'Unauthenticated.'], 401);
            }

            return match ($path) {
                '/api/v1/audit/branches' => Http::response(['data' => [['location_id' => '01a00000-0000-7000-8000-0000000000e1', 'code' => 'B01',
                    'name' => 'สาขา 1', 'type' => 'branch', 'warehouses' => [['warehouse_id' => self::W, 'code' => 'B01-MAIN', 'name' => 'คลังหลัก', 'type' => 'branch']]]]]),
                '/api/v1/audit/stock' => Http::response(['warehouse_id' => self::W, 'as_of_seq' => (int) ($q['as_of_seq'] ?? $this->seq), 'page' => 1, 'next_page' => null,
                    'data' => isset($q['variant_ids']) ? [] : [
                        ['variant_id' => self::FILM, 'product_id' => 'p1', 'sku' => 'FILM-15', 'name' => 'ฟิล์ม iPhone 15', 'category' => null, 'unit' => 'แผ่น', 'count_by' => 'quantity', 'barcodes' => ['8850000000017'], 'system_qty' => 25, 'qty_held_now' => 0],
                        ['variant_id' => self::PHONE, 'product_id' => 'p2', 'sku' => 'IP15', 'name' => 'iPhone 15', 'category' => null, 'unit' => 'เครื่อง', 'count_by' => 'unit', 'barcodes' => [], 'system_qty' => 2, 'qty_held_now' => 0],
                    ]]),
                '/api/v1/audit/stock/units' => Http::response(['warehouse_id' => self::W, 'as_of_seq' => 100, 'page' => 1, 'next_page' => null, 'data' => [
                    ['imei_record_id' => 'u1', 'variant_id' => self::PHONE, 'status_now' => 'in_stock', 'identifiers' => [['type' => 'imei', 'value' => '490154203237518']]],
                    ['imei_record_id' => 'u2', 'variant_id' => self::PHONE, 'status_now' => 'in_stock', 'identifiers' => [['type' => 'imei', 'value' => '352099001761481']]],
                ]]),
                '/api/v1/audit/movements' => Http::response(['warehouse_id' => self::W, 'upto_seq' => $this->seq, 'next_after_seq' => null, 'data' => $this->moves]),
                '/api/v1/audit/submissions' => $this->fakeSubmit($r),
                '/api/v1/audit/logout' => Http::response(['message' => 'ok']),
                default => str_starts_with($path, '/api/v1/audit/submissions/')
                    ? Http::response(['data' => ['result' => 'approved', 'count_no' => 'CNT-1', 'adjustment_no' => 'ADJ-1', 'reject_reason' => null]])
                    : Http::response(['message' => 'ไม่พบ'], 404),
            };
        });
    }

    private function fakeSubmit(Request $r)
    {
        $this->submitted[] = ['body' => $r->data(), 'key' => $r->header('Idempotency-Key')[0] ?? null];

        return Http::response(['data' => ['result' => 'waiting_approval', 'count_no' => 'CNT-1', 'adjustment_no' => 'ADJ-1', 'reject_reason' => null]], 201);
    }

    private function signIn(): void
    {
        $this->post('/login', ['shop_id' => $this->shop->id, 'username' => 'sha', 'password' => 'password'])->assertRedirect('/');
    }

    private function scan(AuditSession $round, string $code): array
    {
        return $this->postJson("/rounds/{$round->id}/scan", ['code' => $code])->assertOk()->json();
    }

    public function test_sign_in_uses_the_shop_account_and_keeps_the_token_out_of_the_page(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->post('/login', ['shop_id' => $this->shop->id, 'username' => 'sha', 'password' => 'wrong'])
            ->assertSessionHas('error', 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง');
        $this->signIn();
        $this->get('/')->assertOk()->assertSee('SHa')->assertDontSee('1|secret');
        Http::assertSent(fn (Request $r) => $r->url() === self::API.'/auth/token' && $r['purpose'] === 'audit');

        $this->post('/logout')->assertRedirect('/login');
        Http::assertSent(fn (Request $r) => $r->url() === self::API.'/audit/logout');
        $this->get('/')->assertRedirect('/login');
    }

    public function test_full_round_blind_count_sale_during_count_recount_and_submit(): void
    {
        $this->signIn();
        $this->post('/rounds', ['warehouse_id' => self::W, 'scope' => 'full'])->assertRedirect();
        $round = AuditSession::query()->firstOrFail();
        $this->assertSame(100, $round->snapshot_seq);
        $this->assertSame(2, $round->snapshots()->count());

        $this->get("/rounds/{$round->id}/count")->assertOk()->assertSee('ฟิล์ม iPhone 15')
            ->assertDontSee('>25<', false);                                               // blind: no system qty on the counting screen

        $this->assertSame(1, $this->scan($round, '8850000000017')['counted']);           // barcode +1
        $this->assertSame(2, $this->scan($round, 'film-15')['counted']);                 // SKU, any case
        $this->assertSame('need_imei', $this->scan($round, 'IP15')['kind']);             // phones are counted by IMEI
        $this->assertSame(1, $this->scan($round, '4901-5420-3237-518')['counted']);      // dashes ignored
        $this->assertSame('duplicate', $this->scan($round, '490154203237518')['kind']);
        $this->assertSame('extra', $this->scan($round, '999')['kind']);                  // unknown: noted, never counted
        $this->assertSame([['value' => '999', 'note' => 'ไม่พบในระบบร้าน']], array_map(fn ($e) => array_intersect_key($e, ['value' => 1, 'note' => 1]), $round->refresh()->extra_scans));

        // typed quantity at seq 100, then the shop sells 2 films (seq 101) — counted 22 before the sale vs 25
        $this->post("/rounds/{$round->id}/qty", ['variant_id' => self::FILM, 'qty' => 22])->assertRedirect();
        $this->seq = 101;
        $this->moves = [['seq' => 101, 'type' => 'sale', 'label' => 'ขาย', 'variant_id' => self::FILM, 'imei_record_id' => null, 'quantity' => -2,
            'reference_type' => null, 'reference_id' => null, 'reason' => null, 'occurred_at' => now()->toIso8601String()]];

        $res = $this->get("/rounds/{$round->id}")->assertOk();
        $res->assertSee('ระบบตอนนับ 25 · นับได้ 22')->assertSee('ไม่พบเครื่อง 352099001761481')->assertSee('ระหว่างนับมีการขาย');

        // recount the film after the sale: 23 on the shelf = system 23 at that moment → matches
        $this->post("/rounds/{$round->id}/recount", ['variant_ids' => [self::FILM]])->assertRedirect("/rounds/{$round->id}/count");
        $this->assertSame(1, $this->scan($round, '8850000000017')['counted']);           // starts again from zero
        $this->post("/rounds/{$round->id}/qty", ['variant_id' => self::FILM, 'qty' => 23]);
        $this->get("/rounds/{$round->id}")->assertDontSee('ระบบตอนนับ 25');

        $this->post("/rounds/{$round->id}/submit", ['notes' => 'ทดสอบ'])->assertRedirect("/rounds/{$round->id}");
        $sent = $this->submitted[0];
        $this->assertSame($round->idempotency_key, $sent['key']);
        $this->assertSame($round->audit_no, $sent['body']['audit_ref']);
        $this->assertSame(100, $sent['body']['snapshot_seq']);
        $lines = collect($sent['body']['lines'])->keyBy('variant_id');
        $this->assertSame(['variant_id' => self::FILM, 'seq_at_count' => 101, 'counted_qty' => 23], $lines[self::FILM]);
        $this->assertSame(['490154203237518'], $lines[self::PHONE]['scanned']);
        $this->assertSame(['999'], $sent['body']['extra_scans']);
        $this->assertSame('submitted', $round->refresh()->status);

        $this->postJson("/rounds/{$round->id}/scan", ['code' => '8850000000017'])->assertStatus(422);   // locked after sending
        $this->post("/rounds/{$round->id}/refresh")->assertRedirect();
        $this->assertSame('approved', $round->refresh()->status);
        $this->get("/rounds/{$round->id}/report")->assertOk()->assertSee('รายงานการตรวจนับสต็อก')->assertSee('CNT-1')->assertSee('2569');
        $this->assertTrue(AuditLog::query()->where('event', 'round.submitted')->exists());
    }

    public function test_a_round_belongs_to_its_counter_and_an_expired_sign_in_goes_back_to_login(): void
    {
        $this->signIn();
        $this->post('/rounds', ['warehouse_id' => self::W, 'scope' => 'phones']);
        $round = AuditSession::query()->firstOrFail();
        $this->assertSame(1, $round->snapshots()->count());                               // phones only

        $round->update(['counter_user_id' => '01a00000-0000-7000-8000-0000000000f1']);
        $this->get("/rounds/{$round->id}")->assertNotFound();
        $this->post('/rounds', ['warehouse_id' => '01a00000-0000-7000-8000-0000000000f2', 'scope' => 'full'])->assertForbidden();

        session()->put('main.token', '1|expired');
        $this->get('/rounds/new')->assertRedirect('/login');
    }
}
