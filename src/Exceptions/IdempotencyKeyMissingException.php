<?php

declare(strict_types=1);

namespace Moe\Idempotency\Exceptions;

use RuntimeException;

/**
 * Dilempar ketika permintaan yang dilindungi tidak menyertakan header kunci
 * padahal mode `required` aktif.
 */
class IdempotencyKeyMissingException extends RuntimeException
{
    public function __construct(string $header)
    {
        parent::__construct(
            sprintf('Header [%s] wajib diisi untuk permintaan ini.', $header)
        );
    }

    /**
     * Render sebagai JSON 400 untuk klien API. Tanpa ini, Laravel menganggapnya
     * error server (500) yang menyesatkan.
     */
    public function render($request): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
        ], 400);
    }
}
