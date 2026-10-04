<?php

declare(strict_types=1);

namespace Moe\Idempotency\Facades;

use Illuminate\Support\Facades\Facade;
use Moe\Idempotency\Services\IdempotencyManager;

/**
 * @method static array{state: 'new'|'completed'|'in_progress', record: \Moe\Idempotency\Models\IdempotencyKey|null} begin()
 * @method static array{state: 'new'|'completed'|'in_progress', record: \Moe\Idempotency\Models\IdempotencyKey|null} beginWithKey(string $key)
 * @method static void complete(\Moe\Idempotency\Models\IdempotencyKey $record, int $status, string $body, array $headers = [])
 * @method static void release(\Moe\Idempotency\Models\IdempotencyKey|null $record)
 * @method static \Illuminate\Http\Response replayResponse(\Moe\Idempotency\Models\IdempotencyKey $record)
 * @method static string|null key()
 * @method static string header()
 * @method static string scope()
 * @method static bool appliesToMethod(string|null $method = null)
 * @method static string hashKey(string $key, string $scope)
 * @method static string requestHash()
 *
 * @see \Moe\Idempotency\Services\IdempotencyManager
 */
class Idempotency extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return IdempotencyManager::class;
    }
}
