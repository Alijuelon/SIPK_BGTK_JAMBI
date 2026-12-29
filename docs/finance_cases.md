# Kasus Keuangan — Draf Asumsi

Status: **DRAF ASUMSI — MENUNGGU PENGESAHAN KEUANGAN** (D5, D23, D42)
Tanggal draf: 2026-12-24
Acuan: `docs/DECISIONS.md` (D5, D22, D23, D24, D25, D42, D44), `docs/BACKEND_TODO.md`, `PRD.md`.

> Dokumen ini **bukan** ketentuan resmi. Seluruh angka dihitung dari master aktif (`tariff_rates`, `tax_rules`) dan tidak ada tarif/pajak resmi yang dikarang. Bagian ini merangkum kasus yang saat ini diterapkan sistem beserta asumsinya agar dapat diperiksa dan disahkan oleh bagian Keuangan. Setelah pengesahan, nilai/aturan di dokumen ini menggantikan asumsi yang ditandai **[ASUMSI]**.

## 1. Sumber Angka

| Sumber | Tabel | Aturan saat ini |
| --- | --- | --- |
| Tarif komponen | `tariff_rates` | Baris aktif dengan `region_scope` = wilayah kegiatan atau `Nasional` (wilayah diprioritaskan), berlaku pada tanggal mulai kegiatan (`effective_from` ≤ tanggal ≤ `effective_to`). |
| Pajak penerima | `tax_rules` | Baris aktif sesuai `recipient_status` (`asn_gol_1_2`, `asn_gol_3`, `asn_gol_4`, `non_asn_npwp`, `non_asn_non_npwp`); bila tidak ditemukan, pakai aturan aktif terakhir; bila tetap tidak ada, fallback **2%** **[ASUMSI]**. Status penerima kosong dianggap `non_asn_npwp` **[ASUMSI]**. |

## 2. Estimasi Kebutuhan Anggaran (`FinanceFoundationService::estimate`)

- Jumlah hari = `starts_at.diffInDays(ends_at) + 1`, minimal 1.
- Kegiatan daring (`mode` = `daring`) melewatkan komponen perjalanan (transport, akomodasi) dan uang harian.
- Komponen luring: `uang_harian` = hari × peserta; `transport` = 1 × peserta; `akomodasi` = 1 × peserta **[ASUMSI: 1 unit per peserta]**.
- Subtotal = jumlah × tarif, dibulatkan 2 desimal. Total = jumlah subtotal.
- Validasi pagu (`POST /kegiatan/{activity}/validasi-anggaran`): total `budget_lines.ceiling` harus ≥ total estimasi; selisih → 422.

## 3. Komitmen Anggaran (`FinanceFoundationService::commit`)

- Alokasi komponen dicocokkan ke `budget_lines` dengan `component_type` sama; bila tidak ada, memakai baris `component_type` kosong (`null`) atau `umum` sebagai akun fallback **[ASUMSI]**.
- Ketersediaan per baris = `ceiling − committed − realized − alokasi berjalan`. Kekurangan → proposal `commitment_status = insufficient`, status `returned`, dan 422.
- Komitmen dicatat di `budget_commitments` (satu baris per komponen) dan `budget_lines.committed` ditambah sebesar total alokasi baris.
- Catatan: pencairan/realisasi tidak mengurangi `committed` secara otomatis (menunggu keputusan Keuangan).

## 4. Klaim Perjalanan Peserta (`FinanceController::claim/transition`)

- Jendela klaim mengikuti `activities.claim_opens_at`/`claim_closes_at` (D24).
- Klaim mendukung beberapa rute (array `routes`); bukti disimpan per rute (`financial_claim_receipts`, disk privat).
- Batas klaim = (`uang_harian` + `transport` + `akomodasi`) dari `tariff_rates` aktif wilayah kegiatan (fallback `Nasional`) × jumlah rute **[ASUMSI D44]**; `honor_fasilitator` tidak termasuk.
- Bruto = jumlah rute/komponen yang diajukan; pajak = bruto × persentase `tax_rules`; neto = bruto − pajak.
- Alur status: `draft`/`returned` → `verified` (keuangan/staf keuangan yang ditugaskan) → `ppk_approved` (PPK) → `ppspm_approved` (PPSPM) → `paid` (Bendahara). `returned` wajib catatan.
- Saat `paid`: `budget_lines.realized` ditambah sebesar neto klaim **[ASUMSI]**.

## 5. Daftar Nominatif (`FinanceController::generateNominative/transitionNominative`)

- Peserta yang dihitung: pendaftaran berstatus `selected`, `confirmed`, `active_participant`, `passed`.
- Komponen peserta (luring): `uang_harian` × hari, `transport` × 1, `akomodasi` × 1 **[ASUMSI]**.
- Honor fasilitator: total `class_sessions.total_jp` kegiatan × tarif `honor_fasilitator`; satu baris per daftar dengan nama "Honor Fasilitator (N JP)"; pajak memakai status `non_asn_npwp` **[ASUMSI]**.
- Pembulatan: 2 desimal per komponen, per baris, dan total **[ASUMSI]**.
- Alur status: `draft`/`returned` → `verified` (keuangan/staf keuangan yang ditugaskan) → `ppk_approved` → `ppspm_approved` → `paid`; daftar `ppk_approved`/`ppspm_approved`/`paid` tidak dapat dibuat ulang; item terkunci saat `paid`.
- Saat `paid`: `budget_lines.realized` ditambah sebesar `total_net` daftar **[ASUMSI]**.
- Peringatan (`warnings`) dicatat bila tarif komponen tidak ditemukan.

## 6. Format Dokumen & Ekspor SAKTI (Template Keuangan 2026-12-24 — D5)

Template SPD (Lembar I + Lembar II Visum), Kuitansi + Rincian Biaya + Perhitungan SPD Rampung, Daftar Hadir, dan Daftar Nominatif Penerimaan mengikuti template resmi yang diberikan Keuangan pada 2026-12-24 dan dirender oleh `FinanceDocumentService`:

| Dokumen | Endpoint | Isi saat ini |
| --- | --- | --- |
| SPD + Lembar II | `GET /kegiatan/{activity}/keuangan/nominatif/{list}/dokumen/spd` | Kop BGTK provinsi, nomor SPD lokal (`{urut}/B7.{kode_satker}/KU.01.02/{tahun}`), identitas pegawai dari `gtk_profiles`/`application_profiles`, maksud perjalanan, tempat berangkat/tujuan, lama hari (angka + terbilang), pembebanan MAK, referensi Surat Tugas (`tte_documents`), tanda tangan PPK; halaman Lembar II berisi visum berangkat/tiba/kembali, catatan, dan perhatian |
| Kuitansi + Rincian | `.../dokumen/kuitansi` | Tahun anggaran, nomor bukti lokal (`KW/{tahun}/{list}/{urut}`), mata anggaran, jumlah uang + terbilang, uraian pembayaran sesuai SPD, tanda tangan Penerima/PPK/Bendahara; Rincian Biaya per komponen (transport, uang harian, penginapan, honor fasilitator), terbilang, bukti bayar terima, dan Perhitungan SPD Rampung |
| Daftar Hadir | `.../dokumen/daftar_hadir` | Satu tabel per hari kegiatan: No, Nama Lengkap & Gelar, NIP/NUPTK, Jabatan, Instansi/Asal Kab/Kota, No HP, Tanda Tangan; tanda tangan Ketua Panitia/PJ |
| Daftar Nominatif | `.../dokumen/nominatif` | Kolom No, Nama Penerima, Instansi/Asal, Gol., Vol (Hari), Satuan, Bruto, PPh, Netto, No Rekening & Nama Bank (masked), Tanda Tangan; baris JUMLAH TOTAL; tanda tangan PPK & Bendahara |
| SAKTI CSV | `GET /kegiatan/{activity}/keuangan/nominatif/export-sakti` | Kolom: `kode_mak, tahun_anggaran, kode_akun, nama_penerima, npwp_masked, recipient_type, gross_amount, tax_amount, net_amount, status` |
| Bundel SPJ ZIP | `GET /kegiatan/{activity}/keuangan/spj/bundel` | `manifest.json`, `nominatif.csv`, `klaim.csv`, `README.txt` |

Catatan pengisian template:
- Kop/instansi memakai `system_settings`: `bgtk_province`, `bgtk_address`, `bgtk_city`, `bgtk_unit_code`; bila kosong fallback ke `activities.region` atau `-`.
- Nama dan NIP PPK, PPSPM, serta Bendahara diambil dari menu Super Admin **Identitas Balai**. Nama yang kosong dicetak sebagai garis; Bendahara yang kosong memakai nama Panitia Keuangan kegiatan. Ketua Panitia diambil dari `activity_committees` (posisi `ketua`/`pj`).
- Nomor SPD/bukti kuitansi masih nomor lokal sistem (belum terhubung SINDE — D4/D14). Nomor Surat Tugas diambil dari `tte_documents` bila tersedia.
- Alat angkutan default "Angkutan Darat" (atau "Daring" untuk kegiatan daring), tingkat biaya perjalanan dinas dan kepala unit kerja asal masih `-` sampai datanya tersedia di master.
- Kolom rekening hanya menampilkan nomor masked (`financial_profiles.account_number_masked`) dan nama bank.

## 7. Hal yang Perlu Diputuskan Keuangan

- [ ] Tarif resmi per wilayah/komponen (uang harian, transport, akomodasi, honor fasilitator) dan satuan yang sah.
- [ ] Aturan jumlah hari efektif (termasuk hari perjalanan) dan jumlah unit transport/akomodasi.
- [ ] Komponen honor panitia (bila ada) dan dasar perhitungannya.
- [ ] Status penerima pajak dan tarif pajak per status (PPh Pasal 21/23), termasuk fallback bila aturan belum tersedia.
- [ ] Pembulatan resmi (per komponen/baris/total) dan pembulatan ke rupiah penuh.
- [ ] Perlakuan `budget_commitments` saat realisasi/pembayaran (dikurangi, ditutup, atau dibiarkan).
- [x] Format resmi SPD (Lembar I & II), kuitansi/rincian biaya, daftar hadir, dan daftar nominatif — template diterima 2026-12-24 (D55).
- [ ] Pemetaan kolom ekspor SAKTI resmi dan data master pelengkap (isi awal Identitas Balai: NIP PPK/Bendahara, alamat & kode satker BGTK; tingkat biaya perjalanan dinas, kepala unit kerja asal).
- [ ] Mekanisme pengembalian (`returned`) dan tenggat klaim/nominatif.
- [ ] Aturan kegiatan daring (komponen yang tetap dibayarkan).

## 8. Riwayat

- 2026-12-24 — Draf disusun dari implementasi yang berjalan (D42/D44) setelah UAT Playwright; menunggu pengesahan Keuangan.
