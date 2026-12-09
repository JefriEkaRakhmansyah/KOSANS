# Rancangan Reset Data Invoice dan Pembayaran Percobaan KOSAN'S

Status: rancangan saja. Tidak ada SQL yang dijalankan dan tidak ada data/file yang dihapus.
Basis audit: database `kosans`, MariaDB 10.4.32, SELECT read-only pada 2026-12-09.

Draft reset [SQL](./20261209_invoice_payment_reset.sql.draft) dan [pemulihan](./20261209_invoice_payment_reset_restore.sql.draft) pendamping berakhiran `.sql.draft`; seluruh baris SQL di dalamnya dikomentari agar tidak dapat dijalankan secara tidak sengaja. Dokumen ini menjadi urutan otoritatif untuk reset percobaan sebelum migrasi ID.

## 1. Keputusan dan batas cakupan

Data berikut dinyatakan percobaan dan diizinkan untuk dihapus **setelah backup database dan PDF terbaru berhasil dibuat serta dipulihkan/ diverifikasi**:

- seluruh baris `invoice`, `pembayaran`, `invoice_snapshot`, `invoice_snapshot_correction`, `invoice_pdf_version`;
- seluruh PDF invoice lama yang ditemukan dalam inventaris direktori privat invoice, termasuk berkas yatim yang tidak lagi direferensikan database;
- nilai counter transaksi terkait, tanpa menghapus tabel `kosans_id_sequence`.

Data yang wajib dipertahankan: `admin`, `customer`, `detail_sewa`, `kamar`, `jenis_kos`, `reservasi`, `keluhan`, `pesan_kontak`, `pengumuman`, tabel dan struktur lain di luar daftar penghapusan. Tidak ada penghapusan tabel, perubahan struktur, atau perubahan pada `kamar.id_kamar`, `jenis_kos.id_jenis_kos`, maupun FK ke kedua ID tersebut.

Dokumen lama [rancangan ID pra-reset](./20261209_id_rekey_design.md) memuat inventaris dan mapping pembayaran/invoice sebelum reset. Jangan memakai mapping record percobaan tersebut sebagai target migrasi setelah reset. Setelah reset, pembayaran/invoice baru dibuat dari sequence bersih.

## 2. Pemeriksaan database read-only

| Tabel | Baris saat audit | Catatan |
|---|---:|---|
| `pembayaran` | 5 | 5 status `Lunas`; 5 ID unik dan 5 `kode_tagihan` unik |
| `invoice` | 5 | 4 `file_pdf` terisi, 1 kosong |
| `invoice_snapshot` | 4 | 3 `Tidak lengkap`, 1 `Lengkap` |
| `invoice_snapshot_correction` | 0 | Tetap termasuk cakupan reset |
| `invoice_pdf_version` | 4 | Satu riwayat versi untuk setiap pointer PDF |

Tabel `detail_sewa` tidak memiliki kolom status tagihan/pembayaran. Kolom bisnisnya mencakup `status`, `tanggal_masuk`, `tanggal_keluar` dan relasi customer/kamar. Nilai status sewa saat audit: 3 `Aktif`, 2 `Selesai`. Penghapusan pembayaran **tidak boleh mengubah** nilai status sewa ini. Tidak ada aturan untuk mengubah status otomatis.

### FK yang terkait

| FK | Relasi | ON UPDATE | ON DELETE | Perlakuan |
|---|---|---|---|---|
| `fk_invoice_pembayaran` | `invoice.id_pembayaran` -> `pembayaran.id_pembayaran` | CASCADE | RESTRICT | Hapus invoice dahulu, lalu pembayaran; FK tetap aktif |
| `fk_invoice_snapshot_invoice` | `invoice_snapshot.id_invoice` -> `invoice.id_invoice` | CASCADE | RESTRICT | Hapus snapshot sebelum invoice |
| `fk_invoice_snapshot_correction_snapshot` | `invoice_snapshot_correction.id_invoice` -> `invoice_snapshot.id_invoice` | CASCADE | RESTRICT | Hapus koreksi sebelum snapshot |
| `fk_invoice_snapshot_correction_admin` | `invoice_snapshot_correction.id_admin` -> `admin.id_admin` | CASCADE | RESTRICT | Record koreksi dihapus; admin tetap |
| `fk_invoice_pdf_version_invoice` | `invoice_pdf_version.id_invoice` -> `invoice.id_invoice` | CASCADE | RESTRICT | Hapus versi PDF sebelum invoice |
| `fk_invoice_pdf_version_admin` | `invoice_pdf_version.id_admin` -> `admin.id_admin` | CASCADE | SET NULL | Record versi dihapus; admin tetap |
| `fk_pembayaran_sewa` | `pembayaran.id_sewa` -> `detail_sewa.id_sewa` | CASCADE | CASCADE | Hapus pembayaran; sewa sebagai parent dipertahankan |
| `fk_pembayaran_admin_konfirmasi` | `pembayaran.id_admin_konfirmasi` -> `admin.id_admin` | CASCADE | SET NULL | Hapus pembayaran; admin dipertahankan |

`invoice_snapshot.id_pembayaran` adalah kolom historis tanpa FK. Ia akan terhapus bersama snapshot. Foreign key tetap aktif selama reset; tidak diperlukan `FOREIGN_KEY_CHECKS=0` atau penghapusan FK.

### Trigger snapshot dan riwayat PDF

Terdapat enam trigger append-only:

- `trg_invoice_snapshot_no_update`, `trg_invoice_snapshot_no_delete`;
- `trg_invoice_snapshot_correction_no_update`, `trg_invoice_snapshot_correction_no_delete`;
- `trg_invoice_pdf_version_no_update`, `trg_invoice_pdf_version_no_delete`.

DELETE akan ditolak oleh tiga trigger `no_delete`. Draft hanya melepas tiga trigger tersebut sementara untuk reset yang telah disetujui. Trigger `no_update`, FK, index, dan tabel tidak dihapus. Trigger `no_delete` harus dibuat kembali dengan definisi yang sama segera setelah transaksi DELETE/sequence commit.

## 3. Sequence dan generator

Nilai saat audit: `kosans_id_sequence.tagihan=5` dan `kosans_id_sequence.invoice=5`.

- `tagihan` sekarang menghasilkan alias `kode_tagihan=TAG...`. Setelah reset, allocator ini harus menghasilkan satu TAG dan menulis nilai yang sama ke `pembayaran.id_pembayaran` serta `pembayaran.kode_tagihan`. Dengan kondisi audit, alokasi selanjutnya setelah reset bersih adalah `TAG001`.
- Sequence bernama `invoice` sekarang menghasilkan `kode_invoice=INC...`, bukan PK invoice. Pertahankan pemisahan kolom: `id_invoice` internal menggunakan namespace baru `invoice_pk` ber-prefix `INV`; sequence `invoice` tetap untuk `kode_invoice` `INC`. Reset keduanya ke 0 setelah data lama bersih, sehingga ID internal pertama `INV001` dan kode terpisah pertama `INC001`.
- `nomor_invoice` adalah nomor pengguna `KOS-YYYYMM-001`, berbeda dari `id_invoice` dan `kode_invoice`. Gunakan counter terpisah per bulan, misalnya `invoice_no_202612`; reset seluruh row counter bulanan yang ada ke 0 setelah invoice bersih. Baris bulan berjalan boleh dibuat atomik saat alokasi pertama. Zona waktu untuk memilih `YYYYMM` harus ditetapkan sebelum implementasi.
- Jangan menghapus tabel sequence atau row-nya. Reset counter menggunakan upsert/update atomik InnoDB. Jalankan hanya setelah hitungan seluruh tabel target nol; reset counter dilakukan dalam transaksi DML yang sama dengan penghapusan agar dapat di-rollback sebelum commit.

Nama `invoice` tidak boleh dialihkan begitu saja untuk membuat `INV`: allocator saat ini memberi `INC` untuk `kode_invoice`. Prefix serta fungsi sequence harus terpisah.

## 4. Urutan reset yang diusulkan

DDL DROP/CREATE trigger melakukan implicit commit di MariaDB. Karena itu pekerjaan dibagi menjadi gerbang DDL dan satu transaksi DML; jangan mengklaim bahwa seluruh proses bersifat satu transaksi.

1. Masuk maintenance mode dan hentikan semua write dari aplikasi, job, serta admin.
2. Buat backup database lengkap dan backup direktori invoice privat. Simpan di luar web root/repository. Jangan lanjut bila backup gagal dipulihkan atau PDF belum dapat diinventarisasi/hash.
3. Restore backup database ke schema uji baru dan bandingkan struktur, jumlah baris, FK, index, trigger, dan sequence. Verifikasi setiap file PDF yang dibackup dengan SHA-256 dan cocokkan dengan manifest.
4. Ambil baseline row count/ID untuk semua tabel yang akan dikosongkan dan tabel yang wajib dipertahankan. Ambil daftar unik `file_pdf` dari `invoice.file_pdf` dan `invoice_pdf_version.file_pdf`, lalu inventarisasi seluruh direktori privat untuk menemukan file yatim. Jangan mengandalkan wildcard di luar direktori invoice.
5. Pastikan seluruh FK aktif. Simpan definisi trigger; DROP hanya tiga trigger `no_delete` yang menghalangi pembersihan. Jangan DROP trigger `no_update`.
6. Dalam satu koneksi: `START TRANSACTION`; hapus berurutan `invoice_snapshot_correction`, `invoice_pdf_version`, `invoice_snapshot`, `invoice`, `pembayaran`. Jangan gunakan `TRUNCATE`.
7. Dalam transaksi yang sama, periksa seluruh lima tabel menjadi nol. Hanya jika nol, reset/upsert `tagihan`, `invoice`, `invoice_pk` ke 0 dan semua sequence `invoice_no_YYYYMM` ke 0. Jika pemeriksaan gagal, `ROLLBACK` dan pulihkan trigger.
8. Jika verifikasi DML berhasil, `COMMIT`. Buat kembali tiga trigger `no_delete` dengan definisi persis dari migration sumber. Pastikan keenam trigger, seluruh FK, serta index kembali ada.
9. Hanya setelah backup PDF terverifikasi dan database commit berhasil, hapus file PDF dalam direktori invoice berdasarkan inventaris yang telah diperiksa. File orphan pun dicakup hanya setelah dipastikan milik invoice percobaan. Verifikasi direktori sasaran kosong dan jangan sentuh folder/file lain.
10. Tetap dalam maintenance mode untuk migrasi ID entitas yang dipertahankan dan deploy generator baru. Jangan izinkan transaksi baru di sela reset dan cutover, agar tidak ada ID lama atau relasi baru yang tertinggal.
11. Jalankan validasi akhir, smoke test pada salinan, lalu buka aplikasi hanya setelah seluruh pemeriksaan lulus.

Jika proses berhenti setelah trigger di-DROP, jangan buka aplikasi: rollback DML bila masih ada transaksi, lalu buat kembali trigger dari definisi sumber dan verifikasi. Jika commit sudah terjadi tetapi pembuatan trigger gagal, tetap maintenance dan pulihkan definisi trigger; data baru tidak boleh ditulis tanpa perlindungan.

## 5. Backup dan pemulihan

### Backup sebelum reset

Belum ada backup terbaru yang dibuat atau restore-tested pada tahap ini. Tidak ditemukan dump database atau PDF di repository, dan direktori tujuan `C:\xampp\backup\kosans` tidak tersedia saat diperiksa. Backup pra-snapshot `kosans_pre_invoice_snapshot_20261208.sql` yang pernah ditemukan sebelumnya tidak mencakup struktur/data invoice terkini dan tidak boleh dipakai untuk reset ini. Empat PDF fisik sudah dapat diinventarisasi dan di-hash (lihat §6), tetapi belum disalin atau dipulihkan dari backup.

Rencana sebelum reset:

1. Dengan maintenance mode, buat dump konsisten MariaDB dari `kosans` (tabel InnoDB, data, schema, FK, index, dan triggers; sertakan routines/events bila digunakan). Contoh tujuan yang diusulkan, **belum dibuat**: `C:\xampp\backup\kosans\kosans_pre_invoice_payment_reset_20261209.sql`. Contoh bentuk perintah yang belum dijalankan: `mysqldump --single-transaction --routines --triggers --events --hex-blob kosans > C:\xampp\backup\kosans\kosans_pre_invoice_payment_reset_20261209.sql`.
2. Hitung SHA-256 dump; restore ke schema uji baru yang tidak menimpa `kosans`; cocokkan jumlah baris seluruh tabel, struktur, FK, index, triggers, dan sequence. Backup dianggap valid hanya setelah restore dan pemeriksaan lulus.
3. Backup seluruh direktori privat `invoices` (bukan hanya pointer DB) ke direktori backup terpisah; simpan manifest path, ukuran, SHA-256, serta invoice/version reference. Uji bahwa salinan dapat dibaca dan hash cocok.
4. Simpan dump dan backup PDF di luar web root, repository, dan direktori yang akan dibersihkan. Jangan commit backup atau manifest berisi data pribadi.

### Pemulihan

DELETE tidak dapat dibalik dengan SQL sederhana setelah commit. Pemulihan menggunakan backup tervalidasi:

1. Hentikan write dan masuk maintenance.
2. Restore dump ke schema pemulihan terpisah terlebih dahulu; jangan langsung menimpa database aktif.
3. Verifikasi data inti, relasi, sequence, FK, index, dan trigger di schema pemulihan.
4. Jika belum ada transaksi baru setelah reset dan pemilik menyetujui rollback penuh, pulihkan database backup secara terkontrol serta pulihkan PDF dari backup dengan hash yang cocok.
5. Jika sudah ada transaksi baru, jangan overwrite database aktif atau menimpa ID TAG/INV yang mungkin sudah dipakai. Pertahankan kedua schema dan lakukan rencana selective recovery/reconciliation terpisah yang disetujui; tidak ada auto-merge pada tahap ini.

Draft pemulihan SQL tidak mengandung DELETE invers atau INSERT rekaan. Ia hanya berisi checklist validasi; sumber data pemulihan adalah backup yang telah direstore.

## 6. Inventaris file PDF sebelum reset

Empat path unik direferensikan oleh `invoice.file_pdf` dan juga masing-masing tercatat pada `invoice_pdf_version`:

| Path relatif di storage privat | Invoice terkait |
|---|---|
| Path relatif di storage privat | Invoice terkait | Fisik | Bytes | SHA-256 |
|---|---|---:|---:|---|
| `invoices/INVPDF-17a3369f459662fb7b49f4e27babf3b7.pdf` | `INVPDF-17a3369f459662fb7b49f4e27babf3b7` | Ada | 26406 | `9BE4A8CFE04FE20304D957D108F649EB4284C970826C1B9145EF6EFA57480048` |
| `invoices/INVPDF-563e4accb483020f6be8ce14f7a21b43.pdf` | `INVPDF-563e4accb483020f6be8ce14f7a21b43` | Ada | 25831 | `4C933FFA7D8986171C857C33CF3FD14202E9740B430D839E1FD5F834F924CE0A` |
| `invoices/5d1a56a1f74ffb5d6c6dad3bffe47172.pdf` | `INVPDF-c9043809498d919c50fdefbf218c589c` | Ada | 26428 | `BF65710381E3949A0318A3D1E767C2C5E50AC6038B3A1C1EF299FB7852567D50` |
| `invoices/INVPDF-eb55587c335d9e2051824642c4c60f6a.pdf` | `INVPDF-eb55587c335d9e2051824642c4c60f6a` | Ada | 26416 | `52FE3768570DA6B813ACEB9E2041B5773DB51E2B40CE7DFD6F0439E183B04958` |

Invoice `INVPDF-383320f420b08e5500ace6667c56fddd` tidak memiliki pointer PDF maupun row versi PDF saat audit. Pemeriksaan read-only terhadap lokasi default hasil resolver di `api/admin_support.php` (`C:\xampp\kosans-private-uploads\invoices`) menemukan empat file di atas; seluruh empat file cocok dengan referensi database, tanpa file orphan atau subdirektori pada saat pemeriksaan. Hash SHA-256 dan ukuran file telah dibaca untuk inventaris, tetapi belum ada salinan backup PDF yang dibuat atau restore-tested. Daftar ini adalah inventaris saat audit; sebelum penghapusan, ulangi pemeriksaan dan buat/validasi backup terbaru. Tidak ada file yang dihapus atau diubah.

## 7. Dampak ke penyewaan dan dashboard

- `pembayaran.id_sewa` adalah child FK ke `detail_sewa.id_sewa`. Menghapus pembayaran tidak menghapus sewa; arah cascade hanya berlaku bila parent sewa dihapus, yang dilarang pada reset ini.
- Tidak ada kolom `status_tagihan`/`status_pembayaran` pada `detail_sewa`. Status sewa `Aktif`/`Selesai` tidak berubah otomatis. Data saat audit memiliki 3 sewa Aktif dan 2 Selesai; semua 5 payment test berstatus Lunas.
- API admin/penghuni memuat daftar tagihan melalui tabel pembayaran. Setelah reset, data pembayaran dan invoice kosong; ringkasan admin menghitung 0, tabel tagihan/riwayat invoice kosong, tetapi aksi membuat tagihan tetap ada.
- `portal.js` saat ini menampilkan nominal 0 dan status `Lunas / Kosong` ketika tidak ada bill. Ini berpotensi memberi kesan semua sudah lunas padahal belum ada tagihan; perubahan UI yang disarankan setelah reset adalah label eksplisit `Belum ada tagihan`, bukan mengubah status sewa.
- Tidak ada perubahan pada pembayaran offline/QRIS atau data penghuni/sewa dalam tahap rancangan.

## 8. Perubahan aplikasi yang perlu disiapkan setelah reset

Belum ada kode aplikasi yang diubah. Sebelum aplikasi menerima transaksi baru:

1. `api/admin.php`: gunakan allocator TAG sekali untuk `id_pembayaran` dan `kode_tagihan`; hentikan pembuatan PK acak `INV-...`.
2. `api/id_sequence.php`: pertahankan alokasi atomik InnoDB `LAST_INSERT_ID()`; tambah namespace `invoice_pk -> INV`; buat allocator bulanan `invoice_no_YYYYMM -> KOS-YYYYMM-nnn`. `tagihan -> TAG` tetap terpisah dari sequence `invoice -> INC`.
3. `api/invoice_service.php`: buat `id_invoice` internal berurutan `INV`, `kode_invoice` terpisah `INC` bila field tersebut tetap digunakan, dan `nomor_invoice` bulanan `KOS-YYYYMM-nnn`; tetapkan timezone sebelum membuat nomor. Jangan memakai satu sequence untuk ketiga format.
4. `api/admin.php`, `api/portal.php`, `api/invoice.php`, `admin.js`, `portal.js`: validasi/aksi harus memakai PK baru sebagai ID transaksi; kode tampilan tetap untuk display. Pastikan UI empty state tidak menandakan `Lunas` saat belum ada tagihan.
5. Audit `scripts/backfill_invoice_snapshots.php` dan `scripts/reconcile_invoice_files.php`; jangan menjalankan backfill pada data yang baru direset. Tentukan apakah mode dry-run/empty-state mereka menangani jumlah nol.
6. `script.js` memuat modal pembayaran prototipe statis dengan contoh VA/cash, bukan data DB invoice. Pastikan halaman produksi tidak menganggap data contoh tersebut sebagai transaksi yang baru dibuat; tidak perlu mengubah modul pembayaran pada tahap reset.
7. Perbarui [README.txt](../../README.txt) karena deskripsi saat ini menyebut TAG/INC sebagai kode tampilan dan PK tetap lama.
8. Migrasi ID login/session untuk admin/customer tetap perlu invalidasi sesi lama; tidak ada localStorage ID pembayaran yang ditemukan. Jangan mengubah ID kamar/jenis kos.

## 9. Rencana migrasi ID setelah reset

Reset hanya mengosongkan invoice/pembayaran beserta snapshot/PDF; struktur tabel dipertahankan. Selama maintenance berlanjut, rekey entitas yang tersisa dengan mapping ID dari database terkini dan urutan deterministik pada rancangan [migrasi ID](./20261209_id_rekey_design.md):

| Entitas | Target |
|---|---|
| `admin` | `ADM001...` |
| `customer` | `PHN001...` |
| `detail_sewa` | `SWA001...` |
| `reservasi` | `RSV001...` |
| `keluhan` | `PRB001...` |
| `pembayaran` | Tidak ada row lama setelah reset; generator baru memulai `TAG001` |
| `invoice.id_invoice` | Tidak ada row lama setelah reset; sequence PK baru memulai `INV001` |
| `invoice.kode_invoice` | Kode terpisah `INC001...` bila tetap dipakai |
| `invoice.nomor_invoice` | `KOS-YYYYMM-001...`, urutan baru per bulan |
| `pesan_kontak` | `MSG001...` |
| `pengumuman` | `ANN001...` |

Mapping record yang dipertahankan pada audit sebelumnya:

- `ADM-001` -> `ADM001`, `ADM-002` -> `ADM002`, `ADM-003` -> `ADM003`.
- `KS-142549` -> `PHN001`, `KS-206872` -> `PHN002`, `KS-210265` -> `PHN003`, `KS-67fa1d2b66215c220b9651e7ca5de7ee` -> `PHN004`, `KS-9d815965bfc12ab6599614da653d4b5d` -> `PHN005`.
- `SW-0260dd3364ca3393f320afb63260a557` -> `SWA001`, `SW-142549` -> `SWA002`, `SW-206872` -> `SWA003`, `SW-210265` -> `SWA004`, `SW-2527d24f6f185430b8d9f25363641c1e` -> `SWA005`.
- `RSV-1796214388` -> `RSV001`; `KLH-1796444003` -> `PRB001`.
- `MSG-179621364936` -> `MSG001`; `MSG-179621368355` -> `MSG002`.

Mapping tersebut harus dibuat ulang/di-diff terhadap database saat cutover. `pengumuman` saat audit kosong. `id_kamar`, `id_jenis_kos` dan seluruh referensinya tidak pernah dimasukkan mapping. Jangan membuka write baru di antara reset dan migrasi ID; jika transaksi baru dibuat, perlu mapping ulang termasuk transaksi tersebut.

## 10. Kesiapan dan risiko

Rancangan reset dan draft SQL disiapkan untuk review, bukan untuk dieksekusi. Belum siap dijalankan karena:

- tidak ada backup database terkini yang ditemukan atau restore-tested pada tahap ini;
- direktori PDF dapat diakses dan keempat file fisik cocok dengan pointer database serta hash-nya tercatat, tetapi backup PDF dan uji pemulihannya belum dilakukan;
- lokasi tujuan backup yang diusulkan belum tersedia;
- perubahan generator TAG/INV/KOS belum diimplementasikan dan diuji;
- definisi sequence `invoice` (INC) dan `invoice_pk` (INV) harus tetap terpisah, serta timezone untuk nomor bulanan perlu ditetapkan;
- MariaDB DDL trigger memiliki implicit commit; prosedur stop/restore trigger dan maintenance gate harus diuji di salinan database;
- pemulihan penuh setelah transaksi baru dibuat dapat menimpa data baru atau bertabrakan ID; jangan melakukan restore langsung tanpa keputusan recovery.

Tahap ini tidak membuat backup, tidak membuat schema uji, tidak menjalankan reset/migration/backfill, tidak mengubah file PDF, tidak mengubah aplikasi/database, dan tidak membuat commit/push.
