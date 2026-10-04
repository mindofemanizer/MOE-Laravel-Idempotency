<?php

declare(strict_types=1);

namespace Moe\Idempotency\Services;

use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Moe\Idempotency\Exceptions\IdempotencyKeyConflictException;
use Moe\Idempotency\Models\IdempotencyKey as IdempotencyKeyModel;

/**
 * Jantung paket: menyimpan & memutar ulang respons untuk kunci idempotency.
 *
 * Alur aman untuk permintaan berulang:
 * 1. `begin()` — kunci baru -> catat 'processing' (pemrosesan pertama).
 *    Bila kunci sudah 'completed' -> kembalikan respons tersimpan (putar ulang).
 *    Bila sudah ada & masih 'processing' -> sinyal agar pemanggil membalas 409.
 *    Bila payload berbeda dari yang tersimpan -> lempar konflik.
 * 2. `complete()` — simpan status & isi respons agar bisa diputar ulang.
 * 3. `release()` — hapus kunci bila pemrosesan gagal, supaya klien boleh ulang.
 *
 * Pemakaian bersamaan dijaga oleh UNIQUE pada `key_hash`: dua permintaan paralel
 * dengan kunci sama, hanya satu yang berhasil menyisipkan; yang lain mendapat
 * QueryException dan diperlakukan sebagai 'sedang diproses'.
 */
class IdempotencyManager
{
    public function __construct(
        private readonly Request $request,
    ) {
    }

    /** Nama header kunci. */
    public function header(): string
    {
        return (string) config('moe-idempotency.header', 'Idempotency-Key');
    }

    /** Ambil nilai kunci dari permintaan (null bila tidak ada). */
    public function key(): ?string
    {
        $header = $this->header();
        $value = $this->request->header($header);

        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        return trim((string) $value);
    }

    /** Apakah metode HTTP ini dilindungi? */
    public function appliesToMethod(?string $method = null): bool
    {
        $method ??= $this->request->getMethod();
        $methods = (array) config('moe-idempotency.methods', ['POST', 'PUT', 'PATCH', 'DELETE']);

        return in_array(strtoupper($method), array_map('strtoupper', $methods), true);
    }

    /**
     * Cakupan kunci saat ini, mis. "user:42" atau "tenant:7".
     */
    public function scope(): string
    {
        $scopeConfig = config('moe-idempotency.scope', 'user');
        $scopes = is_array($scopeConfig) ? $scopeConfig : [$scopeConfig];
        $user = $this->request->user();

        $parts = [];

        foreach ($scopes as $scope) {
            $parts[] = match ($scope) {
                'user' => 'user:'.($user?->getAuthIdentifier() ?? 'ip:'.$this->request->ip()),
                'tenant' => 'tenant:'.($user?->tenant_id ?? 'none'),
                'ip' => 'ip:'.$this->request->ip(),
                'global' => 'global',
                default => (string) $scope,
            };
        }

        return implode('|', $parts);
    }

    /**
     * Sidik jari isi permintaan, untuk mendeteksi pemakaian ulang kunci dengan
     * payload berbeda. Tidak menyertakan header agar tidak sensitif terhadap
     * urutan/pengirim.
     */
    public function requestHash(): string
    {
        return hash('sha256', implode('|', [
            $this->request->getMethod(),
            $this->request->path(),
            (string) $this->request->getContent(),
        ]));
    }

    public function hashKey(string $key, string $scope): string
    {
        return hash('sha256', $scope.'|'.$key);
    }

    /**
     * Mulai pemrosesan.
     *
     * @return array{state: 'new'|'completed'|'in_progress', record: IdempotencyKeyModel|null}
     */
    private function beginWithRequest(string $key): array
    {
        $scope = $this->scope();
        $keyHash = $this->hashKey($key, $scope);
        $requestHash = $this->requestHash();

        $existing = $this->findActive($keyHash);

        if ($existing !== null) {
            // Kunci dipakai ulang dengan payload yang berbeda -> konflik.
            if ($existing->request_hash !== null && $existing->request_hash !== $requestHash) {
                throw new IdempotencyKeyConflictException($key);
            }

            if ($existing->isCompleted()) {
                return ['state' => 'completed', 'record' => $existing];
            }

            // Masih diproses oleh permintaan lain.
            return ['state' => 'in_progress', 'record' => $existing];
        }

        $record = $this->createRecord($key, $keyHash, $scope, $requestHash);

        if ($record === null) {
            // Balapan: permintaan lain menyisipkan lebih dulu.
            return ['state' => 'in_progress', 'record' => $this->findActive($keyHash)];
        }

        return ['state' => 'new', 'record' => $record];
    }

    public function begin(): array
    {
        $key = $this->key();

        if ($key === null) {
            return ['state' => 'new', 'record' => null];
        }

        return $this->beginWithRequest($key);
    }

    /**
     * Mulai pemrosesan dengan kunci eksplisit (untuk pemakaian manual, tanpa
     * middleware/header).
     */
    public function beginWithKey(string $key): array
    {
        return $this->beginWithRequest($key);
    }

    /** Catat respons agar dapat diputar ulang. */
    public function complete(
        IdempotencyKeyModel $record,
        int $status,
        string $body,
        array $headers = [],
    ): void {
        $cacheable = (array) config('moe-idempotency.cacheable_status', []);
        $maxBytes = (int) config('moe-idempotency.max_response_bytes', 262144);

        if (! in_array($status, $cacheable, true) || strlen($body) > $maxBytes) {
            // Tidak di-cache: hapus catatan supaya kunci bisa dipakai lagi
            // (mis. kegagalan server sementara yang boleh dicoba ulang).
            $record->delete();

            return;
        }

        $record->update([
            'status' => 'completed',
            'response_status' => $status,
            'response_body' => $body,
            'response_headers' => $this->filterHeaders($headers),
            'expires_at' => now()->addMinutes((int) config('moe-idempotency.ttl_minutes', 1440)),
        ]);
    }

    /** Lepaskan kunci (mis. saat pemrosesan gagal) agar klien boleh mencoba lagi. */
    public function release(?IdempotencyKeyModel $record): void
    {
        $record?->delete();
    }

    /**
     * Bangun respons putar-ulang dari catatan yang sudah selesai.
     */
    public function replayResponse(IdempotencyKeyModel $record): \Illuminate\Http\Response
    {
        $headers = (array) ($record->response_headers ?? []);
        // Tandai bahwa respons ini hasil pemutaran ulang, bukan pemrosesan baru.
        $headers['X-Idempotent-Replay'] = 'true';

        return response($record->response_body ?? '', $record->response_status ?? 200, $headers);
    }

    /** Cari catatan aktif (belum kedaluwarsa) berdasarkan sidik jari. */
    private function findActive(string $keyHash): ?IdempotencyKeyModel
    {
        return IdempotencyKeyModel::query()
            ->notExpired()
            ->where('key_hash', $keyHash)
            ->first();
    }

    private function createRecord(
        string $key,
        string $keyHash,
        string $scope,
        string $requestHash,
    ): ?IdempotencyKeyModel {
        try {
            return IdempotencyKeyModel::query()->create([
                'key_hash' => $keyHash,
                'key' => $key,
                'scope' => $scope,
                'request_hash' => $requestHash,
                'status' => 'processing',
                'expires_at' => null,
            ]);
        } catch (QueryException) {
            // UNIQUE bentrok: permintaan paralel dengan kunci sama.
            return null;
        }
    }

    /** Hanya simpan header yang aman & relevan untuk diputar ulang. */
    private function filterHeaders(array $headers): array
    {
        $skip = ['date', 'set-cookie', 'transfer-encoding', 'content-length', 'connection'];

        return array_filter(
            array_change_key_case($headers, CASE_LOWER),
            fn ($value, $name) => ! in_array(strtolower((string) $name), $skip, true) && $value !== null,
            ARRAY_FILTER_USE_BOTH
        );
    }
}
