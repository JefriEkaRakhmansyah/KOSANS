KOSAN'S WEBSITE PROTOTYPE - REVISI 10

Cara menjalankan:
1. Ekstrak ZIP ke satu folder.
2. Buka index.html melalui Live Server.
3. Masuk sebagai Admin atau Penghuni menggunakan alur prototype yang tersedia.

Perubahan Revisi 8:
- Foto gedung tiga lantai dikurangi: hanya satu foto utama pada area Beranda masing-masing dashboard (portal penghuni dan dashboard admin).
- Foto gedung tidak lagi diulang pada setiap bagian menu atau pada bagian Kamar Saya.
- Area menu selain Beranda menggunakan heading visual bernuansa hijau-ivory, aksen garis, dan ornamen lingkaran agar halaman tetap hidup tanpa mengulang foto.
- Navigasi sidebar kiri tetap mengarah ke bagian yang dipilih pada satu halaman yang sama.
- Menu yang sedang dipilih diberi highlight hijau lebih terang, garis aksen, bayangan lembut, dan penanda aria-current. Highlight mengikuti posisi scroll dan juga berubah langsung saat menu diklik.
- Layout responsif untuk desktop dan ponsel tetap dipertahankan.

Perubahan Revisi 9:
- Username penghuni otomatis menggunakan nomor kamar, misalnya A-101.
- Admin dapat membuat penghuni sekaligus akun dan menetapkan password awal.
- Admin dapat membuat atau reset password melalui menu Akun & Password; penghuni diminta menghubungi admin jika ingin mengganti password.
- Profil penghuni menampilkan username dan nomor kamar sebagai informasi yang tidak dapat diedit sendiri.
- Katalog kamar menampilkan rincian tiap grade: fasilitas, luas kamar, ukuran kasur, lemari, meja, pendingin, harga, dan jumlah kamar kosong.
- Jumlah kamar kosong membaca data inventaris LocalStorage yang digunakan dashboard admin.
- Tombol detail membuka galeri kamar khusus grade terpilih, dengan foto besar, thumbnail, navigasi foto, dan rincian spesifikasi.
- Tambahan file catalog.js untuk interaksi katalog dan galeri.

Catatan penting:
- Data ukuran, fasilitas, foto, dan harga kamar pada katalog merupakan data contoh prototype yang dapat disesuaikan dengan kondisi kamar sebenarnya.
- Jumlah kamar kosong mengikuti data inventaris yang tersimpan pada browser yang sama. Untuk sinkronisasi antar perangkat dan penggunaan nyata, perlu backend/database bersama.
- Password pada prototype disimpan di LocalStorage dan belum aman untuk produksi. Implementasi nyata harus memakai backend, hashing password, autentikasi, dan HTTPS.

Catatan:
Ini tetap prototype frontend dengan LocalStorage. Untuk penggunaan operasional perlu backend, database, autentikasi aman, dan HTTPS.


Perubahan Revisi 10:
- Halaman Kontak menyediakan tombol chat langsung ke WhatsApp admin, selain kanal kontak lain.
- Formulir kontak mengubah data pengunjung menjadi pesan WhatsApp yang siap dikirim ke admin.
- Tautan WhatsApp pada footer halaman publik juga diarahkan ke WhatsApp admin.
- Nomor WhatsApp admin diatur terpusat melalui file contact-config.js.

PENTING SEBELUM DIGUNAKAN:
- Buka contact-config.js dan isi adminWhatsApp dengan nomor WhatsApp resmi admin dalam format internasional tanpa tanda +, spasi, atau strip.
- Contoh format: 62812XXXXXXXX (ganti dengan nomor asli admin).
- Nomor belum diisi karena belum diberikan, sehingga tombol akan menampilkan pemberitahuan sampai nomor resmi dimasukkan.


REVISI 11:
- Halaman Kontak menyediakan dua jalur: Chat Admin via WhatsApp dan Akses Dashboard Admin.
- Tombol Dashboard Admin membuka halaman masuk dengan pilihan role Admin otomatis terpilih.
- Login tetap diperlukan sebelum dashboard admin dibuka.
- Nomor WhatsApp admin tetap dikonfigurasi melalui contact-config.js.


REVISI 12 - PENGIRIMAN PESAN KONTAK KE DUA TUJUAN:
- Satu kali klik "Kirim Pesan via WhatsApp" menyimpan salinan pesan ke menu "Pesan Kontak" pada Dashboard Admin dan membuka WhatsApp admin dengan isi pesan yang sama.
- Admin dapat melihat pesan, menandai pesan sebagai dibaca, atau menghapusnya.
- Nomor WhatsApp admin harus diisi pada contact-config.js menggunakan format internasional tanpa +, spasi, atau strip (contoh 62812XXXXXXXX).
- Batasan prototype: inbox menggunakan LocalStorage sehingga pesan hanya dapat dilihat pada browser/perangkat yang sama. Untuk menerima pesan dari calon penghuni di perangkat berbeda secara online, perlu backend dan database/API.


REVISI 13 - LOGIN BERDASARKAN PERAN:
- Penghuni login menggunakan username nomor kamar dan password akun yang dibuat admin.
- Admin login menggunakan alamat email admin dan password admin.
- Pilihan peran ditampilkan sebelum kolom identitas; kolom identitas berubah menjadi email untuk Admin dan teks username untuk Penghuni.
- Catatan: validasi login admin pada prototype frontend ini belum memverifikasi kredensial ke server. Untuk autentikasi admin yang aman dan benar-benar membatasi akses dashboard, perlu backend/auth provider.


REVISI 14:
1. Menu Pembayaran Admin ditingkatkan menjadi tampilan invoice/tagihan, ringkasan lunas/belum lunas, tanggal jatuh tempo, dan pengingat admin untuk tagihan yang jatuh tempo dalam 7 hari atau terlambat.
2. Menu Profil Akun di Portal Penghuni dihapus. Data diri dikelola admin.
3. Form Tambah Penghuni mencakup nama, nomor HP/WhatsApp, kamar, password awal otomatis sesuai nomor kamar, foto KTP, dan dokumen pernyataan/perjanjian sewa. Username akun otomatis memakai nomor WhatsApp; bila kosong memakai nama.
4. Data Kamar menggunakan tab Grade A/B/C dan hanya menampilkan satu grade yang dipilih; tampilan awal Grade A.
5. Pengingat tagihan admin ditampilkan pada halaman Pembayaran dan ringkasan dashboard.
6. Tombol formulir Kontak Kami diubah menjadi "Kirim Pesan".
7. Status kamar dihitung ulang dari daftar penghuni setiap halaman admin dimuat, sehingga kamar kembali tersedia setelah penghuni dihapus.
8. Menu Pengaturan Kos dihapus.
Catatan keamanan: unggahan dokumen pada prototype disimpan di LocalStorage browser (maksimal 2 MB per file) dan bukan penyimpanan aman untuk dokumen identitas asli. Untuk operasional, pindahkan ke private storage/backend dengan akses terbatas.


REVISI 15 - AREA QR CODE PEMBAYARAN PENGHUNI:
- Tombol Bayar pada menu Tagihan & Riwayat Pembayaran membuka modal pembayaran.
- Modal menampilkan periode, nominal, jatuh tempo, dan area khusus QRIS.
- QRIS saat ini berupa placeholder, bukan kode pembayaran yang dapat dipindai. QRIS resmi perlu diberikan/dihubungkan oleh pengelola atau payment gateway.
- Tombol "Saya Sudah Bayar" hanya mengubah status menjadi "Menunggu verifikasi admin", bukan memproses transaksi sungguhan.


REVISI 16 - PEMBUATAN INVOICE ADMIN:
- Admin dapat membuat invoice untuk penghuni aktif dengan mengisi periode, total tagihan, dan tenggat waktu; catatan bersifat opsional.
- Invoice baru tercatat dengan status "Menunggu" dan muncul di daftar Pembayaran & Invoice.

REVISI 17 - TOMBOL PDF DAN KODE TAGIHAN/INVOICE:
- Tombol Buka PDF dan Unduh PDF pada dashboard admin dan penghuni memakai ukuran, ikon, alignment, serta jarak yang konsisten dan responsif.
- Dashboard menampilkan kode tagihan berurutan TAG001 dan kode invoice berurutan INC001; primary key internal, relasi pembayaran-invoice, nomor invoice lama, dan file PDF tetap dipertahankan.
- Sebelum memakai versi aplikasi ini, tinjau dan jalankan satu kali database/migrations/20261207_sequential_display_codes.sql pada maintenance window setelah backup. Migrasi tersebut belum dijalankan oleh perubahan ini.
- Alokasi kode baru memakai tabel sequence InnoDB dengan update atomik agar aman untuk permintaan bersamaan.

REVISI 18 - SNAPSHOT HISTORIS DAN REGENERASI PDF INVOICE:
- Snapshot invoice dibuat sekali bersama invoice baru dan tidak ditimpa saat retry. Regenerasi memakai snapshot terverifikasi; snapshot yang belum lengkap harus dikoreksi melalui riwayat koreksi admin append-only.
- PDF disimpan sebagai versi permanen. Admin dan penghuni membuka file yang sama melalui endpoint privat; regenerasi hanya dilakukan untuk file hilang atau tidak valid.
- Tinjau berurutan database/migrations/20261208_invoice_snapshot.sql dan database/migrations/20261209_invoice_snapshot_history.sql sebelum deployment. Migrasi tersebut hanya disiapkan dan belum dijalankan pada database utama.
- scripts/backfill_invoice_snapshots.php berjalan dry-run secara default. Tinjau sumber dan perbedaan nilai, lalu gunakan --apply --approved-plan=<SHA-256-dari-dry-run> hanya setelah persetujuan eksplisit dan migrasi tersedia. Apply ke database kosans juga memerlukan --confirm-production=kosans.
- Jangan menghapus PDF lama. scripts/reconcile_invoice_files.php hanya melaporkan file dan referensi; tidak menjalankan penghapusan.

REVISI 19 - FORMAT ID DAN NOMOR INVOICE:
- ID admin, penghuni, sewa, reservasi, keluhan, pembayaran, invoice, pesan kontak, dan pengumuman memakai sequence berformat ADM, PHN, SWA, RSV, PRB, TAG, INV, MSG, dan ANN dengan nomor berurutan minimal tiga digit.
- `pembayaran.kode_tagihan` dipertahankan sebagai alias `id_pembayaran` (contoh TAG001). `invoice.id_invoice` memakai INV001; `kode_invoice` INC tetap sebagai kode tampilan legacy; `nomor_invoice` memakai KOS-YYYYMM-001 dan urutannya terpisah per bulan zona waktu Asia/Jakarta.
- `database/migrations/20261209_invoice_payment_reset_and_id_rekey.php` mengunci reset transaksi percobaan dan pemetaan ulang ID. Jalankan hanya setelah restore database uji, backup/hash arsip PDF, struktur FK/trigger, mapping, dan prosedur maintenance diverifikasi.
- ID kamar dan jenis kos tidak dimigrasikan. Sesi admin/penghuni lama memakai ID lama sehingga perlu login kembali setelah migrasi.
- Portal penghuni menampilkan "Belum ada tagihan" saat belum ada transaksi; status yang tampil untuk transaksi tetap berasal dari database.
- Endpoint PDF menerima `id_invoice` berformat baru `INVnnn` dan ID legacy `INVPDF-` 32 digit heksadesimal untuk invoice lama yang masih tersimpan. Dashboard mengirim `id_invoice`, bukan `nomor_invoice` atau ID pembayaran; pembuatan invoice baru tetap memakai `INVnnn`.

REVISI 20 - PENGAJUAN CICILAN TAGIHAN:
- Migration aditif `database/migrations/20261209_installment_applications.sql` menambahkan pengajuan, revisi usulan, persetujuan append-only, jadwal aktif, surat tagihan privat, dan relasi pembayaran anak. Migration ini memerlukan `kosans_id_sequence` dari migration kode berurutan dan belum dijalankan pada database mana pun.
- Sebelum penerapan, pulihkan backup terverifikasi ke database uji terisolasi dan uji migration di sana. Jangan jalankan migration ini pada database `kosans` aktif tanpa persetujuan terpisah.
- Penghuni mengajukan rincian nominal/tanggal; admin menyetujui, menolak, atau membuat revisi yang harus disetujui ulang penghuni. Jadwal dan Surat Tagihan Cicilan terpisah diterbitkan setelah persetujuan kedua pihak.
- Setiap cicilan memakai record pembayaran tersendiri. Invoice pembayaran dan snapshot tetap dibuat hanya setelah admin mengonfirmasi pembayaran; tagihan induk menjadi Lunas hanya setelah seluruh cicilan diverifikasi.
- Surat Tagihan Cicilan dan invoice disimpan di penyimpanan privat dan dilayani lewat endpoint terotorisasi masing-masing. QRIS, WhatsApp, serta alur pembayaran normal tidak diubah.

deskripsi perubahan andra : 
1. hapus scroll bar di navigasi
2. menambahkan dan menampilkan data yang dapat dilihat per bulan
3. menyesuaikan bagian daftar di masuk.html, ketika tombol daftar di tekan akan muncul pop up "anda perlu memesan kamar untuk memperoleh akun. silahkan hubungi admin"

