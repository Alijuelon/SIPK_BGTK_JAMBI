# Surat Resmi dan TTE

Template aktif disimpan pada `document_templates.html_body`, dirender sebagai HTML oleh DomPDF.

Placeholder:

- `{{ name }}` — nama penerima
- `{{ nuptk }}` — NUPTK bila tersedia
- `{{ activity_title }}` — nama kegiatan
- `{{ activity_start }}` / `{{ activity_end }}` — tanggal kegiatan
- `{{ location }}` — lokasi
- `{{ document_number }}` — nomor surat
- `{{ verification_url }}` — URL verifikasi
- `{{ notes }}` — catatan surat

Surat pemanggilan hanya untuk peserta yang sudah selected atau lebih tinggi, dengan komitmen anggaran tercatat.

Template bawaan mengikuti tata naskah dinas pada `Template_Surat_Kegiatan_Peningkatan_Kompetensi_BGTK.pdf` (kop Kementerian/BGTK, nomor surat, tabel isi, blok tanda tangan elektronik, tautan verifikasi) melalui `OfficialDocumentService::defaultTemplateHtml()`. Peserta dapat mempratinjau semua surat ber-TTE miliknya di `/surat-saya` lewat `/surat/{document}/preview`, dan mempratinjau sertifikat berstatus `signed` di `/sertifikat-saya` lewat `/sertifikat/{document}/pratinjau`.

Jenis surat: `surat_pemanggilan` dan `surat_undangan` (penerima peserta), `surat_tugas` dan `sk_panitia` (penerima panitia/fasilitator), serta `sertifikat`. Template contoh dibuat otomatis bila belum ada.

Asumsi: surat tugas dibuat satu per orang untuk fasilitator dan panitia. PRD belum menetapkan penerima surat tugas secara eksplisit.

Dokumen pendukung kegiatan (KAK, TOR, draf RAB, dokumentasi) dan logistik (ruangan, konsumsi) dikelola di `/kegiatan/{activity}/operasional`; lihat D53 di `docs/DECISIONS.md`.

ManualSigner mencocokkan nama PDF dengan nomor dokumen. Sistem memeriksa indikator tanda tangan PDF, bukan keaslian sertifikat tanda tangan.

`FakeSigner` hanya untuk local/testing. Hasilnya tidak sah dan harus diberi watermark pada pipeline tampilan.
