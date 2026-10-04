<?php

declare(strict_types=1);

namespace Moe\Idempotency\Console;

use Illuminate\Console\Command;
use Moe\Idempotency\Models\IdempotencyKey;

class PruneIdempotencyKeysCommand extends Command
{
    protected $signature = 'moe:idempotency:prune {--hours= : Hapus kunci lebih tua dari N jam (default dari config)}';

    protected $description = 'Hapus catatan kunci idempotency yang sudah kedaluwarsa.';

    public function handle(): int
    {
        $hours = $this->option('hours');
        $ttlMinutes = $hours !== null
            ? ((int) $hours) * 60
            : (int) config('moe-idempotency.ttl_minutes', 1440);

        $cutoff = now()->subMinutes($ttlMinutes);

        $deleted = IdempotencyKey::query()
            ->withoutGlobalScopes()
            ->where('created_at', '<', $cutoff)
            ->delete();

        $this->info(sprintf('Dihapus %d catatan kunci idempotency (lebih tua dari %s).', $deleted, $cutoff->toDateTimeString()));

        return self::SUCCESS;
    }
}
