<?php

declare(strict_types=1);

namespace Moe\Idempotency;

use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Moe\Idempotency\Console\PruneIdempotencyKeysCommand;
use Moe\Idempotency\Http\Middleware\Idempotent;
use Moe\Idempotency\Services\IdempotencyManager;

class IdempotencyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/../config/moe-idempotency.php',
            'moe-idempotency'
        );

        // Sengaja TIDAK memakai singleton: manager memegang instance Request saat
        // ini, sehingga harus dibuat ulang per resolusi agar tidak menangkap
        // request pertama (masalah klasik pada long-running/queue & test).
        $this->app->bind(IdempotencyManager::class, function ($app) {
            return new IdempotencyManager($app['request']);
        });

        $this->app->alias(IdempotencyManager::class, 'moe.idempotency');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        $this->publishes([
            __DIR__ . '/../config/moe-idempotency.php' => config_path('moe-idempotency.php'),
        ], 'moe-idempotency-config');

        $this->publishes([
            __DIR__ . '/../database/migrations' => database_path('migrations'),
        ], 'moe-idempotency-migrations');

        /** @var Router $router */
        $router = $this->app['router'];
        $router->aliasMiddleware('idempotent', Idempotent::class);

        if ($this->app->runningInConsole()) {
            $this->commands([
                PruneIdempotencyKeysCommand::class,
            ]);
        }
    }
}
