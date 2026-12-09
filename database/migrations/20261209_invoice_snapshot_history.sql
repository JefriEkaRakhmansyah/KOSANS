-- Apply only after 20261208_invoice_snapshot.sql has been reviewed and applied.
-- This migration adds append-only correction and PDF-version records.
CREATE TABLE invoice_snapshot_correction (
    id_koreksi BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_invoice VARCHAR(50) NOT NULL,
    nomor_revisi INT UNSIGNED NOT NULL,
    nilai_lama LONGTEXT NOT NULL,
    nilai_baru LONGTEXT NOT NULL,
    alasan TEXT NOT NULL,
    sumber_bukti VARCHAR(1000) NOT NULL,
    id_admin VARCHAR(50) NOT NULL,
    dicatat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_koreksi),
    UNIQUE KEY uq_invoice_snapshot_correction_revision (id_invoice, nomor_revisi),
    KEY idx_invoice_snapshot_correction_admin (id_admin),
    CONSTRAINT fk_invoice_snapshot_correction_snapshot
        FOREIGN KEY (id_invoice)
        REFERENCES invoice_snapshot (id_invoice)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_invoice_snapshot_correction_admin
        FOREIGN KEY (id_admin)
        REFERENCES admin (id_admin)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT chk_invoice_snapshot_correction_old_json
        CHECK (JSON_VALID(nilai_lama)),
    CONSTRAINT chk_invoice_snapshot_correction_new_json
        CHECK (JSON_VALID(nilai_baru))
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;

CREATE TRIGGER trg_invoice_snapshot_correction_no_update
BEFORE UPDATE ON invoice_snapshot_correction
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Riwayat koreksi snapshot hanya dapat ditambah.';

CREATE TRIGGER trg_invoice_snapshot_correction_no_delete
BEFORE DELETE ON invoice_snapshot_correction
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Riwayat koreksi snapshot tidak dapat dihapus.';

CREATE TABLE invoice_pdf_version (
    id_versi_pdf BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_invoice VARCHAR(50) NOT NULL,
    file_pdf VARCHAR(255) NOT NULL,
    sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    versi_template_pdf VARCHAR(32) NOT NULL,
    sumber_versi ENUM('penerbitan_awal', 'regenerasi', 'backfill') NOT NULL,
    dibuat_pada DATETIME NULL,
    dicatat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    id_admin VARCHAR(50) NULL,
    PRIMARY KEY (id_versi_pdf),
    UNIQUE KEY uq_invoice_pdf_version_path (file_pdf),
    KEY idx_invoice_pdf_version_invoice (id_invoice),
    KEY idx_invoice_pdf_version_admin (id_admin),
    CONSTRAINT fk_invoice_pdf_version_invoice
        FOREIGN KEY (id_invoice)
        REFERENCES invoice (id_invoice)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_invoice_pdf_version_admin
        FOREIGN KEY (id_admin)
        REFERENCES admin (id_admin)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;

CREATE TRIGGER trg_invoice_pdf_version_no_update
BEFORE UPDATE ON invoice_pdf_version
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Riwayat versi PDF hanya dapat ditambah.';

CREATE TRIGGER trg_invoice_pdf_version_no_delete
BEFORE DELETE ON invoice_pdf_version
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Riwayat versi PDF tidak dapat dihapus.';
