# Form Kegiatan: Duplikasi Panitia dan Draf Lokal

## Intent
Mencegah penugasan panitia ganda yang tidak disengaja dan menjaga isian form ketika modal ditutup atau halaman dibuka kembali.

## Scope
- Saat simpan, beri peringatan dan minta konfirmasi jika satu user dipilih lebih dari sekali sebagai panitia.
- Simpan otomatis draf form di `localStorage`, pulihkan saat form dibuka kembali.
- Sediakan aksi kosongkan semua isian dengan kemampuan urungkan, dan pulihkan data tersimpan awal untuk form edit.
- Cakupan hanya form kegiatan admin di `ActivityForm.vue`.

## Non-goals
- Sinkronisasi draf lintas browser/perangkat.
- Perubahan validasi atau penyimpanan server.

## Approaches
- Simpan draf pada backend: tidak cocok, karena membuat isian form yang belum dikirim menjadi data server.
- Simpan draf lokal per kegiatan/form: dipilih, menjaga isian tanpa mengubah API server.
- Tidak menyimpan otomatis: tidak memenuhi kebutuhan saat form tertutup tanpa sengaja.

## Decisions
- Kunci draf terpisah untuk pembuatan dan setiap ID kegiatan yang diedit.
- Duplikasi dihitung dari ID user non-kosong; satu konfirmasi sebelum submit.
- Aksi pemulihan awal memuat snapshot data server saat form dibuka. Aksi kosongkan dapat dibatalkan dengan snapshot form sebelum dikosongkan.
- Hapus draf lokal setelah submit sukses; pertahankan bila submit gagal.
