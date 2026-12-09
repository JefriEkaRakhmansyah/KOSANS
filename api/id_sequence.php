<?php

function kosans_allocate_id(PDO $pdo, $sequenceName)
{
    $prefixes = [
        'admin' => 'ADM',
        'customer' => 'PHN',
        'detail_sewa' => 'SWA',
        'reservasi' => 'RSV',
        'keluhan' => 'PRB',
        'tagihan' => 'TAG',
        'invoice_pk' => 'INV',
        'invoice' => 'INC',
        'pesan_kontak' => 'MSG',
        'pengumuman' => 'ANN'
    ];

    if (!isset($prefixes[$sequenceName])) {
        throw new InvalidArgumentException('Jenis ID berurutan tidak valid.');
    }

    return kosans_allocate_sequence_code($pdo, $sequenceName, $prefixes[$sequenceName]);
}

function kosans_allocate_monthly_invoice_number(PDO $pdo)
{
    $timezone = new DateTimeZone('Asia/Jakarta');
    $month = (new DateTimeImmutable('now', $timezone))->format('Ym');

    return kosans_allocate_sequence_code(
        $pdo,
        'invoice_no_' . $month,
        'KOS-' . $month . '-'
    );
}

function kosans_allocate_sequence_code(PDO $pdo, $sequenceName, $prefix)
{
    $prefixes = [
        'admin' => 'ADM',
        'customer' => 'PHN',
        'detail_sewa' => 'SWA',
        'reservasi' => 'RSV',
        'keluhan' => 'PRB',
        'tagihan' => 'TAG',
        'invoice_pk' => 'INV',
        'invoice' => 'INC',
        'pesan_kontak' => 'MSG',
        'pengumuman' => 'ANN'
    ];

    if (isset($prefixes[$sequenceName])) {
        if ($prefixes[$sequenceName] !== $prefix) {
            throw new InvalidArgumentException('Prefix ID berurutan tidak valid.');
        }
    } elseif (
        !preg_match('/^invoice_no_([0-9]{6})$/D', $sequenceName, $matches) ||
        $prefix !== 'KOS-' . $matches[1] . '-'
    ) {
        throw new InvalidArgumentException('Sequence nomor invoice tidak valid.');
    }

    $statement = $pdo->prepare("
        INSERT INTO kosans_id_sequence (sequence_name, last_value)
        VALUES (?, LAST_INSERT_ID(1))
        ON DUPLICATE KEY UPDATE last_value = LAST_INSERT_ID(last_value + 1)
    ");
    $statement->execute([$sequenceName]);
    $value = (int) $pdo->query("SELECT LAST_INSERT_ID()")->fetchColumn();
    if ($value < 1) {
        throw new RuntimeException('Nomor berurutan tidak dapat dialokasikan.');
    }

    return $prefix . str_pad((string) $value, 3, '0', STR_PAD_LEFT);
}
