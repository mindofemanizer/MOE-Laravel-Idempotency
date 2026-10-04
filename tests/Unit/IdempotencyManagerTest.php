<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Moe\Idempotency\Facades\Idempotency;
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

it('hashKey konsisten & berbeda antar cakupan', function () {
    $a = Idempotency::hashKey('kunci', 'user:1');
    $b = Idempotency::hashKey('kunci', 'user:1');
    $c = Idempotency::hashKey('kunci', 'user:2');

    expect($a)->toBe($b)
        ->and($a)->not->toBe($c)
        ->and(strlen($a))->toBe(64);
});

it('appliesToMethod hanya melindungi metode tidak aman', function () {
    expect(Idempotency::appliesToMethod('POST'))->toBeTrue()
        ->and(Idempotency::appliesToMethod('put'))->toBeTrue()
        ->and(Idempotency::appliesToMethod('GET'))->toBeFalse();
});

it('begin membuat catatan processing untuk kunci baru', function () {
    $state = Idempotency::beginWithKey('manual-1');

    expect($state['state'])->toBe('new')
        ->and($state['record'])->not->toBeNull()
        ->and($state['record']->status)->toBe('processing')
        ->and(IdempotencyKey::withoutGlobalScopes()->count())->toBe(1);
});

it('complete menyimpan respons lalu replay mengembalikannya', function () {
    $state = Idempotency::beginWithKey('manual-2');
    Idempotency::complete($state['record'], 201, '{"ok":true}', ['Content-Type' => 'application/json']);

    $again = Idempotency::beginWithKey('manual-2');

    expect($again['state'])->toBe('completed');

    $replayed = Idempotency::replayResponse($again['record']);

    expect($replayed->getStatusCode())->toBe(201)
        ->and($replayed->getContent())->toBe('{"ok":true}');
});

it('complete menghapus catatan bila status tidak cacheable', function () {
    $state = Idempotency::beginWithKey('manual-3');
    Idempotency::complete($state['record'], 500, 'boom');

    expect(IdempotencyKey::withoutGlobalScopes()->count())->toBe(0);
});

it('complete menghapus catatan bila respons melebihi batas ukuran', function () {
    config()->set('moe-idempotency.max_response_bytes', 10);

    $state = Idempotency::beginWithKey('manual-4');
    Idempotency::complete($state['record'], 200, str_repeat('x', 50));

    expect(IdempotencyKey::withoutGlobalScopes()->count())->toBe(0);
});

it('release menghapus catatan sehingga kunci bisa dipakai lagi', function () {
    $state = Idempotency::beginWithKey('manual-5');
    Idempotency::release($state['record']);

    expect(IdempotencyKey::withoutGlobalScopes()->count())->toBe(0);
});

it('replayResponse menyertakan header asli dan menandai replay', function () {
    $state = Idempotency::beginWithKey('manual-6');
    Idempotency::complete($state['record'], 200, 'hi', ['X-Custom' => 'nilai']);

    $again = Idempotency::beginWithKey('manual-6');
    $replayed = Idempotency::replayResponse($again['record']);

    expect($replayed->headers->get('X-Idempotent-Replay'))->toBe('true')
        ->and($replayed->headers->get('X-Custom'))->toBe('nilai');
});

it('kunci berbeda-beda tidak bertabrakan', function () {
    Idempotency::beginWithKey('a');
    Idempotency::beginWithKey('b');

    expect(IdempotencyKey::withoutGlobalScopes()->count())->toBe(2);
});
