<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Moe\Idempotency\Models\IdempotencyKey;

beforeEach(function () {
    Schema::dropIfExists('idempotency_keys');

    Schema::create('idempotency_keys', function (Blueprint $table) {
        $table->id();
        $table->string('key_hash', 64)->unique();
        $table->string('key');
        $table->string('scope');
        $table->string('request_hash', 64)->nullable();
        $table->string('status')->default('processing');
        $table->unsignedSmallInteger('response_status')->nullable();
        $table->longText('response_body')->nullable();
        $table->json('response_headers')->nullable();
        $table->timestamp('expires_at')->nullable();
        $table->timestamps();
        $table->index('expires_at');
    });
});

/*
|--------------------------------------------------------------------------
| Perilaku dasar
|--------------------------------------------------------------------------
*/

it('menjalankan permintaan pertama secara normal', function () {
    $response = $this->withHeader('Idempotency-Key', 'kunci-1')
        ->postJson('/orders');

    $response->assertStatus(201)
        ->assertJson(['id' => 'order-1', 'created' => true])
        ->assertHeader('Idempotency-Key', 'kunci-1');

    expect(IdempotencyKey::withoutGlobalScopes()->count())->toBe(1);
});

it('memutar ulang respons tersimpan untuk kunci yang sama (tidak memproses ulang)', function () {
    $first = $this->withHeader('Idempotency-Key', 'kunci-2')->postJson('/orders');
    $second = $this->withHeader('Idempotency-Key', 'kunci-2')->postJson('/orders');

    $first->assertStatus(201);
    $second->assertStatus(201)
        ->assertJson(['id' => 'order-1', 'created' => true])
        ->assertHeader('X-Idempotent-Replay', 'true');

    // Hanya satu catatan -> tidak ada pemrosesan ganda.
    expect(IdempotencyKey::withoutGlobalScopes()->count())->toBe(1);
});

it('tanpa header pada middleware opsional: diteruskan tanpa mencatat', function () {
    $response = $this->postJson('/orders');

    $response->assertStatus(201);

    expect(IdempotencyKey::withoutGlobalScopes()->count())->toBe(0);
});

/*
|--------------------------------------------------------------------------
| Mode wajib
|--------------------------------------------------------------------------
*/

it('mode required menolak permintaan tanpa header (400)', function () {
    $response = $this->postJson('/payments');

    $response->assertStatus(400)
        ->assertJsonStructure(['message']);

    expect(IdempotencyKey::withoutGlobalScopes()->count())->toBe(0);
});

it('mode required meloloskan permintaan yang menyertakan header', function () {
    $response = $this->withHeader('Idempotency-Key', 'bayar-1')->postJson('/payments');

    $response->assertStatus(200)->assertJson(['status' => 'ok']);
});

/*
|--------------------------------------------------------------------------
| Konflik & kesalahan
|--------------------------------------------------------------------------
*/

it('kunci sama dengan payload berbeda menghasilkan 409', function () {
    $this->withHeader('Idempotency-Key', 'kunci-3')
        ->postJson('/orders', ['item' => 'A'])
        ->assertStatus(201);

    $this->withHeader('Idempotency-Key', 'kunci-3')
        ->postJson('/orders', ['item' => 'B'])
        ->assertStatus(409)
        ->assertJsonStructure(['message', 'idempotency_key']);
});

it('mengubah status respons ke sukses memungkinkan pemutaran ulang', function () {
    // Respons non-cacheable (500) -> kunci dilepas, klien boleh mencoba lagi.
    $this->withHeader('Idempotency-Key', 'kunci-4')->postJson('/boom');

    expect(IdempotencyKey::withoutGlobalScopes()->count())->toBe(0);
});

/*
|--------------------------------------------------------------------------
| Cakupan & isolasi
|--------------------------------------------------------------------------
*/

it('request_hash mengabaikan header sehingga kunci sama tetap cocok', function () {
    $this->withHeaders(['Idempotency-Key' => 'kunci-5', 'X-Trace' => 'aaa'])
        ->postJson('/orders')->assertStatus(201);

    $this->withHeaders(['Idempotency-Key' => 'kunci-5', 'X-Trace' => 'bbb'])
        ->postJson('/orders')
        ->assertStatus(201)
        ->assertHeader('X-Idempotent-Replay', 'true');
});

it('kunci berbeda tidak saling mengganggu', function () {
    $this->withHeader('Idempotency-Key', 'kunci-6a')->postJson('/orders')->assertStatus(201);
    $this->withHeader('Idempotency-Key', 'kunci-6b')->postJson('/orders')->assertStatus(201);

    expect(IdempotencyKey::withoutGlobalScopes()->count())->toBe(2);
});

it('kunci yang sama pada path berbeda tetap dicatat terpisah', function () {
    $this->withHeader('Idempotency-Key', 'sama')->postJson('/orders')->assertStatus(201);
    $this->withHeader('Idempotency-Key', 'sama')->postJson('/boom');

    // /orders selesai & tercatat; /boom dilepas.
    expect(IdempotencyKey::withoutGlobalScopes()->count())->toBe(1);
});
