<?php

namespace App\Support;

use App\Models\Shop;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Talks to a shop's system (/api/v1/...) with the counter's own audit token. The token only lives in the
 * encrypted server session — the phone never sees it, and there is no shared secret anywhere in this app.
 */
class ShopApi
{
    public function __construct(private Shop $shop, private ?string $token = null) {}

    public static function current(): self
    {
        $shop = Shop::query()->findOrFail(session('main.shop_id'));

        return new self($shop, session('main.token'));
    }

    /** @return array{token: string, expires_at: string, user: array{id: string, username: string, name: string}} */
    public function login(string $username, string $password, ?string $otp): array
    {
        $res = $this->http(false)->post('/auth/token', array_filter([
            'username' => $username, 'password' => $password, 'otp' => $otp,
            'device_name' => 'stock-audit', 'purpose' => 'audit',
        ], fn ($v) => $v !== null && $v !== ''));

        return $this->ok($res);
    }

    public function logout(): void
    {
        try {
            $this->http()->post('/audit/logout');
        } catch (ShopApiException) {
            // the token may already be expired; the session is cleared anyway
        }
    }

    public function get(string $path, array $query = []): array
    {
        return $this->ok($this->http()->get($path, $query));
    }

    /** Every page of a paged audit endpoint, all at the same as_of_seq. @return array{as_of_seq: int, data: list<array>} */
    public function all(string $path, array $query): array
    {
        $rows = [];
        $page = 1;
        $seq = $query['as_of_seq'] ?? null;
        do {
            $res = $this->get($path, $query + array_filter(['page' => $page, 'as_of_seq' => $seq]));
            $seq ??= $res['as_of_seq'];
            array_push($rows, ...$res['data']);
            $page = $res['next_page'] ?? null;
        } while ($page !== null);

        return ['as_of_seq' => (int) $seq, 'data' => $rows];
    }

    public function submit(array $payload, string $idempotencyKey): array
    {
        return $this->ok($this->http()->withHeaders(['Idempotency-Key' => $idempotencyKey])->post('/audit/submissions', $payload));
    }

    /** The shop's latest ledger position, taken when an item is counted. */
    public function currentSeq(string $warehouseId, string $variantId): int
    {
        return (int) $this->get('/audit/stock', ['warehouse_id' => $warehouseId, 'variant_ids' => [$variantId]])['as_of_seq'];
    }

    private function http(bool $withToken = true): PendingRequest
    {
        $req = Http::baseUrl($this->shop->api_base_url.'/api/v1')->acceptJson()->asJson()->timeout(30)->connectTimeout(10);

        return $withToken ? $req->withToken((string) $this->token) : $req;
    }

    private function ok(Response $res): array
    {
        if ($res->status() === 401) {
            throw new ShopApiException('หมดเวลาเข้าระบบ กรุณาเข้าสู่ระบบใหม่', 401);
        }
        if ($res->failed()) {
            $message = $res->json('message') ?: 'ระบบร้านตอบกลับผิดพลาด ('.$res->status().')';
            if ($errors = $res->json('errors')) {
                $message = collect($errors)->flatten()->first() ?? $message;
            }

            throw new ShopApiException($message, $res->status(), $res->json() ?? []);
        }

        return $res->json() ?? [];
    }
}
