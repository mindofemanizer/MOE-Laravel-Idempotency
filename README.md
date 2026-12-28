# MOE Laravel Idempotency

Middleware idempotency untuk Laravel — aman untuk operasi yang tidak boleh
berjalan dua kali (pembayaran, pembuatan pesanan, sinkronisasi data offline-first).

Klien mengirim header `Idempotency-Key`; permintaan berulang dengan kunci yang
sama akan menerima **respons tersimpan** tanpa diproses ulang. Cocok untuk
aplikasi mobile yang sering mengirim ulang permintaan saat koneksi terputus.

- PHP ^8.3 · Laravel 11 / 12 / 13
- Tanpa dependensi eksternal selain `illuminate/*`
- Penjaga balapan berbasis UNIQUE index (aman untuk permintaan paralel)
- Cakupan kunci (scope) per `user` / `tenant` / `ip` / `global`

## Instalasi

```bash
composer require moe/laravel-idempotency
```

Publikasikan konfigurasi & migrasi (opsional):

```bash
php artisan vendor:publish --tag=moe-idempotency-config
php artisan vendor:publish --tag=moe-idempotency-migrations
```

Jalankan migrasi:

```bash
php artisan migrate
```

## Pemakaian

### 1. Middleware pada route

```php
use Illuminate\Support\Facades\Route;

Route::post('/orders', [OrderController::class, 'store'])
    ->middleware('idempotent');

// Wajib menyertakan header; tanpa header -> 400.
Route::post('/payments', [PaymentController::class, 'store'])
    ->middleware('idempotent:required');
```

Klien:

```http
POST /orders HTTP/1.1
Idempotency-Key: 8f2c1e6a-1c3d-4b5e-9f00-abc123456789
Content-Type: application/json

{"item":"buku"}
```

- Permintaan **pertama** → diproses normal, respons disimpan.
- Permintaan **kedua** dengan kunci sama → respons tersimpan diputar ulang,
  dengan header `X-Idempotent-Replay: true`.
- Kunci sama + **payload berbeda** → `409 Conflict`.
- Kunci sedang diproses permintaan lain → `409 Conflict` (dapat diubah lewat
  `lock_in_progress`).

### 2. Pemakaian manual (service / job)

```php
use Moe\Idempotency\Concerns\InteractsWithIdempotency;

class CreateOrder
{
    use InteractsWithIdempotency;

    public function handle(string $key, array $data)
    {
        return $this->idempotent($key, fn () => Order::create($data));
    }
}
```

Atau lewat facade:

```php
use Moe\Idempotency\Facades\Idempotency;

$state = Idempotency::beginWithKey($key);

if ($state['state'] === 'completed') {
    return Idempotency::replayResponse($state['record']);
}

$result = /* proses */;

Idempotency::complete($state['record'], 201, json_encode($result));
```

## Konfigurasi

`config/moe-idempotency.php`:

| Kunci | Default | Keterangan |
| ----- | ------- | ---------- |
| `header` | `Idempotency-Key` | Nama header berisi kunci |
| `ttl_minutes` | `1440` | Lama catatan disimpan |
| `scope` | `['user']` | Cakupan kunci: `user`, `tenant`, `ip`, `global` |
| `max_response_bytes` | `262144` | Batas ukuran respons yang disimpan |
| `methods` | `POST, PUT, PATCH, DELETE` | Metode yang dilindungi |
| `lock_in_progress` | `true` | Balas 409 bila kunci sedang diproses |
| `required` | `false` | Wajibkan header untuk semua route |
| `cacheable_status` | `200, 201, 202, 204` | Status yang boleh disimpan |

## Pemeliharaan

```bash
php artisan moe:idempotency:prune            # hapus kunci kedaluwarsa
php artisan moe:idempotency:prune --hours=24 # berdasarkan jam
```

Sebaiknya jadwalkan perintah ini harian:

```php
$schedule->command('moe:idempotency:prune')->daily();
```

## Pengujian

```bash
composer test
```

## Lisensi

MIT. Lihat [LICENSE](LICENSE).
