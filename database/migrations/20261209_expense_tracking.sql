-- Additive schema for admin-only operating and renovation expenses.
-- Review and back up the database and private upload storage before applying.
-- This migration does not modify existing transaction tables or records.

CREATE TABLE pengeluaran_kategori (
    id_kategori SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    nama VARCHAR(100) NOT NULL,
    aktif TINYINT(1) NOT NULL DEFAULT 1,
    dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_kategori),
    UNIQUE KEY uq_pengeluaran_kategori_nama (nama),
    KEY idx_pengeluaran_kategori_aktif (aktif)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;

INSERT INTO pengeluaran_kategori (nama) VALUES
    ('Renovasi'),
    ('Perawatan dan perbaikan'),
    ('Utilitas'),
    ('Perlengkapan dan inventaris'),
    ('Operasional'),
    ('Kebersihan'),
    ('Keamanan'),
    ('Lainnya')
ON DUPLICATE KEY UPDATE nama = VALUES(nama);

CREATE TABLE pengeluaran (
    id_pengeluaran BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tanggal_transaksi DATE NOT NULL,
    id_kategori SMALLINT UNSIGNED NOT NULL,
    judul VARCHAR(150) NOT NULL,
    deskripsi TEXT NULL,
    nominal DECIMAL(15, 0) UNSIGNED NOT NULL,
    metode_pembayaran ENUM('Tunai', 'Transfer bank', 'QRIS', 'Lainnya') NOT NULL,
    id_kamar VARCHAR(50) NULL,
    catatan VARCHAR(1000) NULL,
    id_admin_pencatat VARCHAR(50) NOT NULL,
    diperbarui_oleh VARCHAR(50) NULL,
    status ENUM('Aktif', 'Dibatalkan') NOT NULL DEFAULT 'Aktif',
    alasan_pembatalan VARCHAR(1000) NULL,
    dibatalkan_oleh VARCHAR(50) NULL,
    dibatalkan_pada DATETIME NULL,
    dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    diperbarui_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_pengeluaran),
    KEY idx_pengeluaran_tanggal_status (tanggal_transaksi, status),
    KEY idx_pengeluaran_kategori_tanggal (id_kategori, tanggal_transaksi),
    KEY idx_pengeluaran_status (status),
    KEY idx_pengeluaran_kamar (id_kamar),
    CONSTRAINT chk_pengeluaran_nominal CHECK (nominal > 0),
    CONSTRAINT fk_pengeluaran_kategori
        FOREIGN KEY (id_kategori)
        REFERENCES pengeluaran_kategori (id_kategori)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_pengeluaran_kamar
        FOREIGN KEY (id_kamar)
        REFERENCES kamar (id_kamar)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_pengeluaran_admin_pencatat
        FOREIGN KEY (id_admin_pencatat)
        REFERENCES admin (id_admin)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_pengeluaran_admin_editor
        FOREIGN KEY (diperbarui_oleh)
        REFERENCES admin (id_admin)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_pengeluaran_admin_pembatal
        FOREIGN KEY (dibatalkan_oleh)
        REFERENCES admin (id_admin)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;

CREATE TABLE pengeluaran_bukti (
    id_bukti BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_pengeluaran BIGINT UNSIGNED NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    nama_asli VARCHAR(255) NOT NULL,
    mime_type ENUM('image/jpeg', 'image/png', 'application/pdf') NOT NULL,
    bukti_aktif TINYINT(1) NULL DEFAULT 1,
    diunggah_oleh VARCHAR(50) NOT NULL,
    diunggah_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_bukti),
    UNIQUE KEY uq_pengeluaran_bukti_path (file_path),
    UNIQUE KEY uq_pengeluaran_bukti_satu_aktif (id_pengeluaran, bukti_aktif),
    KEY idx_pengeluaran_bukti_pengeluaran (id_pengeluaran, diunggah_pada),
    CONSTRAINT chk_pengeluaran_bukti_aktif CHECK (bukti_aktif IS NULL OR bukti_aktif = 1),
    CONSTRAINT fk_pengeluaran_bukti_pengeluaran
        FOREIGN KEY (id_pengeluaran)
        REFERENCES pengeluaran (id_pengeluaran)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_pengeluaran_bukti_admin
        FOREIGN KEY (diunggah_oleh)
        REFERENCES admin (id_admin)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;

CREATE TABLE pengeluaran_audit (
    id_audit BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_pengeluaran BIGINT UNSIGNED NOT NULL,
    aksi ENUM('Dibuat', 'Diubah', 'Dibatalkan') NOT NULL,
    data_sebelum LONGTEXT NOT NULL,
    data_sesudah LONGTEXT NOT NULL,
    id_admin VARCHAR(50) NOT NULL,
    dicatat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_audit),
    KEY idx_pengeluaran_audit_pengeluaran (id_pengeluaran, dicatat_pada),
    KEY idx_pengeluaran_audit_admin (id_admin),
    CONSTRAINT chk_pengeluaran_audit_sebelum_json CHECK (JSON_VALID(data_sebelum)),
    CONSTRAINT chk_pengeluaran_audit_sesudah_json CHECK (JSON_VALID(data_sesudah)),
    CONSTRAINT fk_pengeluaran_audit_pengeluaran
        FOREIGN KEY (id_pengeluaran)
        REFERENCES pengeluaran (id_pengeluaran)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_pengeluaran_audit_admin
        FOREIGN KEY (id_admin)
        REFERENCES admin (id_admin)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;
