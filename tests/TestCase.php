<?php

namespace Moe\Idempotency\Tests;

use Moe\Idempotency\IdempotencyServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            IdempotencyServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
    }

    protected function defineRoutes($router): void
    {
        // Rute contoh yang dipakai lintas test.
        $router->middleware('idempotent')->post('/orders', function () {
            return response()->json([
                'id' => 'order-1',
                'created' => true,
            ], 201);
        });

        $router->middleware('idempotent:required')->post('/payments', function () {
            return response()->json(['status' => 'ok'], 200);
        });

        $router->middleware('idempotent')->post('/boom', function () {
            throw new \RuntimeException('gagal');
        });
    }
}
