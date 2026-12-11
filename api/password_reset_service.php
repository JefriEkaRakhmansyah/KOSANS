<?php
declare(strict_types=1);

function kosans_password_reset_schema_available(PDO $pdo): bool
{
    $columns = $pdo->query(
        "SELECT COUNT(*)
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND (
               (TABLE_NAME = 'customer'
                AND COLUMN_NAME IN ('password_change_required', 'auth_version'))
               OR
               (TABLE_NAME = 'password_reset_requests'
                AND COLUMN_NAME IN (
                    'id_reset_request', 'id_customer', 'requested_at', 'status',
                    'processed_by_admin', 'decided_at', 'temporary_password_hash',
                    'expires_at', 'used_at'
                ))
               OR
               (TABLE_NAME = 'security_audit_log'
                AND COLUMN_NAME IN (
                    'id_security_audit', 'id_customer', 'id_reset_request',
                    'event_type', 'actor_type', 'actor_id', 'created_at'
                ))
           )"
    )->fetchColumn();
    $tables = $pdo->query(
        "SELECT COUNT(*)
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME IN ('password_reset_requests', 'security_audit_log')"
    )->fetchColumn();

    return (int) $columns === 18 && (int) $tables === 2;
}

function kosans_password_reset_schema_enabled(PDO $pdo): bool
{
    static $enabled = null;
    if ($enabled === null) {
        $enabled = kosans_password_reset_schema_available($pdo);
    }

    return $enabled;
}

function kosans_password_reset_has_pending_request(PDO $pdo, string $customerId): bool
{
    $statement = $pdo->prepare(
        "SELECT 1
         FROM password_reset_requests
         WHERE id_customer = ? AND status = 'pending'
         LIMIT 1"
    );
    $statement->execute([$customerId]);

    return $statement->fetchColumn() !== false;
}

function kosans_password_reset_get_pending_requests(PDO $pdo): array
{
    return $pdo->query(
        "SELECT id_reset_request, id_customer, requested_at
         FROM password_reset_requests
         WHERE status = 'pending'
         ORDER BY requested_at ASC, id_reset_request ASC"
    )->fetchAll(PDO::FETCH_ASSOC);
}

function kosans_password_reset_generate_temporary_password(): string
{
    return rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
}

function kosans_password_reset_submit_request(PDO $pdo, string $identity): string
{
    if ($pdo->inTransaction()) {
        throw new LogicException('Reset request submission requires its own transaction.');
    }

    $pdo->beginTransaction();
    try {
        $lookup = $pdo->prepare(
            "SELECT id_customer, status_akun
             FROM customer
             WHERE email = :email_identity
                OR username = :username_identity
                OR no_telepon = :phone_identity
             ORDER BY id_customer
             LIMIT 2
             FOR UPDATE"
        );
        $lookup->execute([
            'email_identity' => $identity,
            'username_identity' => $identity,
            'phone_identity' => $identity,
        ]);
        $matches = $lookup->fetchAll(PDO::FETCH_ASSOC);

        if (count($matches) !== 1 || $matches[0]['status_akun'] !== 'Aktif') {
            $pdo->commit();
            return 'ignored';
        }

        $customerId = (string) $matches[0]['id_customer'];
        kosans_password_reset_expire_for_customer($pdo, $customerId);

        if (kosans_password_reset_has_pending_request($pdo, $customerId)) {
            $pdo->commit();
            return 'throttled';
        }

        $recentCount = $pdo->prepare(
            "SELECT COUNT(*)
             FROM password_reset_requests
             WHERE id_customer = ?
               AND requested_at >= CURRENT_TIMESTAMP - INTERVAL 1 DAY"
        );
        $recentCount->execute([$customerId]);
        if ((int) $recentCount->fetchColumn() >= 3) {
            $pdo->commit();
            return 'throttled';
        }

        $activeTemporaryPassword = $pdo->prepare(
            "SELECT 1
             FROM password_reset_requests
             WHERE id_customer = ?
               AND status = 'approved'
               AND used_at IS NULL
               AND expires_at > CURRENT_TIMESTAMP
             LIMIT 1
             FOR UPDATE"
        );
        $activeTemporaryPassword->execute([$customerId]);
        if ($activeTemporaryPassword->fetchColumn() !== false) {
            $pdo->commit();
            return 'throttled';
        }

        $insert = $pdo->prepare(
            "INSERT INTO password_reset_requests (id_customer)
             VALUES (?)"
        );
        $insert->execute([$customerId]);
        $requestId = (int) $pdo->lastInsertId();
        kosans_password_reset_write_audit(
            $pdo,
            $customerId,
            $requestId,
            'request_submitted',
            'public',
            null
        );

        $pdo->commit();
        return 'submitted';
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

function kosans_password_reset_issue_temporary_password(
    PDO $pdo,
    int $requestId,
    string $adminId
): string {
    if ($requestId < 1 || $adminId === '') {
        throw new InvalidArgumentException('Reset request and admin identifiers are required.');
    }
    if ($pdo->inTransaction()) {
        throw new LogicException('Issuing a temporary password requires its own transaction.');
    }

    $customerLookup = $pdo->prepare(
        "SELECT id_customer
         FROM password_reset_requests
         WHERE id_reset_request = ?"
    );
    $customerLookup->execute([$requestId]);
    $customerId = $customerLookup->fetchColumn();
    if (!is_string($customerId) || $customerId === '') {
        throw new DomainException('Reset request is unavailable.');
    }

    $pdo->beginTransaction();
    try {
        $customer = $pdo->prepare(
            "SELECT status_akun
             FROM customer
             WHERE id_customer = ?
             FOR UPDATE"
        );
        $customer->execute([$customerId]);
        if ($customer->fetchColumn() !== 'Aktif') {
            throw new DomainException('Only active accounts can receive a temporary password.');
        }

        kosans_password_reset_expire_for_customer($pdo, $customerId);

        $request = $pdo->prepare(
            "SELECT status
             FROM password_reset_requests
             WHERE id_reset_request = ? AND id_customer = ?
             FOR UPDATE"
        );
        $request->execute([$requestId, $customerId]);
        if ($request->fetchColumn() !== 'pending') {
            throw new DomainException('Reset request is no longer pending.');
        }

        $admin = $pdo->prepare(
            "SELECT 1 FROM admin WHERE id_admin = ? LIMIT 1 FOR UPDATE"
        );
        $admin->execute([$adminId]);
        if ($admin->fetchColumn() === false) {
            throw new DomainException('Admin account is unavailable.');
        }

        $activeTemporaryPassword = $pdo->prepare(
            "SELECT 1
             FROM password_reset_requests
             WHERE id_customer = ?
               AND status = 'approved'
               AND used_at IS NULL
               AND expires_at > CURRENT_TIMESTAMP
             LIMIT 1
             FOR UPDATE"
        );
        $activeTemporaryPassword->execute([$customerId]);
        if ($activeTemporaryPassword->fetchColumn() !== false) {
            throw new DomainException('An active temporary password already exists.');
        }

        $temporaryPassword = kosans_password_reset_generate_temporary_password();
        $passwordHash = password_hash($temporaryPassword, PASSWORD_DEFAULT);
        if (!is_string($passwordHash)) {
            throw new RuntimeException('Temporary password hashing failed.');
        }

        $updateRequest = $pdo->prepare(
            "UPDATE password_reset_requests
             SET status = 'approved',
                 processed_by_admin = ?,
                 decided_at = CURRENT_TIMESTAMP,
                 temporary_password_hash = ?,
                 expires_at = CURRENT_TIMESTAMP + INTERVAL 24 HOUR,
                 used_at = NULL
             WHERE id_reset_request = ? AND status = 'pending'"
        );
        $updateRequest->execute([$adminId, $passwordHash, $requestId]);
        if ($updateRequest->rowCount() !== 1) {
            throw new DomainException('Reset request changed before it could be approved.');
        }

        $updateCustomer = $pdo->prepare(
            "UPDATE customer
             SET password_change_required = 1,
                 auth_version = auth_version + 1
             WHERE id_customer = ? AND status_akun = 'Aktif'"
        );
        $updateCustomer->execute([$customerId]);
        if ($updateCustomer->rowCount() !== 1) {
            throw new DomainException('Active customer account is unavailable.');
        }

        kosans_password_reset_write_audit(
            $pdo,
            $customerId,
            $requestId,
            'request_approved',
            'admin',
            $adminId
        );
        kosans_password_reset_write_audit(
            $pdo,
            $customerId,
            $requestId,
            'temporary_password_issued',
            'admin',
            $adminId
        );

        $pdo->commit();
        return $temporaryPassword;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

function kosans_password_reset_reject_request(PDO $pdo, int $requestId, string $adminId): void
{
    if ($requestId < 1 || $adminId === '') {
        throw new InvalidArgumentException('Reset request and admin identifiers are required.');
    }
    if ($pdo->inTransaction()) {
        throw new LogicException('Rejecting a reset request requires its own transaction.');
    }

    $customerLookup = $pdo->prepare(
        "SELECT id_customer
         FROM password_reset_requests
         WHERE id_reset_request = ?"
    );
    $customerLookup->execute([$requestId]);
    $customerId = $customerLookup->fetchColumn();
    if (!is_string($customerId) || $customerId === '') {
        throw new DomainException('Reset request is unavailable.');
    }

    $pdo->beginTransaction();
    try {
        $customer = $pdo->prepare(
            "SELECT id_customer
             FROM customer
             WHERE id_customer = ?
             FOR UPDATE"
        );
        $customer->execute([$customerId]);
        if ($customer->fetchColumn() === false) {
            throw new DomainException('Customer account is unavailable.');
        }

        $admin = $pdo->prepare(
            "SELECT 1 FROM admin WHERE id_admin = ? LIMIT 1 FOR UPDATE"
        );
        $admin->execute([$adminId]);
        if ($admin->fetchColumn() === false) {
            throw new DomainException('Admin account is unavailable.');
        }

        $update = $pdo->prepare(
            "UPDATE password_reset_requests
             SET status = 'rejected',
                 processed_by_admin = ?,
                 decided_at = CURRENT_TIMESTAMP
             WHERE id_reset_request = ?
               AND id_customer = ?
               AND status = 'pending'"
        );
        $update->execute([$adminId, $requestId, $customerId]);
        if ($update->rowCount() !== 1) {
            throw new DomainException('Reset request is no longer pending.');
        }

        kosans_password_reset_write_audit(
            $pdo,
            $customerId,
            $requestId,
            'request_rejected',
            'admin',
            $adminId
        );
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

function kosans_password_reset_consume_temporary_password(
    PDO $pdo,
    string $customerId,
    int $requestId,
    string $candidate
): bool {
    if ($customerId === '' || $requestId < 1 || $candidate === '') {
        return false;
    }
    if ($pdo->inTransaction()) {
        throw new LogicException('Consuming a temporary password requires its own transaction.');
    }

    $pdo->beginTransaction();
    try {
        $customer = $pdo->prepare(
            "SELECT status_akun
             FROM customer
             WHERE id_customer = ?
             FOR UPDATE"
        );
        $customer->execute([$customerId]);
        if ($customer->fetchColumn() !== 'Aktif') {
            $pdo->commit();
            return false;
        }

        kosans_password_reset_expire_for_customer($pdo, $customerId);

        $request = $pdo->prepare(
            "SELECT status, temporary_password_hash, used_at,
                    expires_at > CURRENT_TIMESTAMP AS is_unexpired
             FROM password_reset_requests
             WHERE id_reset_request = ? AND id_customer = ?
             FOR UPDATE"
        );
        $request->execute([$requestId, $customerId]);
        $record = $request->fetch(PDO::FETCH_ASSOC);
        if (
            !$record ||
            $record['status'] !== 'approved' ||
            $record['used_at'] !== null ||
            (int) $record['is_unexpired'] !== 1 ||
            !is_string($record['temporary_password_hash']) ||
            !password_verify($candidate, $record['temporary_password_hash'])
        ) {
            $pdo->commit();
            return false;
        }

        $consume = $pdo->prepare(
            "UPDATE password_reset_requests
             SET used_at = CURRENT_TIMESTAMP
             WHERE id_reset_request = ?
               AND id_customer = ?
               AND status = 'approved'
               AND used_at IS NULL
               AND expires_at > CURRENT_TIMESTAMP"
        );
        $consume->execute([$requestId, $customerId]);
        if ($consume->rowCount() !== 1) {
            $pdo->commit();
            return false;
        }

        kosans_password_reset_write_audit(
            $pdo,
            $customerId,
            $requestId,
            'temporary_password_used',
            'tenant',
            $customerId
        );
        $pdo->commit();
        return true;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

function kosans_password_reset_record_password_changed(
    PDO $pdo,
    string $customerId,
    ?int $requestId = null
): void {
    if (!$pdo->inTransaction()) {
        throw new LogicException('Password-change audit must share the password update transaction.');
    }

    kosans_password_reset_write_audit(
        $pdo,
        $customerId,
        $requestId,
        'password_changed',
        'tenant',
        $customerId
    );
}

function kosans_password_reset_expire_for_customer(PDO $pdo, string $customerId): void
{
    $expired = $pdo->prepare(
        "SELECT id_reset_request
         FROM password_reset_requests
         WHERE id_customer = ?
           AND status = 'approved'
           AND used_at IS NULL
           AND expires_at <= CURRENT_TIMESTAMP
         ORDER BY id_reset_request
         FOR UPDATE"
    );
    $expired->execute([$customerId]);
    $requestIds = $expired->fetchAll(PDO::FETCH_COLUMN);
    if (!$requestIds) {
        return;
    }

    $update = $pdo->prepare(
        "UPDATE password_reset_requests
         SET status = 'expired'
         WHERE id_reset_request = ?
           AND status = 'approved'
           AND used_at IS NULL"
    );
    foreach ($requestIds as $requestId) {
        $update->execute([$requestId]);
        if ($update->rowCount() === 1) {
            kosans_password_reset_write_audit(
                $pdo,
                $customerId,
                (int) $requestId,
                'request_expired',
                'system',
                null
            );
        }
    }
}

function kosans_password_reset_expire_overdue(PDO $pdo): void
{
    if ($pdo->inTransaction()) {
        throw new LogicException('Expiring overdue requests requires its own transaction.');
    }

    $customerIds = $pdo->query(
        "SELECT DISTINCT id_customer
         FROM password_reset_requests
         WHERE status = 'approved'
           AND used_at IS NULL
           AND expires_at <= CURRENT_TIMESTAMP
         ORDER BY id_customer"
    )->fetchAll(PDO::FETCH_COLUMN);
    if (!$customerIds) {
        return;
    }

    $pdo->beginTransaction();
    try {
        $customerLock = $pdo->prepare(
            "SELECT id_customer FROM customer WHERE id_customer = ? FOR UPDATE"
        );
        foreach ($customerIds as $customerId) {
            $customerLock->execute([$customerId]);
            if ($customerLock->fetchColumn() !== false) {
                kosans_password_reset_expire_for_customer($pdo, (string) $customerId);
            }
        }
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

function kosans_password_reset_write_audit(
    PDO $pdo,
    string $customerId,
    ?int $requestId,
    string $eventType,
    string $actorType,
    ?string $actorId
): void {
    $statement = $pdo->prepare(
        "INSERT INTO security_audit_log
            (id_customer, id_reset_request, event_type, actor_type, actor_id)
         VALUES (?, ?, ?, ?, ?)"
    );
    $statement->execute([$customerId, $requestId, $eventType, $actorType, $actorId]);
}
