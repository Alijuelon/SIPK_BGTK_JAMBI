# Aturan Umum (`docs/AGENT_RULES.md`)

STACK: Laravel 13 fullstack, starter kit Vue (Inertia 3, Vue 3, TypeScript, Tailwind, shadcn-vue, Fortify), PostgreSQL, Redis (atau driver database bila tidak ada), tanpa Docker.

ACUAN: docs/PRD.md (fungsi, peran, skema), docs/DESIGN.md (tampilan), docs/SCREENS.md (daftar layar). Jika instruksi tugas bertentangan dengan PRD, laporkan dulu sebelum mengerjakan. Jika PRD ambigu, tandai sebagai asumsi dan tanyakan.

ATURAN KERJA
- Buat rencana dan rencana migration dulu, tunggu persetujuan saya. Jangan menjalankan migrate:fresh atau menghapus data. Jangan menimpa file tanpa izin.
- Gunakan konvensi dan komponen yang sudah ada (shell, GlassCard, DataTable, StatusBadge, dan lainnya). Warna hanya dari token, light mode saja.
- Otorisasi SELALU di server (Policy/Gate). Menyembunyikan menu tidak cukup.
- Perubahan penting dan aksi sensitif masuk audit log (pelaku, waktu, nilai sebelum dan sesudah, tanpa data rahasia).
- Data sensitif (NIK, rekening, NPWP, berkas identitas) terenkripsi, disamarkan di tampilan, dan tidak masuk log. Berkas sensitif di disk privat dan diunduh lewat route ber-Policy yang mencatat unduhan.
- Operasi yang berpotensi ganda atau serentak memakai transaksi dan penguncian baris. Aksi yang bisa diulang harus idempoten.
- Uang memakai numeric/decimal, tidak pernah float. Pembulatan ke rupiah dengan aturan yang tertulis dan diuji.
- Tanggal disimpan UTC, ditampilkan Asia/Jakarta dengan helper bersama.
- Layanan eksternal diakses lewat interface dan adapter (Mock hanya di local dan testing). Jangan memasang kredensial di kode.
- Fitur milik tahap lain tidak dibuat di luar ruang lingkup tugas.
- Seeder contoh hanya jalan di environment local.

SELESAI JIKA
- Test Pest untuk alur sukses, kegagalan, kasus tepi, dan akses ditolak tiap peran. Larastan, Pint, type check, dan build lolos. Tidak ada error console.
- Tampilan diuji di 360, 768, dan 1280 px. Jika bisa, simpan screenshot ke docs/ui-review/.
- Laporan akhir: perubahan, asumsi, daftar file, catatan untuk docs/BACKEND_TODO.md, lalu berhenti.
