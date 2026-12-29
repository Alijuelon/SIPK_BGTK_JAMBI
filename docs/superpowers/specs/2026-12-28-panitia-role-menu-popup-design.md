# Desain popup menu kegiatan Panitia

- **Tujuan:** halaman kegiatan tetap menampilkan detail, sementara seluruh fitur yang tersedia untuk peran aktif dikumpulkan dalam popup yang mudah ditemukan.
- **Ruang lingkup:** tombol menu pada halaman kegiatan tiap posisi membuka popup; item tetap menavigasi ke rute fitur yang sudah ada. Halaman daftar tetap menggunakan tombol Masuk.
- **Bukan tujuan:** menambah fitur, rute, atau mengubah otorisasi. Isi menu mengikuti fitur yang tersedia pada halaman masing-masing peran dan hanya menampilkan aksi dokumen yang kompatibel.
- **Pendekatan:** pertahankan halaman detail dan pindahkan pilihan menu ke popup, bukan mengganti halaman dengan popup; pengguna dapat melihat detail sambil memilih tujuan.
- **Implementasi:** gunakan komponen modal yang sudah dipakai proyek, pertahankan gaya dan semantik yang ada, serta verifikasi tipe, build, dan pemeriksaan UI.
