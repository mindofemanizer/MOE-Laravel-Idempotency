<?php

declare(strict_types=1);

namespace Moe\Idempotency\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Dilempar ketika kunci idempotency dipakai ulang dengan isi permintaan yang
 * berbeda. Ini menandakan kemungkinan bug klien atau penyalahgunaan.
 */
class IdempotencyKeyConflictException extends RuntimeException
{
    public function __construct(
        public readonly string $key,
        string $message = '',
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            $message !== '' ? $message : sprintf(
                'Kunci idempotency [%s] sudah dipakai untuk isi permintaan yang berbeda.',
                $key
            ),
            0,
            $previous
        );
    }

    /**
     * Render sebagai JSON 409 untuk klien API.
     */
    public function render($request): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'idempotency_key' => $this->key,
        ], 409);
    }
}
