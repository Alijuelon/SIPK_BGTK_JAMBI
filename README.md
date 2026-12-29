# SIPK BGTK

## Akun demo (local)

Set `DEMO_PASSWORD` di `.env`, lalu jalankan:

```bash
php artisan db:seed
```

Email demo: `super.admin@demo.local`, `admin.bgtk@demo.local`, `keuangan@demo.local`, `pimpinan-plh@demo.local`, `peserta@demo.local`.

## Presensi QR

Scanner kamera membutuhkan HTTPS atau `localhost`. Manual code tetap tersedia sebagai fallback. QR dinamis berganti setiap 30 detik.
