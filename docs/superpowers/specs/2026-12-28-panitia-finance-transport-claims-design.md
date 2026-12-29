# Klaim Transport pada Menu Keuangan Panitia

## Tujuan
Tampilkan rincian klaim transport peserta agar panitia berperan Keuangan dapat memindai rute dan nominal dari menu Keuangan.

## Cakupan
- Tambah tabel dinamis pada halaman Keuangan panitia.
- Satu baris untuk setiap rute di `financial_claims.routes`.
- Kolom: kegiatan, peserta, asal, tujuan, nominal rute, dan status klaim.
- Hanya klaim pada kegiatan yang sudah masuk dalam penugasan role Keuangan; jangan mengekspos klaim lain.
- Klaim tanpa rute transport tidak ditampilkan. Tabel memiliki keadaan kosong yang jelas.
- Tidak menambah pencarian, filter, aksi, rute, atau dependency.

## Pendekatan
- Tabel data-driven dari query backend yang dibatasi activity IDs: dipilih karena UI butuh data lintas kegiatan dan batas akses harus tetap di server.
- Mengambil seluruh klaim tanpa batas penugasan: ditolak karena dapat membuka data kegiatan lain.
- Tabel statis atau menampilkan ringkasan saja: ditolak karena tidak memenuhi kebutuhan rincian dinamis per rute.

## Desain
Gunakan pola Panel/tabel yang sudah ada dan token SIPK BGTK. Di layar sempit, baris berubah menjadi label-nilai bertumpuk mengikuti pedoman desain. Status memakai label teks, dan nominal memakai format rupiah yang sudah tersedia.

## Verifikasi
Jalankan test terkait, type-check, lint file, build, serta pemeriksaan sloplint pada komponen yang disentuh. Periksa bahwa respons hanya memuat klaim dari kegiatan yang ditugaskan.
