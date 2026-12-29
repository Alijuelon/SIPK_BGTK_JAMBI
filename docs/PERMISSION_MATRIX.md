# Matriks Izin (G1)

Ringkasan izin utama per peran setelah penyederhanaan aktor (2026-12-26).
Izin rinci tetap ditegakkan di controller/policy; dokumen ini menjadi acuan cepat.

Aktor aktif: **7 peran** — `super_admin`, `admin_bgtk`, `pimpinan`, `panitia` (posisi `pj`, `ketua`, `anggota`, `keuangan`), `fasilitator`, `peserta`. Peran `operator_dinas` beserta fitur pendaftaran kolektif **dihapus total**; peran `arsiparis` **ditunda** (kode & verifikasi arsip dipertahankan, tetapi tidak ditawarkan di UI dan akun seed).
Peran lama `plh_pimpinan`, `keuangan`, `staf_keuangan`, `ppk`, `ppspm`, `bendahara`, dan `operator_persuratan` **dihapus total**.

| Aksi / Area | super_admin | admin_bgtk | pimpinan | panitia (pj) | panitia (ketua) | panitia (anggota) | panitia (keuangan) | arsiparis | fasilitator | peserta |
|---|---|---|---|---|---|---|---|---|---|---|---|
| Kelola kegiatan (CRUD, submit) | - | Ya | - | - | - | - | - | - | - | - | - |
| Setujui kegiatan (approval) | - | - | Ya (kasubbag) | - | - | - | - | - | - | - | - |
| Dokumen & operasional kegiatan | - | Ya | Lihat | Lihat | Kelola KAK/TOR/RAB & logistik | Kelola dokumentasi, notula/BA, daftar hadir & logistik | Lihat & kelola dokumen SPJ | - | - | Lihat | - |
| Tinjau dokumen kegiatan | - | Ya | Ya | KAK/TOR | Dokumentasi | - | RAB & SPJ | - | - | - | - |
| Surat resmi (buat, ajukan TTE) | - | Ya | - | Ya | Ya | - | - | - | - | - | - |
| Tinjau & paraf surat | - | Ya | - | - | - | - | - | - | - | - | - |
| Distribusi surat (setelah TTE) | - | Ya | - | - | - | - | - | - | - | - | - |
| Registrasi balik SINDE/SRIKANDI (nomor + PDF sah) | - | Ya | - | - | - | - | - | - | - | - | - |
| Surat & SPD saya (unduh surat ber-TTE milik sendiri, SPD nominatif) | - | - | - | - | - | - | - | - | - | - | Ya |
| Antrean TTE & tanda tangan | - | - | Ya | - | - | - | - | - | - | - | - |
| Buku nomor surat keluar | - | Ya | - | - | - | - | - | - | - | - | - |
| Pendaftaran kolektif utusan + rekap sertifikat | - | - | - | - | - | - | - | Ya | - | - | - |
| Keuangan (pagu, klaim, nominatif) | - | Lihat | - | Lihat | Lihat | - | Ya (kelola) | - | - | - | Klaim |
| Verifikasi bukti klaim per item (valid/kurang bukti/ditolak) | - | Lihat | - | Lihat | Lihat | - | Ya | - | - | - | - |
| Transisi klaim & nominatif (`draft` → `verified` → `paid`, `returned`) | - | Lihat | - | Lihat | Lihat | - | Ya | - | - | - | - |
| Unggah bukti bayar (SP2D/transfer) | - | Lihat | - | Lihat | Lihat | - | Ya | - | - | - | - |
| Unggah bukti bayar klaim | - | Lihat | - | Lihat | Lihat | - | Ya | - | - | - | - |
| Data penerima honorarium mandiri (rekening & NPWP) | - | - | - | - | - | - | - | - | - | Ya | - |
| Unggah draf laporan akhir & ajukan | - | Ya | - | Persetujuan internal | Ya (ajukan) | Bantu unggah draf | Lampiran SPJ | - | - | - | - |
| Pengesahan laporan akhir & SPJ (pimpinan) | - | - | Ya | - | - | - | - | - | - | - | - |
| Persetujuan internal (notula/berita acara, finalisasi/buka kelulusan, laporan akhir) | - | - | - | Ya | - | - | - | - | - | - | - |
| Kelulusan (tetapkan, finalisasi, buka kembali) | - | - | - | Finalisasi & buka kembali | Tetapkan | Lihat | - | - | - | - | - |
| Transisi status kegiatan (ongoing/completed/archived) | - | - | - | - | Ya | - | - | - | - | - | - |
| Verifikasi bundel arsip | - | Lihat | Lihat | - | - | - | - | - | Ya | - | - |
| Presensi (sesi QR, validasi, koreksi) | - | Ya | - | Lihat | Lihat | Ya | Rekap hadir (lihat & ekspor) | - | - | Ya | - |
| Pendaftar (verifikasi berkas) | - | Ya | - | Lihat | Lihat | Ya | - | - | - | - | - |
| Penetapan/mundur/ganti peserta & kunci daftar peserta | - | Ya | - | - | Ya | - | - | - | - | - | - |
| Pembelajaran (kelas, sesi, peserta kelas) | - | Ya | - | Lihat | Lihat | Ya | - | - | - | Lihat | - |
| Materi kelas | - | - | - | - | - | Ya | - | - | - | Ya (sesi yang diampu) | - |
| Penerbitan e-Sertifikat (ajukan, terbitkan ulang) | - | Ya | Tanda tangan | Lihat | Lihat | Ya (setelah kelulusan final) | - | - | - | - | Unduh milik sendiri |
| Bank soal, tugas, penilaian, RTL | - | Ya | - | Lihat | Lihat | Lihat | - | - | - | Ya | - |

Catatan:
- `admin_bgtk` dan posisi panitia `pj`/`ketua` bersifat baca untuk area keuangan (tidak boleh mengubah pagu, klaim, nominatif, atau bukti bayar).
- Seluruh tahap keuangan (pagu, komitmen, verifikasi klaim, verifikasi/pembayaran nominatif, bukti bayar) ditangani **Panitia posisi Keuangan**; tidak ada pemisahan tugas antar-tahap (alur `draft` → `verified` → `paid`, dengan `returned`).
- Pemisahan posisi panitia ditegakkan di controller/policy (bukan hanya menu), memakai penugasan `activity_committees` tanpa tabel pembagian tugas baru:
  - `ketua`: menyusun KAK/TOR/RAB; menetapkan peserta setelah berkas diverifikasi Anggota; memantau kelas dan presensi; meninjau dokumentasi; menetapkan kelulusan; mengajukan laporan akhir; pengesahan notula tidak termasuk (khusus PJ).
  - `pj`: monitoring kegiatan penuh; lihat pendaftar, pembelajaran, presensi, operasional, dan keuangan; menyetujui KAK/TOR; persetujuan internal (pengesahan notula/berita acara, finalisasi/buka kembali kelulusan, persetujuan internal laporan akhir sebelum pengesahan Pimpinan); surat resmi.
  - `anggota`: verifikasi berkas pendaftar; membuat kelas, sesi, dan pembagian peserta; mengunggah materi; mengelola presensi, notula, dan dokumentasi; menerbitkan e-Sertifikat setelah kelulusan final; bantu unggah draf laporan akhir; tidak mengakses keuangan, surat resmi, atau persetujuan internal.
  - `keuangan`: pengelolaan anggaran, klaim, nominatif, dan SPJ penuh; tinjau dokumen RAB & SPJ; menarik rekap hadir tanpa membuka sesi; tidak mengakses pendaftar, pembelajaran, bank soal, tugas, penilaian, RTL, kelulusan, atau surat resmi.
- Laporan akhir wajib melewati persetujuan internal PJ (`status: submitted → internally_approved`) sebelum Pimpinan dapat mengesahkannya (`approved`).
- Halaman Super Admin → Akun menampilkan posisi panitia pada lencana peran (mis. "Panitia — Keuangan", "Panitia — Penanggung Jawab") berdasarkan `activity_committees`.
- `pimpinan` hanya `pimpinan` aktif dengan `leadership_position` `kasubbag` (tanpa Plh/delegasi).
- Semua peran internal wajib 2FA (`config/sipk.php` → `two_factor_roles`).
- `fasilitator` dan `peserta` tidak wajib 2FA sehingga dapat mengakses `/surat-saya` dan `/kegiatan/{activity}/spd-saya` tanpa challenge 2FA.
- Halaman panitia per posisi: `/panitia/pj`, `/panitia/ketua`, `/panitia/anggota`, `/panitia/keuangan`; `/panitia` mengarah ke posisi yang dipegang, `/keuangan` mengarah ke `/panitia/keuangan`.
- Sidebar panitia sama untuk semua posisi (Dashboard, Kegiatan, Riwayat). Tab di dalam kegiatan (`/panitia/kegiatan/{id}?menu=&bagian=`) mengikuti posisi dan didefinisikan di `App\Support\PanitiaWorkspace` (D84).
- Menu seksi panitia (`/panitia/{posisi}/{seksi}`) menampilkan konten fitur terkait untuk kegiatan yang dipilih (pemilih kegiatan hanya berisi kegiatan yang ditugaskan pada posisi tersebut; `?kegiatan=` di luar penugasan ditolak 403).
- Persuratan (`/persuratan`, tinjauan/paraf/distribusi surat, registrasi SINDE) hanya untuk `admin_bgtk`.
