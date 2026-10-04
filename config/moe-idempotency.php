<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Status tabel & koneksi
    |--------------------------------------------------------------------------
    | Tabel ini menyimpan kunci idempotency beserta respons yang sudah diproses.
    | Set `connection` ke null untuk memakai koneksi default aplikasi.
    */
    'table' => env('MOE_IDEMPOTENCY_TABLE', 'idempotency_keys'),

    'connection' => env('MOE_IDEMPOTENCY_CONNECTION'),

    /*
    |--------------------------------------------------------------------------
    | Header
    |--------------------------------------------------------------------------
    | Nama header HTTP yang dibawa klien untuk mengidentifikasi permintaan
    | secara unik. Klien boleh memakai nilai apa pun yang unik per permintaan
    | (mis. UUID) — bukan rahasia.
    */
    'header' => env('MOE_IDEMPOTENCY_HEADER', 'Idempotency-Key'),

    /*
    |--------------------------------------------------------------------------
    | Masa berlaku kunci
    |--------------------------------------------------------------------------
    | Kunci (dan respons tersimpan) dianggap kedaluwarsa setelah sekian menit.
    | Setelah kedaluwarsa, kunci yang sama boleh dipakai lagi. Default: 24 jam.
    */
    'ttl_minutes' => (int) env('MOE_IDEMPOTENCY_TTL_MINUTES', 60 * 24),

    /*
    |--------------------------------------------------------------------------
    | Cakupan kunci (scope)
    |--------------------------------------------------------------------------
    | Menentukan bagaimana sebuah kunci dipisahkan antar pemakai. Pilihan:
    |
    | - 'user'   : kunci terikat pada ID pengguna terautentikasi (default).
    |              Permintaan anonim memakai alamat IP sebagai pengganti.
    | - 'tenant' : kunci dikelompokkan per tenant (kolom tenant_id pengguna).
    | - 'ip'     : kunci dikelompokkan per alamat IP klien.
    | - 'global' : kunci berlaku global (satu kunci = satu permintaan di seluruh
    |              aplikasi). Gunakan hanya bila kunci dijamin unik di sisi klien.
    |
    | Daftar ini juga menerima beberapa nilai sekaligus, mis. ['tenant', 'user'].
    */
    'scope' => env('MOE_IDEMPOTENCY_SCOPE', 'user'),

    /*
    |--------------------------------------------------------------------------
    | Batas ukuran respons tersimpan
    |--------------------------------------------------------------------------
    | Respons yang melebihi batas ini (dalam byte) tidak disimpan; permintaan
    | berikutnya dengan kunci sama akan diproses ulang alih-alih diputar ulang.
    | Lindungi dari penyimpanan berlebihan. Default: 256 KB.
    */
    'max_response_bytes' => (int) env('MOE_IDEMPOTENCY_MAX_RESPONSE_BYTES', 256 * 1024),

    /*
    |--------------------------------------------------------------------------
    | Metode HTTP yang dilindungi
    |--------------------------------------------------------------------------
    | Middleware hanya bertindak untuk metode berikut. Permintaan idempoten
    | secara alami (GET/HEAD/OPTIONS) diteruskan apa adanya.
    */
    'methods' => ['POST', 'PUT', 'PATCH', 'DELETE'],

    /*
    |--------------------------------------------------------------------------
    | Deteksi permintaan berulang yang sedang berjalan
    |--------------------------------------------------------------------------
    | Bila true dan ada permintaan lain dengan kunci sama yang belum selesai,
    | middleware membalas 409 Conflict (mencegah pemrosesan paralel ganda).
    | Bila false, permintaan kedua diproses seperti biasa.
    */
    'lock_in_progress' => (bool) env('MOE_IDEMPOTENCY_LOCK_IN_PROGRESS', true),

    /*
    |--------------------------------------------------------------------------
    | Mode pemaksaan
    |--------------------------------------------------------------------------
    | Bila true, permintaan yang dilindungi TANPA header kunci akan ditolak
    | dengan 400 Bad Request. Bila false (default), permintaan tanpa kunci
    | diteruskan seperti biasa.
    */
    'required' => (bool) env('MOE_IDEMPOTENCY_REQUIRED', false),

    /*
    |--------------------------------------------------------------------------
    | Status yang boleh di-cache
    |--------------------------------------------------------------------------
    | Hanya respons dengan status di bawah ini yang disimpan untuk diputar
    | ulang. Default: 2xx dan 4xx (kesalahan validasi tidak berubah bila
    | diulang dengan payload sama). 5xx sengaja TIDAK di-cache agar klien
    | boleh mencoba lagi setelah kegagalan server sementara.
    */
    'cacheable_status' => [
        // 2xx
        200, 201, 202, 204,
        // 4xx
        400, 401, 402, 403, 404, 409, 422, 429,
    ],

];
