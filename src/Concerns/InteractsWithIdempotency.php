<?php

declare(strict_types=1);

namespace Moe\Idempotency\Concerns;

use Moe\Idempotency\Exceptions\IdempotencyKeyConflictException;
use Moe\Idempotency\Facades\Idempotency;

/**
 * Helper untuk memakai idempotency secara manual di dalam kode (mis. di dalam
 * service atau job), tanpa harus memasang middleware pada route.
 *
 * Contoh:
 *
 *   $result = $this->idempotent($request->header('Idempotency-Key'), function () {
 *       return Order::create([...]);
 *   });
 */
trait InteractsWithIdempotency
{
    /**
     * Jalankan `$callback` paling banyak sekali untuk kunci tertentu.
     *
     * Bila kunci sudah pernah sukses, hasil tersimpan akan dikembalikan tanpa
     * menjalankan ulang callback. Bila kunci dipakai dengan argumen berbeda,
     * IdempotencyKeyConflictException dilempar.
     *
     * @template TValue
     * @param  callable(): TValue  $callback
     * @return TValue
     */
    protected function idempotent(string $key, callable $callback)
    {
        $manager = Idempotency::getFacadeRoot();
        $begin = $manager->beginWithKey($key);

        if ($begin['state'] === 'completed' && $begin['record'] !== null) {
            $record = $begin['record'];

            return $this->decodeStoredResult($record->response_body);
        }

        if ($begin['state'] === 'in_progress') {
            throw new IdempotencyKeyConflictException($key);
        }

        $record = $begin['record'];

        try {
            $result = $callback();
        } catch (\Throwable $e) {
            $manager->release($record);

            throw $e;
        }

        if ($record !== null) {
            $manager->complete($record, 200, $this->encodeStoredResult($result));
        }

        return $result;
    }

    /** Serialisasi hasil agar dapat disimpan & dipulihkan. */
    private function encodeStoredResult(mixed $result): string
    {
        return (string) json_encode(['value' => $result]);
    }

    private function decodeStoredResult(?string $body): mixed
    {
        if ($body === null || $body === '') {
            return null;
        }

        $decoded = json_decode($body, true);

        return $decoded['value'] ?? null;
    }
}
