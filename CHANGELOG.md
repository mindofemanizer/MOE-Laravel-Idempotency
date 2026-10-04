# Changelog

Semua perubahan penting pada paket ini didokumentasikan di file ini.

Format mengikuti [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
dan proyek ini mematuhi [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.0.0] - 2025-01-01

### Added

- Middleware `idempotent` dengan dukungan mode `idempotent:required`.
- `IdempotencyManager`: `begin()`, `beginWithKey()`, `complete()`, `release()`,
  `replayResponse()`, `hashKey()`, `requestHash()`.
- Facade `Idempotency` dan trait `InteractsWithIdempotency` untuk pemakaian manual.
- Tabel `idempotency_keys` dengan UNIQUE `key_hash` sebagai penjaga balapan
  (race) antar-permintaan paralel.
- Cakupan kunci yang dapat dikonfigurasi (`user`, `tenant`, `ip`, `global`).
- Perintah artisan `moe:idempotency:prune` untuk membersihkan kunci kedaluwarsa.
- Konfigurasi `config/moe-idempotency.php`:
  `header`, `ttl_minutes`, `scope`, `max_response_bytes`, `methods`,
  `lock_in_progress`, `required`, `cacheable_status`.

[Unreleased]: https://github.com/mindofemanizer/MOE-Laravel-Idempotency/compare/v1.0.0...HEAD
[1.0.0]: https://github.com/mindofemanizer/MOE-Laravel-Idempotency/releases/tag/v1.0.0
