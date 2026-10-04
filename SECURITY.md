# Security Policy

## Supported Versions

| Version | Supported |
| ------- | --------- |
| 1.x     | ✅        |

## Reporting a Vulnerability

Jika Anda menemukan celah keamanan pada paket ini, **jangan** membuka issue publik.

Kirim laporan ke **security@mindofemanizer.dev** dengan informasi berikut:

- Versi paket yang terdampak
- Deskripsi celah & dampaknya
- Langkah reproduksi (PoC bila ada)
- Saran perbaikan bila ada

Kami akan mengonfirmasi penerimaan dalam 3 hari kerja dan memberi pembaruan berkala
selama proses perbaikan. Mohon beri waktu sebelum memublikasikan detail secara terbuka.

## Cakupan

Paket ini menyimpan respons HTTP beserta header untuk diputar ulang. Perlu diperhatikan:

- **Kunci idempotency di-hash** (`key_hash`) sebelum disimpan; nilai asli disimpan untuk
  keperluan audit. Jangan gunakan kunci yang memuat data sensitif.
- **Header sensitif** (`set-cookie`, `authorization`, dll.) difilter sebelum disimpan.
- Cakupan kunci (`user`, `tenant`, `ip`) wajib dikonfigurasi agar tidak terjadi
  kebocoran respons antar-pengguna.
