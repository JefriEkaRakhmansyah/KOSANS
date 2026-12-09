-- One-time migration for MariaDB 10.4+.
-- Back up the database and stop application writes before running this file.
-- This adds public display codes; it does not change primary keys, foreign keys,
-- payment statuses, invoice numbers, or private PDF paths.

SELECT
    (SELECT COUNT(*) FROM pembayaran) AS payment_rows,
    (SELECT COUNT(*) FROM invoice) AS invoice_rows;

CREATE TABLE kosans_id_sequence (
    sequence_name VARCHAR(32) NOT NULL,
    last_value BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (sequence_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE pembayaran
    ADD COLUMN kode_tagihan VARCHAR(32) NULL;

ALTER TABLE invoice
    ADD COLUMN kode_invoice VARCHAR(32) NULL;

DROP TEMPORARY TABLE IF EXISTS tmp_kosans_tagihan_codes;
CREATE TEMPORARY TABLE tmp_kosans_tagihan_codes (
    sequence_no BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_pembayaran VARCHAR(50) NOT NULL,
    PRIMARY KEY (sequence_no),
    UNIQUE KEY uq_tmp_kosans_tagihan_id (id_pembayaran)
) ENGINE=InnoDB;

INSERT INTO tmp_kosans_tagihan_codes (id_pembayaran)
SELECT id_pembayaran
FROM pembayaran
ORDER BY created_at, id_pembayaran;

UPDATE pembayaran p
JOIN tmp_kosans_tagihan_codes m
    ON m.id_pembayaran = p.id_pembayaran
SET p.kode_tagihan = CONCAT(
    'TAG',
    LPAD(
        CAST(m.sequence_no AS CHAR),
        GREATEST(3, CHAR_LENGTH(CAST(m.sequence_no AS CHAR))),
        '0'
    )
);

DROP TEMPORARY TABLE IF EXISTS tmp_kosans_invoice_codes;
CREATE TEMPORARY TABLE tmp_kosans_invoice_codes (
    sequence_no BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_invoice VARCHAR(50) NOT NULL,
    PRIMARY KEY (sequence_no),
    UNIQUE KEY uq_tmp_kosans_invoice_id (id_invoice)
) ENGINE=InnoDB;

INSERT INTO tmp_kosans_invoice_codes (id_invoice)
SELECT i.id_invoice
FROM invoice i
JOIN pembayaran p ON p.id_pembayaran = i.id_pembayaran
ORDER BY p.created_at, p.id_pembayaran, i.id_invoice;

UPDATE invoice i
JOIN tmp_kosans_invoice_codes m
    ON m.id_invoice = i.id_invoice
SET i.kode_invoice = CONCAT(
    'INC',
    LPAD(
        CAST(m.sequence_no AS CHAR),
        GREATEST(3, CHAR_LENGTH(CAST(m.sequence_no AS CHAR))),
        '0'
    )
);

INSERT INTO kosans_id_sequence (sequence_name, last_value)
SELECT 'tagihan', COALESCE(MAX(sequence_no), 0)
FROM tmp_kosans_tagihan_codes
ON DUPLICATE KEY UPDATE last_value = GREATEST(last_value, VALUES(last_value));

INSERT INTO kosans_id_sequence (sequence_name, last_value)
SELECT 'invoice', COALESCE(MAX(sequence_no), 0)
FROM tmp_kosans_invoice_codes
ON DUPLICATE KEY UPDATE last_value = GREATEST(last_value, VALUES(last_value));

ALTER TABLE pembayaran
    MODIFY COLUMN kode_tagihan VARCHAR(32) NOT NULL,
    ADD UNIQUE KEY uq_pembayaran_kode_tagihan (kode_tagihan);

ALTER TABLE invoice
    MODIFY COLUMN kode_invoice VARCHAR(32) NOT NULL,
    ADD UNIQUE KEY uq_invoice_kode_invoice (kode_invoice);

DROP TEMPORARY TABLE IF EXISTS tmp_kosans_tagihan_codes;
DROP TEMPORARY TABLE IF EXISTS tmp_kosans_invoice_codes;

SELECT sequence_name, last_value
FROM kosans_id_sequence
ORDER BY sequence_name;

SELECT id_pembayaran, kode_tagihan
FROM pembayaran
ORDER BY created_at, id_pembayaran;

SELECT id_invoice, kode_invoice, id_pembayaran
FROM invoice
ORDER BY id_pembayaran;
