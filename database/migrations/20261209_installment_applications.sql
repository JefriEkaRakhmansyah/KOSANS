-- Additive installment schema for MariaDB 10.4+.
-- Do not run against the active kosans database without separate approval.
-- Existing payment and invoice rows are retained; all new payment links are nullable.
-- Requires the sequential-code schema (kosans_id_sequence) to be installed first.

CREATE TABLE cicilan_pengajuan (
    id_pengajuan VARCHAR(50) NOT NULL,
    id_pembayaran_induk VARCHAR(50) NOT NULL,
    id_customer VARCHAR(50) NOT NULL,
    status ENUM(
        'Menunggu admin',
        'Menunggu penghuni',
        'Aktif',
        'Ditolak',
        'Selesai'
    ) NOT NULL,
    revisi_aktif INT UNSIGNED NULL,
    dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    diperbarui_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    pembayaran_aktif VARCHAR(50) NULL,
    PRIMARY KEY (id_pengajuan),
    UNIQUE KEY uq_cicilan_pengajuan_aktif (pembayaran_aktif),
    KEY idx_cicilan_pengajuan_customer_status (id_customer, status),
    CONSTRAINT fk_cicilan_pengajuan_pembayaran_induk
        FOREIGN KEY (id_pembayaran_induk)
        REFERENCES pembayaran (id_pembayaran)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_cicilan_pengajuan_customer
        FOREIGN KEY (id_customer)
        REFERENCES customer (id_customer)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;

CREATE TABLE cicilan_usulan (
    id_usulan BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_pengajuan VARCHAR(50) NOT NULL,
    nomor_revisi INT UNSIGNED NOT NULL,
    dibuat_oleh ENUM('penghuni', 'admin') NOT NULL,
    dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_usulan),
    UNIQUE KEY uq_cicilan_usulan_revisi (id_pengajuan, nomor_revisi),
    UNIQUE KEY uq_cicilan_usulan_pengajuan_id (id_pengajuan, id_usulan),
    CONSTRAINT fk_cicilan_usulan_pengajuan
        FOREIGN KEY (id_pengajuan)
        REFERENCES cicilan_pengajuan (id_pengajuan)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;

ALTER TABLE cicilan_pengajuan
    ADD CONSTRAINT fk_cicilan_pengajuan_revisi_aktif
        FOREIGN KEY (id_pengajuan, revisi_aktif)
        REFERENCES cicilan_usulan (id_pengajuan, nomor_revisi)
        ON UPDATE CASCADE
        ON DELETE RESTRICT;

CREATE TABLE cicilan_usulan_detail (
    id_usulan BIGINT UNSIGNED NOT NULL,
    nomor_cicilan SMALLINT UNSIGNED NOT NULL,
    nominal INT UNSIGNED NOT NULL,
    jatuh_tempo DATE NOT NULL,
    PRIMARY KEY (id_usulan, nomor_cicilan),
    CONSTRAINT chk_cicilan_usulan_detail_nominal CHECK (nominal > 0),
    CONSTRAINT chk_cicilan_usulan_detail_nomor CHECK (nomor_cicilan > 0),
    CONSTRAINT fk_cicilan_usulan_detail_usulan
        FOREIGN KEY (id_usulan)
        REFERENCES cicilan_usulan (id_usulan)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;

CREATE TABLE cicilan_persetujuan (
    id_persetujuan BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_usulan BIGINT UNSIGNED NOT NULL,
    pihak ENUM('penghuni', 'admin') NOT NULL,
    keputusan ENUM('setuju', 'tolak') NOT NULL,
    catatan VARCHAR(1000) NULL,
    id_customer VARCHAR(50) NULL,
    id_admin VARCHAR(50) NULL,
    dicatat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_persetujuan),
    UNIQUE KEY uq_cicilan_persetujuan_pihak (id_usulan, pihak),
    KEY idx_cicilan_persetujuan_customer (id_customer),
    KEY idx_cicilan_persetujuan_admin (id_admin),
    CONSTRAINT fk_cicilan_persetujuan_usulan
        FOREIGN KEY (id_usulan)
        REFERENCES cicilan_usulan (id_usulan)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_cicilan_persetujuan_customer
        FOREIGN KEY (id_customer)
        REFERENCES customer (id_customer)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_cicilan_persetujuan_admin
        FOREIGN KEY (id_admin)
        REFERENCES admin (id_admin)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;

CREATE TABLE cicilan_idempotensi (
    idempotency_key CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    aksi VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    aktor_role ENUM('penghuni', 'admin') NOT NULL,
    aktor_id VARCHAR(50) NOT NULL,
    payload_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    resource_id VARCHAR(50) NOT NULL,
    dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (idempotency_key),
    KEY idx_cicilan_idempotensi_resource (resource_id)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;

CREATE TABLE cicilan_jadwal (
    id_jadwal BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_pengajuan VARCHAR(50) NOT NULL,
    id_usulan BIGINT UNSIGNED NOT NULL,
    id_pembayaran_induk VARCHAR(50) NOT NULL,
    nomor_cicilan SMALLINT UNSIGNED NOT NULL,
    periode VARCHAR(50) NOT NULL,
    nominal INT UNSIGNED NOT NULL,
    jatuh_tempo DATE NOT NULL,
    dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_jadwal),
    UNIQUE KEY uq_cicilan_jadwal_parent_no (id_pembayaran_induk, nomor_cicilan),
    UNIQUE KEY uq_cicilan_jadwal_usulan_no (id_pengajuan, id_usulan, nomor_cicilan),
    CONSTRAINT chk_cicilan_jadwal_nominal CHECK (nominal > 0),
    CONSTRAINT fk_cicilan_jadwal_pengajuan_usulan
        FOREIGN KEY (id_pengajuan, id_usulan)
        REFERENCES cicilan_usulan (id_pengajuan, id_usulan)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_cicilan_jadwal_usulan_detail
        FOREIGN KEY (id_usulan, nomor_cicilan)
        REFERENCES cicilan_usulan_detail (id_usulan, nomor_cicilan)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_cicilan_jadwal_pembayaran_induk
        FOREIGN KEY (id_pembayaran_induk)
        REFERENCES pembayaran (id_pembayaran)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;

CREATE TABLE surat_tagihan_cicilan (
    id_surat BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_jadwal BIGINT UNSIGNED NOT NULL,
    nomor_surat VARCHAR(40) NOT NULL,
    nama_penghuni VARCHAR(100) NOT NULL,
    nomor_kamar VARCHAR(50) NOT NULL,
    periode VARCHAR(50) NOT NULL,
    nominal INT UNSIGNED NOT NULL,
    jatuh_tempo DATE NOT NULL,
    status_penerbitan ENUM('Menunggu', 'Berhasil', 'Gagal') NOT NULL DEFAULT 'Menunggu',
    file_pdf VARCHAR(255) NULL,
    sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    diterbitkan_pada DATETIME NULL,
    dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_surat),
    UNIQUE KEY uq_surat_tagihan_cicilan_jadwal (id_jadwal),
    UNIQUE KEY uq_surat_tagihan_cicilan_nomor (nomor_surat),
    UNIQUE KEY uq_surat_tagihan_cicilan_file (file_pdf),
    CONSTRAINT chk_surat_tagihan_cicilan_nominal CHECK (nominal > 0),
    CONSTRAINT chk_surat_tagihan_cicilan_hash CHECK (
        (file_pdf IS NULL AND sha256 IS NULL)
        OR
        (file_pdf IS NOT NULL AND sha256 IS NOT NULL)
    ),
    CONSTRAINT fk_surat_tagihan_cicilan_jadwal
        FOREIGN KEY (id_jadwal)
        REFERENCES cicilan_jadwal (id_jadwal)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;

ALTER TABLE pembayaran
    ADD COLUMN id_pembayaran_induk VARCHAR(50) NULL,
    ADD COLUMN nomor_cicilan SMALLINT UNSIGNED NULL,
    ADD COLUMN percobaan_cicilan SMALLINT UNSIGNED NULL,
    ADD KEY idx_pembayaran_cicilan_induk (id_pembayaran_induk, nomor_cicilan),
    ADD UNIQUE KEY uq_pembayaran_cicilan_percobaan (
        id_pembayaran_induk,
        nomor_cicilan,
        percobaan_cicilan
    ),
    ADD CONSTRAINT fk_pembayaran_cicilan_induk
        FOREIGN KEY (id_pembayaran_induk)
        REFERENCES pembayaran (id_pembayaran)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    ADD CONSTRAINT fk_pembayaran_cicilan_jadwal
        FOREIGN KEY (id_pembayaran_induk, nomor_cicilan)
        REFERENCES cicilan_jadwal (id_pembayaran_induk, nomor_cicilan)
        ON UPDATE CASCADE
        ON DELETE RESTRICT;

DELIMITER //
CREATE TRIGGER trg_cicilan_pengajuan_active_insert
BEFORE INSERT ON cicilan_pengajuan
FOR EACH ROW
BEGIN
    SET NEW.pembayaran_aktif = CASE
        WHEN NEW.status IN ('Menunggu admin', 'Menunggu penghuni', 'Aktif')
        THEN NEW.id_pembayaran_induk
        ELSE NULL
    END;
END;
//
CREATE TRIGGER trg_cicilan_pengajuan_validate_update
BEFORE UPDATE ON cicilan_pengajuan
FOR EACH ROW
BEGIN
    IF OLD.revisi_aktif IS NOT NULL
        AND (NEW.revisi_aktif IS NULL OR NEW.revisi_aktif < OLD.revisi_aktif) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Revisi cicilan tidak boleh kembali ke versi lama.';
    END IF;
    IF OLD.status IN ('Ditolak', 'Selesai') AND NEW.status <> OLD.status THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Pengajuan cicilan yang sudah ditutup tidak dapat diaktifkan kembali.';
    END IF;
    IF OLD.status = 'Aktif' AND NEW.status NOT IN ('Aktif', 'Selesai') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Jadwal cicilan aktif tidak dapat dikembalikan ke status sebelumnya.';
    END IF;
    SET NEW.pembayaran_aktif = CASE
        WHEN NEW.status IN ('Menunggu admin', 'Menunggu penghuni', 'Aktif')
        THEN NEW.id_pembayaran_induk
        ELSE NULL
    END;
END;
//
CREATE TRIGGER trg_cicilan_persetujuan_validate_actor
BEFORE INSERT ON cicilan_persetujuan
FOR EACH ROW
BEGIN
    IF (
        NEW.pihak = 'penghuni'
        AND (NEW.id_customer IS NULL OR NEW.id_admin IS NOT NULL)
    ) OR (
        NEW.pihak = 'admin'
        AND (NEW.id_admin IS NULL OR NEW.id_customer IS NOT NULL)
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Identitas pemberi persetujuan tidak sesuai dengan perannya.';
    END IF;
END;
//
CREATE TRIGGER trg_pembayaran_cicilan_fields_insert
BEFORE INSERT ON pembayaran
FOR EACH ROW
BEGIN
    IF (
        NEW.id_pembayaran_induk IS NULL
        AND (NEW.nomor_cicilan IS NOT NULL OR NEW.percobaan_cicilan IS NOT NULL)
    ) OR (
        NEW.id_pembayaran_induk IS NOT NULL
        AND (
            NEW.id_pembayaran_induk = NEW.id_pembayaran
            OR NEW.nomor_cicilan IS NULL
            OR NEW.nomor_cicilan = 0
            OR NEW.percobaan_cicilan IS NULL
            OR NEW.percobaan_cicilan = 0
        )
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Relasi dan nomor percobaan pembayaran cicilan tidak valid.';
    END IF;
END;
//
CREATE TRIGGER trg_pembayaran_cicilan_fields_update
BEFORE UPDATE ON pembayaran
FOR EACH ROW
BEGIN
    IF (
        NEW.id_pembayaran_induk IS NULL
        AND (NEW.nomor_cicilan IS NOT NULL OR NEW.percobaan_cicilan IS NOT NULL)
    ) OR (
        NEW.id_pembayaran_induk IS NOT NULL
        AND (
            NEW.id_pembayaran_induk = NEW.id_pembayaran
            OR NEW.nomor_cicilan IS NULL
            OR NEW.nomor_cicilan = 0
            OR NEW.percobaan_cicilan IS NULL
            OR NEW.percobaan_cicilan = 0
        )
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Relasi dan nomor percobaan pembayaran cicilan tidak valid.';
    END IF;
END;
//
CREATE TRIGGER trg_cicilan_usulan_no_update
BEFORE UPDATE ON cicilan_usulan
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Revisi usulan cicilan tidak dapat diubah.';
//
CREATE TRIGGER trg_cicilan_usulan_no_delete
BEFORE DELETE ON cicilan_usulan
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Riwayat usulan cicilan tidak dapat dihapus.';
//
CREATE TRIGGER trg_cicilan_usulan_detail_no_update
BEFORE UPDATE ON cicilan_usulan_detail
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rincian usulan cicilan tidak dapat diubah.';
//
CREATE TRIGGER trg_cicilan_usulan_detail_no_delete
BEFORE DELETE ON cicilan_usulan_detail
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rincian usulan cicilan tidak dapat dihapus.';
//
CREATE TRIGGER trg_cicilan_persetujuan_no_update
BEFORE UPDATE ON cicilan_persetujuan
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Riwayat persetujuan cicilan tidak dapat diubah.';
//
CREATE TRIGGER trg_cicilan_persetujuan_no_delete
BEFORE DELETE ON cicilan_persetujuan
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Riwayat persetujuan cicilan tidak dapat dihapus.';
//
CREATE TRIGGER trg_cicilan_jadwal_no_update
BEFORE UPDATE ON cicilan_jadwal
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Jadwal cicilan aktif tidak dapat diubah.';
//
CREATE TRIGGER trg_cicilan_jadwal_no_delete
BEFORE DELETE ON cicilan_jadwal
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Jadwal cicilan aktif tidak dapat dihapus.';
//
CREATE TRIGGER trg_cicilan_idempotensi_no_update
BEFORE UPDATE ON cicilan_idempotensi
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Catatan idempotensi cicilan tidak dapat diubah.';
//
CREATE TRIGGER trg_cicilan_idempotensi_no_delete
BEFORE DELETE ON cicilan_idempotensi
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Catatan idempotensi cicilan tidak dapat dihapus.';
//
CREATE TRIGGER trg_surat_tagihan_cicilan_no_delete
BEFORE DELETE ON surat_tagihan_cicilan
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Surat Tagihan Cicilan tidak dapat dihapus.';
//
CREATE TRIGGER trg_surat_tagihan_cicilan_snapshot_immutable
BEFORE UPDATE ON surat_tagihan_cicilan
FOR EACH ROW
BEGIN
    IF NOT (OLD.id_jadwal <=> NEW.id_jadwal)
        OR NOT (OLD.nomor_surat <=> NEW.nomor_surat)
        OR NOT (OLD.nama_penghuni <=> NEW.nama_penghuni)
        OR NOT (OLD.nomor_kamar <=> NEW.nomor_kamar)
        OR NOT (OLD.periode <=> NEW.periode)
        OR NOT (OLD.nominal <=> NEW.nominal)
        OR NOT (OLD.jatuh_tempo <=> NEW.jatuh_tempo)
        OR NOT (OLD.dibuat_pada <=> NEW.dibuat_pada) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Snapshot Surat Tagihan Cicilan tidak dapat diubah.';
    END IF;
END;
//
DELIMITER ;
