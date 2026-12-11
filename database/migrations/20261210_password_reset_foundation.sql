-- Additive password-reset foundation for MariaDB 10.11+.
-- Existing rows receive safe defaults; this migration does not update account
-- credentials or touch payment, installment, invoice, or resident data.
-- IF NOT EXISTS makes reruns safe after partial application on MariaDB.

ALTER TABLE customer
    ADD COLUMN IF NOT EXISTS password_change_required TINYINT(1) NOT NULL DEFAULT 0 AFTER password,
    ADD COLUMN IF NOT EXISTS auth_version INT UNSIGNED NOT NULL DEFAULT 0 AFTER password_change_required;

CREATE TABLE IF NOT EXISTS password_reset_requests (
    id_reset_request BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_customer VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    status ENUM('pending', 'approved', 'rejected', 'expired') NOT NULL DEFAULT 'pending',
    processed_by_admin VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    decided_at DATETIME NULL,
    temporary_password_hash VARCHAR(255) NULL,
    expires_at DATETIME NULL,
    used_at DATETIME NULL,
    PRIMARY KEY (id_reset_request),
    KEY idx_password_reset_customer_status (id_customer, status, requested_at),
    KEY idx_password_reset_expiry (status, expires_at),
    CONSTRAINT fk_password_reset_customer
        FOREIGN KEY (id_customer)
        REFERENCES customer (id_customer)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_password_reset_admin
        FOREIGN KEY (processed_by_admin)
        REFERENCES admin (id_admin)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS security_audit_log (
    id_security_audit BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_customer VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
    id_reset_request BIGINT UNSIGNED NULL,
    event_type ENUM(
        'request_submitted',
        'request_approved',
        'request_rejected',
        'request_expired',
        'temporary_password_issued',
        'temporary_password_used',
        'password_changed'
    ) NOT NULL,
    actor_type ENUM('public', 'tenant', 'admin', 'system') NOT NULL,
    actor_id VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_security_audit),
    KEY idx_security_audit_customer_time (id_customer, created_at),
    KEY idx_security_audit_request (id_reset_request),
    CONSTRAINT fk_security_audit_customer
        FOREIGN KEY (id_customer)
        REFERENCES customer (id_customer)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_security_audit_request
        FOREIGN KEY (id_reset_request)
        REFERENCES password_reset_requests (id_reset_request)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;
