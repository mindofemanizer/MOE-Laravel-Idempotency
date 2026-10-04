<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $table = config('moe-idempotency.table', 'idempotency_keys');

        if (Schema::hasTable($table)) {
            return;
        }

        Schema::create($table, function (Blueprint $table) {
            $table->id();

            // Sidik jari kunci: scope + nilai kunci dari klien. Unik agar satu
            // kunci hanya boleh diproses sekali per cakupan.
            $table->string('key_hash', 64)->unique();

            // Nilai asli kunci (untuk diagnosa/debug; tidak diandalkan untuk unik).
            $table->string('key')->nullable();

            // Cakupan: mis. "user:42", "tenant:7", "ip:1.2.3.4", "global".
            $table->string('scope')->nullable();

            // Sidik jari isi permintaan; mendeteksi pemakaian ulang kunci yang
            // sama dengan payload berbeda (penyalahgunaan).
            $table->string('request_hash', 64)->nullable();

            // Status pemrosesan: 'processing' | 'completed'.
            $table->string('status', 20)->default('processing');

            // Respons tersimpan untuk diputar ulang.
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->longText('response_body')->nullable();
            $table->json('response_headers')->nullable();

            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();

            $table->index(['scope', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('moe-idempotency.table', 'idempotency_keys'));
    }
};
