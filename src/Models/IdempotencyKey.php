<?php

declare(strict_types=1);

namespace Moe\Idempotency\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Catatan satu kunci idempotency.
 *
 * @property int $id
 * @property string $key_hash
 * @property string|null $key
 * @property string|null $scope
 * @property string|null $request_hash
 * @property string $status
 * @property int|null $response_status
 * @property string|null $response_body
 * @property array|null $response_headers
 * @property \Illuminate\Support\Carbon|null $expires_at
 */
class IdempotencyKey extends Model
{
    protected $fillable = [
        'key_hash',
        'key',
        'scope',
        'request_hash',
        'status',
        'response_status',
        'response_body',
        'response_headers',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'response_headers' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    public function getTable(): string
    {
        return config('moe-idempotency.table', 'idempotency_keys');
    }

    /** Pilih koneksi dari config bila diatur. */
    public function getConnectionName(): ?string
    {
        return config('moe-idempotency.connection') ?: parent::getConnectionName();
    }

    public function scopeExpired(Builder $query): Builder
    {
        return $query->whereNotNull('expires_at')->where('expires_at', '<', now());
    }

    public function scopeNotExpired(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->whereNull('expires_at')->orWhere('expires_at', '>=', now());
        });
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isProcessing(): bool
    {
        return $this->status === 'processing';
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
