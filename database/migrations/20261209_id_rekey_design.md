# Rancangan Migrasi Primary ID KOSAN'S

Status: inventaris ID pra-reset, bukan instruksi migrasi siap jalan. Untuk keputusan reset terbaru, ikuti [rancangan reset invoice/pembayaran](./20261209_invoice_payment_reset_design.md).
Basis pemeriksaan: database `kosans`, MariaDB 10.4.32, dibaca read-only pada 2026-12-09.

Dokumen ini tidak mengubah database. File SQL pendamping berakhiran `.sql.draft` dan bukan file migration yang dapat dijalankan oleh pola `*.sql`.

**Addendum keputusan reset 2026-12-09:** data invoice, pembayaran, snapshot/koreksi/versi PDF saat ini adalah data percobaan dan disetujui untuk dihapus melalui prosedur reset terpisah. Dokumen reset [20261209_invoice_payment_reset_design.md](./20261209_invoice_payment_reset_design.md) menjadi rujukan terbaru. Mapping pembayaran/invoice di bawah hanya inventaris data sebelum reset; jangan dipakai sebagai mapping migrasi ID. Setelah reset terverifikasi, sequence transaksi bersih dipakai untuk record baru.

## 1. Keputusan dan temuan dasar

Checkpoint `002-id-berurutan-dan-tombol-pdf` mencatat keputusan sebelumnya: `TAG001...` dan `INC001...` menjadi kode tampilan, sementara primary key lama dipertahankan. Keputusan terbaru mengubah `pembayaran.id_pembayaran` menjadi `TAGnnn`; kolom `kode_tagihan` dan nilainya tetap dipertahankan sebagai alias kompatibilitas.

Usulan:

1. Rekey primary key admin, penghuni, sewa, reservasi, keluhan, pembayaran, invoice internal, pesan kontak, dan pengumuman ke prefix yang disepakati.
2. Rekey `pembayaran.id_pembayaran` ke nilai `TAGnnn` yang sama dengan `kode_tagihan` pada baris tersebut. Pertahankan kolom dan nilai `kode_tagihan`; jangan menghapusnya. Pemetaan ini mempertahankan alias tanpa benturan lintas baris.
3. Pertahankan `kode_invoice`, nomor invoice historis, snapshot, pointer PDF, hash dan isi riwayat versi. Jangan membuat, menghapus, mengganti nama, atau meregenerasi PDF.
4. Gunakan format bulanan `KOS-YYYYMM-001` untuk invoice baru. Pertahankan nomor invoice lama yang saat ini berbentuk `KOS-YYYYMMDD-<10 hex>`.
5. `id_kamar`, `id_jenis_kos`, seluruh nilainya, serta FK yang mengarah ke keduanya dikecualikan sepenuhnya.

**Syarat urutan:** sebelum reset benar-benar selesai, snapshot lama tetap menyebabkan konflik bila PK pembayaran/invoice di-rekey. Keputusan terbaru mengizinkan penghapusan data percobaan beserta PDF setelah backup dapat dipulihkan. Setelah reset berhasil diverifikasi, konflik snapshot historis tidak lagi berlaku untuk data lama; jangan rekey atau membuka penulisan baru sebelum reset, migrasi ID, generator, trigger, dan verifikasi selesai.

Format nomor invoice `KOS-YYYYMM-nnn` berlaku untuk invoice baru sesuai keputusan terbaru. Zona waktu, kompatibilitas snapshot historis, dan hasil rehearsal tetap harus disetujui sebelum migration difinalkan.

## 2. Struktur dan data yang diverifikasi

Semua primary key yang masuk cakupan bertipe `VARCHAR(50)` dan tabelnya InnoDB. Tidak diperlukan perubahan tipe kolom untuk prefix yang diusulkan.

| Tabel | Jumlah saat diperiksa | Primary key saat ini | Target/usulan |
|---|---:|---|---|
| `admin` | 3 | `id_admin` | `ADMnnn` |
| `customer` | 5 | `id_customer` | `PHNnnn` |
| `detail_sewa` | 5 | `id_sewa` | `SWAnnn` |
| `reservasi` | 1 | `id_reservasi` | `RSVnnn` |
| `keluhan` | 1 | `id_keluhan` | `PRBnnn` |
| `pembayaran` | 5 | `id_pembayaran` | `TAGnnn`; nilai `kode_tagihan` yang sama tetap dipertahankan |
| `invoice` | 5 | `id_invoice` | `INVnnn` |
| `pesan_kontak` | 2 | `id_pesan` | `MSGnnn` |
| `pengumuman` | 0 | `id_pengumuman` | `ANNnnn` |
| `invoice_snapshot` | 4 | `id_invoice` | Ikuti mapping `invoice.id_invoice` |
| `invoice_snapshot_correction` | 0 | `id_koreksi` auto-increment | PK tidak berubah; FK `id_invoice`/`id_admin` ikut mapping |
| `invoice_pdf_version` | 4 | `id_versi_pdf` auto-increment | PK tidak berubah; FK `id_invoice`/`id_admin` ikut mapping |

Counter `kosans_id_sequence` yang ada: `tagihan=5`, `invoice=5`. `tagihan` akan mengalokasikan `pembayaran.id_pembayaran` dan nilai alias `kode_tagihan` dengan satu nilai TAG per pembayaran; generator harus memanggil allocator sekali dan memakai hasil yang sama untuk kedua kolom. Dengan kondisi saat audit, alokasi berikutnya adalah `TAG006`, tetapi cutover wajib menghitung ulang suffix maksimum dan mempertahankan watermark yang lebih tinggi agar nomor terpakai tidak digunakan ulang. `invoice` tetap dipakai untuk `kode_invoice` (`INC`), terpisah dari PK invoice (`INV`) dan nomor bulanan (`KOS`). Nilai `tagihan=5` sama dengan suffix maksimum data saat diperiksa.

Saat pemeriksaan terdapat 4 snapshot (3 `Tidak lengkap`, 1 `Lengkap`), 4 baris versi PDF, dan satu invoice dengan `file_pdf` kosong. Itu adalah kondisi historis saat audit, bukan angka tetap untuk preflight migrasi.

Nilai pembayaran/invoice dan mapping pada bagian berikut adalah kondisi **sebelum reset**. Semua row pembayaran/invoice/snapshot/koreksi/versi yang disebut di sini dijadwalkan untuk dihapus; bukan data target migrasi ID setelah reset.

Audit PDF read-only menemukan 4 pointer `invoice.file_pdf` dan 4 baris versi PDF untuk 5 invoice; pointer/versi tersimpan di database, tetapi keberadaan fisik dan SHA-256 file **belum dapat diverifikasi** pada proses ini. `KOSANS_PRIVATE_UPLOAD_DIR` tidak disetel dan direktori penyimpanan privat default tidak tersedia untuk resolver CLI. Ini bukan bukti file telah hilang. Tidak ada file yang dibuka untuk ditulis, dipindah, atau dihapus.

### Mapping deterministik dari data saat pemeriksaan

Aturan umum: urutkan ID lama dengan byte order (`ORDER BY BINARY old_id`); pertahankan ID yang sudah tepat dalam format target jika ada; berikan nomor berikutnya setelah suffix target tertinggi kepada ID lama lainnya. Format minimum tiga digit dan boleh bertambah menjadi empat digit atau lebih.

Pengecualian pembayaran: gunakan alias unik `kode_tagihan` yang telah ada untuk menentukan target PK, diurutkan berdasarkan suffix numerik TAG lalu `BINARY id_pembayaran`. Ini mempertahankan pasangan alias yang sudah digunakan dan menghindari pemetaan sebuah PK ke TAG milik pembayaran lain. Jangan mengurutkan ulang pembayaran berdasarkan ID lama karena akan membuat target TAG bertabrakan lintas baris dengan nilai `kode_tagihan` yang dipertahankan. Saat pemeriksaan semua ID pembayaran masih legacy, sedangkan semua alias valid, unik, berurutan TAG001–TAG005, dan satu-ke-satu.

#### Admin

| ID lama | ID baru | Referensi yang ikut |
|---|---|---|
| `ADM-001` | `ADM001` | pembayaran konfirmasi, koreksi snapshot, versi PDF |
| `ADM-002` | `ADM002` | referensi admin lain bila kelak ada |
| `ADM-003` | `ADM003` | referensi admin lain bila kelak ada |

#### Penghuni

| ID lama | ID baru |
|---|---|
| `KS-142549` | `PHN001` |
| `KS-206872` | `PHN002` |
| `KS-210265` | `PHN003` |
| `KS-67fa1d2b66215c220b9651e7ca5de7ee` | `PHN004` |
| `KS-9d815965bfc12ab6599614da653d4b5d` | `PHN005` |

#### Sewa

| ID sewa lama | ID sewa baru | ID penghuni lama -> baru | `id_kamar` |
|---|---|---|---|
| `SW-0260dd3364ca3393f320afb63260a557` | `SWA001` | `KS-67fa1d2b66215c220b9651e7ca5de7ee` -> `PHN004` | `KMR-A004` (tetap) |
| `SW-142549` | `SWA002` | `KS-142549` -> `PHN001` | `KMR-A001` (tetap) |
| `SW-206872` | `SWA003` | `KS-206872` -> `PHN002` | `KMR-C015` (tetap) |
| `SW-210265` | `SWA004` | `KS-210265` -> `PHN003` | `KMR-B001` (tetap) |
| `SW-2527d24f6f185430b8d9f25363641c1e` | `SWA005` | `KS-9d815965bfc12ab6599614da653d4b5d` -> `PHN005` | `KMR-A003` (tetap) |

#### Reservasi dan keluhan

| Tabel | ID lama | ID baru | Referensi penghuni lama -> baru |
|---|---|---|---|
| `reservasi` | `RSV-1796214388` | `RSV001` | `KS-210265` -> `PHN003` |
| `keluhan` | `KLH-1796444003` | `PRB001` | `KS-67fa1d2b66215c220b9651e7ca5de7ee` -> `PHN004` |

#### Pembayaran: ID baru mengikuti alias yang dipertahankan

| `id_pembayaran` lama | `id_pembayaran` baru | `kode_tagihan` tetap (alias) |
|---|---|---|
| `INV-f6477d1a3aa7a069095521c76d7688f4` | `TAG001` | `TAG001` |
| `INV-a41a5678882485f76c007fe54aec513d` | `TAG002` | `TAG002` |
| `INV-cedac33457c47d8039420c60505b2a2a` | `TAG003` | `TAG003` |
| `INV-7dc12cf5f3aefd7d8c743b76a2ab0491` | `TAG004` | `TAG004` |
| `INV-27f3cbf33d7f791e702c07df9cf86a53` | `TAG005` | `TAG005` |

Audit read-only menemukan 5 baris, 5 ID unik, 5 kode unik, tanpa kode kosong; seluruhnya cocok satu-ke-satu. Unique index `uq_pembayaran_kode_tagihan` aktif. Lima target baru sama dengan alias pada baris masing-masing; kecocokan dua kolom pada baris yang sama disengaja, bukan benturan lintas baris.

#### Invoice internal

Urutan mapping memakai byte order ID lama, bukan nomor invoice, tanggal pembayaran, atau kode tampilan.

| `id_invoice` lama | `id_invoice` baru | `kode_invoice` (tetap) | Pembayaran (`id_pembayaran` lama -> baru) | PDF pointer saat audit | Snapshot |
|---|---|---|---|---|---|
| `INVPDF-17a3369f459662fb7b49f4e27babf3b7` | `INV001` | `INC004` | `INV-7dc12cf5f3aefd7d8c743b76a2ab0491` -> `TAG004` | Ada | Ada |
| `INVPDF-383320f420b08e5500ace6667c56fddd` | `INV002` | `INC001` | `INV-f6477d1a3aa7a069095521c76d7688f4` -> `TAG001` | Kosong | Tidak ada |
| `INVPDF-563e4accb483020f6be8ce14f7a21b43` | `INV003` | `INC002` | `INV-a41a5678882485f76c007fe54aec513d` -> `TAG002` | Ada | Ada |
| `INVPDF-c9043809498d919c50fdefbf218c589c` | `INV004` | `INC005` | `INV-27f3cbf33d7f791e702c07df9cf86a53` -> `TAG005` | Ada | Ada |
| `INVPDF-eb55587c335d9e2051824642c4c60f6a` | `INV005` | `INC003` | `INV-cedac33457c47d8039420c60505b2a2a` -> `TAG003` | Ada | Ada |

`nomor_invoice` dan nilai yang tersalin ke snapshot tidak ditampilkan ulang di mapping ini karena harus tetap persis seperti sumber. `kode_invoice` (`INCnnn`), `id_invoice` (`INVnnn`), dan `nomor_invoice` (`KOS-...`) adalah tiga kolom berbeda.

#### Pesan dan pengumuman

| Tabel | ID lama | ID baru |
|---|---|---|
| `pesan_kontak` | `MSG-179621364936` | `MSG001` |
| `pesan_kontak` | `MSG-179621368355` | `MSG002` |

Tidak ada baris `pengumuman`; counter target awal adalah 0 dan ID pertama setelah cutover adalah `ANN001`.

Mapping di atas adalah snapshot pemeriksaan, bukan daftar yang boleh dipakai tanpa validasi ulang. Saat migrasi benar-benar direncanakan, mapping wajib dibuat ulang dari salinan database terkini dan dibandingkan dengan jumlah baris terkini.

## 3. Relasi database yang terdampak

Foreign key dan aturan yang ditemukan:

| Kolom anak | Referensi | ON UPDATE | ON DELETE | Perlakuan rancangan |
|---|---|---|---|---|
| `detail_sewa.id_customer` | `customer.id_customer` | RESTRICT | RESTRICT | Drop sementara, remap eksplisit, buat kembali |
| `reservasi.id_customer` | `customer.id_customer` | CASCADE | CASCADE | Drop sementara, remap eksplisit, buat kembali |
| `keluhan.id_customer` | `customer.id_customer` | CASCADE | CASCADE | Drop sementara, remap eksplisit, buat kembali |
| `pembayaran.id_sewa` | `detail_sewa.id_sewa` | CASCADE | CASCADE | Drop sementara, remap eksplisit, buat kembali |
| `pembayaran.id_admin_konfirmasi` | `admin.id_admin` | CASCADE | SET NULL | Drop sementara, remap eksplisit, buat kembali |
| `invoice.id_pembayaran` | `pembayaran.id_pembayaran` | CASCADE | RESTRICT | Remap eksplisit ke TAG melalui mapping pembayaran |
| `invoice_snapshot.id_invoice` | `invoice.id_invoice` | CASCADE | RESTRICT | Remap ke ID invoice baru |
| `invoice_snapshot_correction.id_invoice` | `invoice_snapshot.id_invoice` | CASCADE | RESTRICT | Remap jika ada baris |
| `invoice_snapshot_correction.id_admin` | `admin.id_admin` | CASCADE | RESTRICT | Remap jika ada baris |
| `invoice_pdf_version.id_invoice` | `invoice.id_invoice` | CASCADE | RESTRICT | Remap |
| `invoice_pdf_version.id_admin` | `admin.id_admin` | CASCADE | SET NULL | Remap jika tidak NULL |

`invoice_snapshot.id_pembayaran` adalah referensi historis tanpa FK; seluruh 4 snapshot yang ada saat audit sama dengan PK pembayaran live. Kolom ini tidak termasuk FK dan tidak boleh diubah otomatis. Tidak ada baris koreksi saat audit; kolom `nilai_lama`/`nilai_baru` menyimpan JSON, tetapi API koreksi saat ini tidak mengizinkan koreksi `id_pembayaran`. Snapshot dan PDF tetap menyimpan ID lama, sehingga kebijakan kompatibilitas merupakan prasyarat sebelum rekey pembayaran.

Kolom `detail_sewa.id_kamar` -> `kamar.id_kamar` dan `kamar.id_jenis_kos` -> `jenis_kos.id_jenis_kos` tidak masuk mapping atau update. Tabel kamar dan jenis kos tidak boleh diubah.

Index unik yang perlu dipertahankan mencakup PK tiap tabel, `pembayaran.kode_tagihan`, serta `invoice.id_pembayaran`, `invoice.nomor_invoice`, `invoice.kode_invoice`, `invoice_snapshot.nomor_invoice`, revisi koreksi per invoice, dan path PDF versi. `id_koreksi` dan `id_versi_pdf` auto-increment tidak direkey.

## 4. Strategi teknis yang diusulkan

1. **Maintenance window dan backup.** Hentikan seluruh penulisan dari website, API, job, dan proses admin. Buat backup konsisten dari database terkini dengan triggers, lalu restore dan cocokkan struktur serta jumlah data di database salinan sebelum menjalankan migrasi apa pun.
2. **Mapping permanen.** Buat tabel audit `kosans_id_migration_map` tanpa FK, berisi `migration_key`, `entity`, `old_id`, `temporary_id`, `new_id`, dan waktu mapping. Untuk proposal ini gunakan `migration_key='id_rekey_20261209'`. Unique key pada `(migration_key, entity, old_id)` dan `(migration_key, entity, new_id)`. Simpan hingga masa rollback ditutup.
3. **Bangun mapping deterministik.** Pakai `ROW_NUMBER() OVER (ORDER BY BINARY old_id)` untuk entitas umum. Untuk pembayaran, mapping target mengikuti `kode_tagihan` existing (suffix numerik, lalu byte order ID lama); gagal-kan preflight jika alias tidak unik/canonical, mapping tidak satu-ke-satu, atau target berbenturan dengan alias milik baris lain.
4. **Jangan gunakan `FOREIGN_KEY_CHECKS=0`.** Hapus sementara hanya FK yang berubah, lalu perbarui semua kolom terkait secara eksplisit. Gunakan dua tahap: semua PK lama ke temporary ID unik, semua referensi lama ke temporary ID, lalu temporary ID ke ID baru dan referensi temporary ke ID baru. Ini menghindari benturan ketika nilai lama dan baru beririsan.
5. **Trigger append-only invoice.** Trigger `BEFORE UPDATE` pada `invoice_snapshot`, `invoice_snapshot_correction`, dan `invoice_pdf_version` menolak update ID. Rancangan harus sementara melepas hanya trigger UPDATE tersebut selama remap key, dalam maintenance window, lalu membuatnya kembali dengan definisi yang sama. Trigger `BEFORE DELETE` tetap aktif. Sebelum dan sesudah, bandingkan semua kolom historis selain FK/PK yang dipetakan, jumlah baris, path, dan hash PDF.
6. **Pulihkan seluruh FK dan unique index** dengan aturan ON UPDATE/DELETE yang sama seperti kondisi awal. Jangan buka aplikasi jika ada FK yang gagal dibuat atau pemeriksaan yatim tidak nol.
7. **Counter.** Pertahankan sequence `tagihan` untuk ID pembayaran TAG dan alias `kode_tagihan`; sebelum cutover pastikan watermark tidak lebih kecil dari suffix maksimum pada ID target maupun kode existing. `api/id_sequence.php` telah memakai upsert atomik InnoDB dan `LAST_INSERT_ID()`. Setelah cutover alokasikan sekali lalu tulis nilai yang sama ke kedua kolom. Sequence `invoice` tetap mengalokasikan kode tampilan INC. Tambahkan namespace terpisah untuk PK baru: `admin`, `customer`, `detail_sewa`, `reservasi`, `keluhan`, `invoice_pk`, `pesan_kontak`, `pengumuman`.
8. **Nomor invoice baru.** Setelah ada persetujuan, gunakan counter terpisah per bulan, misalnya sequence name `invoice_no_YYYYMM`, untuk membuat `KOS-YYYYMM-nnn`. Seed dari nomor format baru yang sudah ada per bulan; jangan menghitung atau mengubah nomor historis berformat lama. Tetapkan timezone penerbitan secara eksplisit (usulan: `Asia/Jakarta`) sebelum implementasi.
9. **Cutover aplikasi dan sesi.** Deploy generator/query yang kompatibel saat maintenance masih aktif. Hapus sesi PHP lama dan `sessionStorage` agar admin/penghuni login ulang dengan ID baru. Buka kembali website hanya setelah smoke test read-only dan insert uji pada salinan berhasil.

MariaDB melakukan implicit commit pada DDL; satu transaksi SQL tidak dapat menjadi rollback penuh. Karena itu, maintenance freeze, backup terverifikasi, mapping permanen, dan skrip rollback eksplisit adalah prasyarat.

## 5. Urutan eksekusi setelah persetujuan

1. Ambil backup saat ini; restore pada schema uji baru dan verifikasi tabel, row counts, FK, index, triggers, file pointers, serta hash.
2. Freeze writes; simpan baseline count dan hash/ekspor kolom historis.
3. Generate mapping; periksa cakupan satu-ke-satu, duplikasi, prefix, suffix, dan collision case-insensitive.
4. Siapkan backup pemulihan dan pastikan skrip rollback memuat mapping yang sama.
5. Drop FK yang terdampak dan trigger UPDATE invoice history sesuai rencana.
6. Remap PK dan FK dua tahap dengan temporary ID; `pembayaran.id_pembayaran` dan `invoice.id_pembayaran` mengikuti mapping TAG, sementara `kode_tagihan` tetap. Jangan mengubah kolom kamar/jenis kos, kode invoice, nomor invoice historis, status, isi snapshot, atau file. **Jangan lanjutkan rekey pembayaran sebelum konflik snapshot historis di bagian 1 mendapat kebijakan yang diuji.**
7. Pulihkan FK, index, trigger, dan seed counter.
8. Jalankan validasi lengkap di database salinan. Uji rollback di salinan terpisah.
9. Baru setelah hasil uji disetujui, rencanakan cutover produksi dengan backup baru; file draft saat ini tidak untuk digunakan.

## 6. Validasi sebelum dan sesudah

Sebelum:

- Hitung semua tabel cakupan dan pastikan mapping mencakup setiap PK tepat sekali.
- Pastikan `id_baru` unik, valid terhadap format prefix, tidak bertabrakan secara case-insensitive dengan ID lain di tabel yang sama, dan tidak mengubah ID canonical yang sudah ada.
- Catat seluruh FK/index/triggers/ON UPDATE/ON DELETE serta nilai `id_kamar` dan `id_jenis_kos`.
- Catat relasi invoice-pembayaran, nomor/kode invoice, snapshot, PDF pointer, versi, dan hash. Periksa file yang kosong/tidak ada tanpa membuat atau memperbaikinya.
- Pastikan counter lebih besar atau sama dengan suffix maksimum yang sudah dialokasikan.

Sesudah:

- Jumlah baris per tabel sama dengan baseline; tidak ada PK duplikat atau FK yatim.
- `id_customer`, `id_sewa`, `id_reservasi`, `id_keluhan`, `id_pembayaran`, `id_invoice`, `id_pesan`, dan `id_pengumuman` sesuai mapping.
- Semua `id_kamar`, `id_jenis_kos`, isi kamar, dan seluruh referensinya identik dengan baseline.
- Relasi reservasi/keluhan ke penghuni, sewa ke penghuni/kamar, pembayaran ke sewa/admin, serta invoice ke pembayaran sama secara semantik.
- `pembayaran.id_pembayaran` sesuai mapping TAG; `kode_tagihan` tetap dan sama dengan ID baru pada baris yang sama. `invoice.kode_invoice`, `nomor_invoice` historis, `file_pdf`, status dan field bisnis snapshot harus tetap.
- Semua `invoice.id_pembayaran` cocok dengan pembayaran hasil mapping. Ketidakcocokan antara `invoice_snapshot.id_pembayaran` historis dan PK baru menjadi blocker sampai solusi kompatibilitas disepakati; jangan sekadar mengabaikan pemeriksaan generator.
- `invoice_snapshot.id_invoice`, relasi versi/koreksi, dan admin actor cocok dengan mapping. Jumlah snapshot, koreksi, dan versi tetap sama.
- Path PDF dan SHA-256 per file sama sebelum/sesudah; tidak ada file dibuat, dipindah, atau dihapus.
- Counter `tagihan` menghasilkan suffix tepat berikutnya dalam uji berulang dan multi-koneksi serta menulis ID/alias sama; kode invoice INC tetap memakai sequence lama.
- Nomor invoice baru memakai pola bulanan, counter terpisah untuk setiap bulan, dan tidak mengubah nomor historis.

## 7. Rollback

Rollback hanya di database salinan sebelum produksi, atau di maintenance window sebelum aplikasi dibuka kembali:

1. Gunakan mapping permanen yang sama; jangan mencoba membalik ID dengan mengurutkan ulang.
2. Drop FK yang terdampak dan trigger UPDATE history sementara sesuai definisi.
3. Jalankan dua tahap kebal benturan dari `new_id` ke `temporary_id`, lalu `temporary_id` ke `old_id`, termasuk semua kolom referensi.
4. Pulihkan FK, trigger, dan index sesuai baseline. Rollback ID pembayaran memakai mapping terpelihara; pertahankan `kode_tagihan` dan watermark sequence agar TAG yang sudah pernah dialokasikan tidak digunakan ulang. Jangan menghapus riwayat atau file.
5. Cocokkan seluruh baseline count/referensi dan file SHA-256 sebelum membuka aplikasi.
6. Jika rollback gagal, pertahankan maintenance mode dan pulihkan backup tervalidasi. Jangan memulihkan backup setelah ada penulisan aplikasi baru.

## 8. File aplikasi yang perlu ditinjau untuk tahap implementasi

Belum ada file aplikasi yang diubah pada tahap rancangan ini.

- `api/id_sequence.php`: allocator TAG saat ini sudah atomik; alokasikan satu TAG untuk PK pembayaran dan alias. Pisahkan sequence `invoice` (INC), `invoice_pk` (INV), dan `invoice_no_YYYYMM` (KOS).
- `api/admin.php`: generator penghuni/sewa/pengumuman dan payment; ganti ID acak payment dengan satu hasil allocator TAG untuk `id_pembayaran` serta `kode_tagihan`.
- `api/portal.php`: generator reservasi/keluhan dan pemakaian ID penghuni/sesi.
- `api/kontak.php`: generator pesan kontak.
- `api/invoice_service.php`: generator PK invoice baru, nomor bulanan untuk invoice baru, snapshot, dan referensi ID admin; jangan mengubah historical snapshot/PDF.
- `api/admin_support.php`: validasi ID string/prefix dan batas panjang.
- `api/login.php`, `api/auth.php`, `masuk.html`: login, session ID dan data `sessionStorage`.
- `api/invoice.php`: otorisasi invoice berdasarkan ID penghuni/admin.
- `admin.js`, `portal.js`: pastikan ID tetap string, tidak hard-code prefix lama, dan kode tampilan TAG/INC tidak tertukar dengan PK.
- `api/kamar.php`: smoke test join dinamis penghuni/kamar; ID kamar tetap.
- `scripts/backfill_invoice_snapshots.php`, `scripts/reconcile_invoice_files.php`: audit kompatibilitas ID; jangan menjalankan backfill saat migrasi.

Pemeriksaan sumber menemukan tidak ada penggunaan `localStorage` untuk ID; `masuk.html` menyimpan objek admin/profil penghuni di `sessionStorage`. Semua session lama tetap harus diakhiri setelah cutover.

### Audit penggunaan pembayaran

- `api/admin.php`: API mengembalikan `p.id_pembayaran AS id` dan `p.kode_tagihan AS display_id`; aksi konfirmasi/tolak memakai `id`. Generator saat ini membuat PK acak `INV-...` dan memanggil allocator `TAG` terpisah untuk alias.
- `api/id_sequence.php`: whitelist `tagihan -> TAG` dan `invoice -> INC`; allocator menggunakan upsert InnoDB dengan `LAST_INSERT_ID()` secara atomik. Revisi aplikasi kelak harus memakai satu hasil alokasi TAG untuk kedua kolom.
- `api/portal.php`: respons tagihan memakai PK sebagai `id` dan `kode_tagihan` sebagai `display_id`; perubahan metode/pembayaran mencari baris berdasarkan PK.
- `admin.js`: ID pembayaran dari `b.id` dipakai untuk konfirmasi, penolakan, retry invoice; `display_id` ditampilkan pada tabel dan ekspor.
- `portal.js`: aksi QRIS/Offline dan konfirmasi mengirim `bill.id`; `display_id` tampil pada riwayat, ringkasan modal, dan pesan offline. HTML tidak menyimpan ID pembayaran langsung.
- `api/invoice.php` dan `api/invoice_service.php`: join invoice-pembayaran memakai `id_pembayaran`; service menyalin ID ke snapshot, membandingkan nilai snapshot dengan FK live saat regenerasi, dan template PDF mencetak ID pembayaran.
- `database/migrations/20261207_sequential_display_codes.sql`: membuat/seed sequence `tagihan`, mengisi `kode_tagihan`, dan memberi unique index pada alias; migration ini sudah diterapkan dan tidak boleh dijalankan ulang.
- `database/migrations/20261208_invoice_snapshot.sql`: `invoice_snapshot.id_pembayaran` adalah kolom historis tanpa FK. `scripts/backfill_invoice_snapshots.php` juga membaca/membandingkan ID dari PDF.
- `invoice_snapshot_correction` tidak memiliki FK langsung ke pembayaran; API koreksi saat ini tidak mengizinkan `id_pembayaran`. `invoice_pdf_version` berelasi ke invoice, bukan langsung ke pembayaran.
- `masuk.html` menggunakan `sessionStorage` untuk profil/sesi admin/penghuni, bukan ID pembayaran; tidak ditemukan `localStorage` untuk ID. Server memuat ulang ID transaksi dari database.
- `README.txt` menyebut TAG sebagai kode tampilan dan perlu diperbarui saat implementasi, agar tidak bertentangan dengan keputusan PK baru.

## 9. Risiko dan keputusan yang masih dibutuhkan

1. Reset dan penghapusan data percobaan belum dijalankan; jangan pakai mapping pembayaran/invoice pra-reset untuk migrasi.
2. Backup DB terkini dan salinan file PDF belum dibuat atau diverifikasi-pulih; bukti fisik PDF juga belum dapat diakses dari resolver saat audit.
3. Tentukan zona waktu penerbitan invoice untuk sequence bulanan.
4. Tentukan penanggung jawab provisioning admin baru karena tidak ada endpoint pembuatan admin di aplikasi saat ini.
5. Rehearsal menunggu reset terencana, backup yang restore-tested, akses ke direktori PDF, dan schema uji yang tervalidasi.

## 10. Kesiapan database salinan

Belum ditemukan database salinan yang cocok untuk rehearsal:

- `kosans_backup_verify_20261208` gagal dibaca karena tabel InnoDB tidak tersedia di engine.
- `kosans_backup_verify_retry_20261208` tidak sama dengan `kosans`: misalnya hanya 4 pembayaran, 4 invoice, 0 snapshot, 0 versi PDF, 2 keluhan, dan 3 pesan; database terkini saat pemeriksaan memiliki 5 pembayaran, 5 invoice, 4 snapshot, 4 versi PDF, 1 keluhan, dan 2 pesan.
- File `kosans_pre_invoice_snapshot_20261208.sql` adalah backup pra-snapshot dan tidak memuat tabel snapshot/riwayat yang sekarang ada.
- Schema `basis_data_kosans` bukan salinan valid; beberapa tabel cakupan tidak ada dan yang diperiksa kosong.

Karena itu mapping non-keuangan cukup untuk **review arsitektur**, tetapi **belum siap untuk rehearsal migrasi**. Reset data percobaan harus selesai lebih dahulu, lalu dibutuhkan salinan database terkini yang restore-tested dan akses penyimpanan PDF untuk memverifikasi backup/hash. Tidak ada dump atau schema uji baru dibuat dalam tahap ini.
