<?php

declare(strict_types=1);

namespace Moe\Idempotency\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Moe\Idempotency\Exceptions\IdempotencyKeyConflictException;
use Moe\Idempotency\Exceptions\IdempotencyKeyMissingException;
use Moe\Idempotency\Services\IdempotencyManager;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware idempotency.
 *
 * Pasang pada route yang tidak aman diulang (POST/PUT/PATCH/DELETE). Klien
 * mengirim header `Idempotency-Key`; permintaan berulang dengan kunci sama akan
 * menerima respons tersimpan tanpa diproses ulang.
 *
 * Pemakaian:
 *   Route::post('/orders', ...)->middleware('idempotent');
 *   Route::post('/sync', ...)->middleware('idempotent:required'); // wajib header
 */
class Idempotent
{
    public function __construct(
        private readonly IdempotencyManager $manager,
    ) {
    }

    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        // Hanya bertindak untuk metode yang dilindungi.
        if (! $this->manager->appliesToMethod()) {
            return $next($request);
        }

        $key = $this->manager->key();
        $required = $mode === 'required' || (bool) config('moe-idempotency.required', false);

        if ($key === null) {
            if ($required) {
                throw new IdempotencyKeyMissingException($this->manager->header());
            }

            // Tanpa kunci: teruskan tanpa jaminan idempotency.
            return $next($request);
        }

        try {
            $begin = $this->manager->begin();
        } catch (IdempotencyKeyConflictException $e) {
            return $this->conflict($e->getMessage(), $key);
        }

        // Sudah selesai sebelumnya -> putar ulang respons tersimpan.
        if ($begin['state'] === 'completed' && $begin['record'] !== null) {
            return $this->manager->replayResponse($begin['record']);
        }

        // Sedang diproses oleh permintaan lain.
        if ($begin['state'] === 'in_progress') {
            if ((bool) config('moe-idempotency.lock_in_progress', true)) {
                return $this->conflict(
                    'Permintaan dengan kunci ini sedang diproses.',
                    $key
                );
            }

            return $next($request);
        }

        $record = $begin['record'];

        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            // Pemrosesan gagal: lepaskan kunci agar klien boleh mencoba lagi.
            $this->manager->release($record);

            throw $e;
        }

        if ($record !== null) {
            $this->manager->complete(
                $record,
                $response->getStatusCode(),
                (string) $response->getContent(),
                $response->headers->all()
            );

            $response->headers->set('Idempotency-Key', $key);
        }

        return $response;
    }

    private function conflict(string $message, string $key): Response
    {
        return response()->json([
            'message' => $message,
            'idempotency_key' => $key,
        ], 409);
    }
}
