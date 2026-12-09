-- Back up the database and stop application writes before applying this migration.
-- This migration only creates the immutable invoice snapshot table.
-- Do not apply it until the application change has been reviewed and deployment is approved.
CREATE TABLE invoice_snapshot (
    id_invoice VARCHAR(50) NOT NULL,
    nomor_invoice VARCHAR(50) NOT NULL,
    id_pembayaran VARCHAR(50) NOT NULL,
    nama_penghuni VARCHAR(50) NULL,
    nomor_kamar VARCHAR(50) NULL,
    periode_pembayaran VARCHAR(50) NULL,
    nominal INT NULL,
    metode_pembayaran ENUM('QRIS', 'Offline') NULL,
    tanggal_bayar DATETIME NULL,
    tanggal_konfirmasi DATETIME NULL,
    nama_admin_pengonfirmasi VARCHAR(100) NULL,
    waktu_penerbitan_pertama DATETIME NULL,
    versi_template_pdf VARCHAR(32) NOT NULL,
    status_verifikasi ENUM('Lengkap', 'Tidak lengkap') NOT NULL,
    sumber_data_snapshot VARCHAR(32) NOT NULL,
    sumber_data_per_field LONGTEXT NOT NULL,
    PRIMARY KEY (id_invoice),
    UNIQUE KEY uq_invoice_snapshot_nomor_invoice (nomor_invoice),
    CONSTRAINT fk_invoice_snapshot_invoice
        FOREIGN KEY (id_invoice)
        REFERENCES invoice (id_invoice)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT chk_invoice_snapshot_field_sources_json
        CHECK (JSON_VALID(sumber_data_per_field))
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;

CREATE TRIGGER trg_invoice_snapshot_no_update
BEFORE UPDATE ON invoice_snapshot
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Snapshot invoice tidak dapat diubah, gunakan koreksi append-only.';

CREATE TRIGGER trg_invoice_snapshot_no_delete
BEFORE DELETE ON invoice_snapshot
FOR EACH ROW
SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Snapshot invoice tidak dapat dihapus.';
