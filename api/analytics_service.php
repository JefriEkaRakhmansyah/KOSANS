<?php

function analytics_timezone()
{
    return new DateTimeZone('Asia/Jakarta');
}

function analytics_subtract_month(DateTimeImmutable $date)
{
    $target = $date->modify('first day of this month')->modify('-1 month');
    $day = min((int) $date->format('j'), (int) $target->format('t'));

    return $target->setDate(
        (int) $target->format('Y'),
        (int) $target->format('n'),
        $day
    );
}

function analytics_subtract_year(DateTimeImmutable $date)
{
    $year = (int) $date->format('Y') - 1;
    $month = (int) $date->format('n');
    $first = $date->setDate($year, $month, 1);
    $day = min((int) $date->format('j'), (int) $first->format('t'));

    return $first->setDate($year, $month, $day);
}

function analytics_period_range($period)
{
    $timezone = analytics_timezone();
    $today = new DateTimeImmutable('today', $timezone);
    $endExclusive = $today->modify('+1 day');

    if ($period === '7d') {
        $start = $today->modify('-6 days');
    } elseif ($period === '1m') {
        $start = analytics_subtract_month($today);
    } elseif ($period === '1y') {
        $start = analytics_subtract_year($today);
    } elseif ($period === 'all') {
        return [
            'start' => null,
            'end' => null,
            'end_exclusive' => null,
        ];
    } else {
        throw new InvalidArgumentException('Rentang waktu laporan tidak valid.');
    }

    return [
        'start' => $start->format('Y-m-d'),
        'end' => $today->format('Y-m-d'),
        'end_exclusive' => $endExclusive->format('Y-m-d'),
    ];
}

function analytics_income_rows(PDO $pdo, array $range, $withoutDate = false)
{
    $dateCondition = $withoutDate
        ? 'p.tanggal_bayar IS NULL'
        : 'p.tanggal_bayar IS NOT NULL';
    $dateParameters = [];

    if (!$withoutDate && $range['start'] !== null) {
        $dateCondition .= ' AND p.tanggal_bayar >= ? AND p.tanggal_bayar < ?';
        $dateParameters = [
            $range['start'] . ' 00:00:00',
            $range['end_exclusive'] . ' 00:00:00',
        ];
    }

    $sql = "
        SELECT
            p.id_pembayaran,
            p.kode_tagihan,
            p.id_pembayaran_induk,
            p.nomor_cicilan,
            p.periode,
            p.tanggal_bayar,
            p.nominal,
            c.nama AS nama_penghuni,
            k.no_kamar
        FROM pembayaran p
        LEFT JOIN pembayaran induk
            ON induk.id_pembayaran = p.id_pembayaran_induk
        JOIN detail_sewa ds
            ON ds.id_sewa = COALESCE(induk.id_sewa, p.id_sewa)
        JOIN customer c ON c.id_customer = ds.id_customer
        JOIN kamar k ON k.id_kamar = ds.id_kamar
        WHERE p.status = 'Lunas'
          AND p.id_admin_konfirmasi IS NOT NULL
          AND p.tanggal_konfirmasi IS NOT NULL
          AND $dateCondition
          AND (
                (
                    p.id_pembayaran_induk IS NULL
                    AND NOT EXISTS (
                        SELECT 1
                        FROM cicilan_jadwal parent_schedule
                        WHERE parent_schedule.id_pembayaran_induk = p.id_pembayaran
                    )
                )
                OR
                (
                    p.id_pembayaran_induk IS NOT NULL
                    AND EXISTS (
                        SELECT 1
                        FROM cicilan_jadwal schedule
                        WHERE schedule.id_pembayaran_induk = p.id_pembayaran_induk
                          AND schedule.nomor_cicilan = p.nomor_cicilan
                    )
                    AND NOT EXISTS (
                        SELECT 1
                        FROM pembayaran later_payment
                        WHERE later_payment.id_pembayaran_induk = p.id_pembayaran_induk
                          AND later_payment.nomor_cicilan = p.nomor_cicilan
                          AND later_payment.status = 'Lunas'
                          AND later_payment.id_admin_konfirmasi IS NOT NULL
                          AND later_payment.tanggal_konfirmasi IS NOT NULL
                          AND later_payment.percobaan_cicilan > p.percobaan_cicilan
                    )
                )
          )
        ORDER BY p.tanggal_bayar DESC, p.id_pembayaran DESC
    ";

    $statement = $pdo->prepare($sql);
    $statement->execute($dateParameters);

    return $statement->fetchAll();
}

function analytics_expense_rows(PDO $pdo, array $range)
{
    $sql = "
        SELECT
            e.id_pengeluaran,
            e.tanggal_transaksi,
            e.judul,
            e.nominal,
            k.no_kamar
        FROM pengeluaran e
        LEFT JOIN kamar k ON k.id_kamar = e.id_kamar
        WHERE e.status = 'Aktif'
    ";
    $parameters = [];

    if ($range['start'] !== null) {
        $sql .= ' AND e.tanggal_transaksi >= ? AND e.tanggal_transaksi < ?';
        $parameters = [$range['start'], $range['end_exclusive']];
    }

    $sql .= ' ORDER BY e.tanggal_transaksi DESC, e.id_pengeluaran DESC';
    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);

    return $statement->fetchAll();
}

function analytics_current_arrears(PDO $pdo)
{
    $statement = $pdo->query("
        SELECT COALESCE(SUM(obligation.nominal), 0)
        FROM (
            SELECT p.nominal
            FROM pembayaran p
            WHERE p.id_pembayaran_induk IS NULL
              AND NOT (
                  p.status = 'Lunas'
                  AND p.id_admin_konfirmasi IS NOT NULL
                  AND p.tanggal_konfirmasi IS NOT NULL
              )
              AND NOT EXISTS (
                  SELECT 1
                  FROM cicilan_jadwal schedule
                  WHERE schedule.id_pembayaran_induk = p.id_pembayaran
              )

            UNION ALL

            SELECT schedule.nominal
            FROM cicilan_jadwal schedule
            WHERE NOT EXISTS (
                SELECT 1
                FROM pembayaran paid_installment
                WHERE paid_installment.id_pembayaran_induk = schedule.id_pembayaran_induk
                  AND paid_installment.nomor_cicilan = schedule.nomor_cicilan
                  AND paid_installment.nominal = schedule.nominal
                  AND paid_installment.status = 'Lunas'
                  AND paid_installment.id_admin_konfirmasi IS NOT NULL
                  AND paid_installment.tanggal_konfirmasi IS NOT NULL
            )
        ) obligation
    ");

    return (int) $statement->fetchColumn();
}

function analytics_unverified_lunas_count(PDO $pdo)
{
    $statement = $pdo->query("
        SELECT COUNT(*)
        FROM pembayaran
        WHERE status = 'Lunas'
          AND (
              id_admin_konfirmasi IS NULL
              OR tanggal_konfirmasi IS NULL
          )
    ");

    return (int) $statement->fetchColumn();
}

function analytics_month_label(DateTimeImmutable $date)
{
    $months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return $months[(int) $date->format('n') - 1] . ' ' . $date->format('Y');
}

function analytics_day_label(DateTimeImmutable $date)
{
    $months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return $date->format('d') . ' ' . $months[(int) $date->format('n') - 1];
}

function analytics_build_series(array $transactions, $period, array $range)
{
    $timezone = analytics_timezone();

    if ($period === '7d') {
        $mode = 'day';
        $start = new DateTimeImmutable($range['start'], $timezone);
        $end = new DateTimeImmutable($range['end'], $timezone);
    } elseif ($period === '1m') {
        $mode = 'week';
        $start = new DateTimeImmutable($range['start'], $timezone);
        $end = new DateTimeImmutable($range['end'], $timezone);
    } elseif ($period === '1y') {
        $mode = 'month';
        $start = new DateTimeImmutable($range['start'], $timezone);
        $end = new DateTimeImmutable($range['end'], $timezone);
    } else {
        if (!$transactions) {
            return [];
        }

        $dates = array_column($transactions, 'date');
        sort($dates, SORT_STRING);
        $start = new DateTimeImmutable($dates[0], $timezone);
        $end = new DateTimeImmutable($dates[count($dates) - 1], $timezone);
        $monthSpan = ((int) $end->format('Y') - (int) $start->format('Y')) * 12
            + (int) $end->format('n') - (int) $start->format('n');
        $mode = $monthSpan > 36 ? 'year' : 'month';
    }

    $buckets = [];
    if ($mode === 'day') {
        for ($cursor = $start; $cursor <= $end; $cursor = $cursor->modify('+1 day')) {
            $key = $cursor->format('Y-m-d');
            $buckets[$key] = [
                'label' => analytics_day_label($cursor),
                'start' => $key,
                'end' => $key,
                'income' => 0,
                'expense' => 0,
            ];
        }
    } elseif ($mode === 'week') {
        $index = 0;
        for ($cursor = $start; $cursor <= $end; $cursor = $cursor->modify('+7 days')) {
            $bucketEnd = $cursor->modify('+6 days');
            if ($bucketEnd > $end) {
                $bucketEnd = $end;
            }
            $key = 'week-' . $index++;
            $startLabel = analytics_day_label($cursor);
            $endLabel = analytics_day_label($bucketEnd);
            $buckets[$key] = [
                'label' => $startLabel === $endLabel ? $startLabel : $startLabel . '–' . $endLabel,
                'start' => $cursor->format('Y-m-d'),
                'end' => $bucketEnd->format('Y-m-d'),
                'income' => 0,
                'expense' => 0,
            ];
        }
    } elseif ($mode === 'month') {
        $cursor = $start->modify('first day of this month');
        $lastMonth = $end->modify('first day of this month');
        for (; $cursor <= $lastMonth; $cursor = $cursor->modify('+1 month')) {
            $key = $cursor->format('Y-m');
            $buckets[$key] = [
                'label' => analytics_month_label($cursor),
                'start' => $cursor->format('Y-m-01'),
                'end' => $cursor->modify('last day of this month')->format('Y-m-d'),
                'income' => 0,
                'expense' => 0,
            ];
        }
    } else {
        for ($year = (int) $start->format('Y'); $year <= (int) $end->format('Y'); $year++) {
            $key = (string) $year;
            $buckets[$key] = [
                'label' => $key,
                'start' => $key . '-01-01',
                'end' => $key . '-12-31',
                'income' => 0,
                'expense' => 0,
            ];
        }
    }

    foreach ($transactions as $transaction) {
        $date = new DateTimeImmutable($transaction['date'], $timezone);
        if ($mode === 'day') {
            $key = $date->format('Y-m-d');
        } elseif ($mode === 'week') {
            $daysFromStart = (int) $start->diff($date)->format('%a');
            $key = 'week-' . intdiv($daysFromStart, 7);
        } elseif ($mode === 'month') {
            $key = $date->format('Y-m');
        } else {
            $key = $date->format('Y');
        }

        if (isset($buckets[$key])) {
            $amountKey = $transaction['type'] === 'Pemasukan' ? 'income' : 'expense';
            $buckets[$key][$amountKey] += (int) $transaction['amount'];
        }
    }

    return array_values($buckets);
}

function analytics_report_data(PDO $pdo, $period)
{
    if (!in_array($period, ['7d', '1m', '1y', 'all'], true)) {
        throw new InvalidArgumentException('Rentang waktu laporan tidak valid.');
    }

    $range = analytics_period_range($period);
    $incomeRows = analytics_income_rows($pdo, $range);
    $expenseRows = analytics_expense_rows($pdo, $range);
    $undatedIncomeRows = analytics_income_rows(
        $pdo,
        ['start' => null, 'end' => null, 'end_exclusive' => null],
        true
    );

    $transactions = [];
    foreach ($incomeRows as $row) {
        $isInstallment = $row['id_pembayaran_induk'] !== null;
        $transactions[] = [
            'id' => (string) $row['id_pembayaran'],
            'reference' => (string) $row['kode_tagihan'],
            'date' => substr($row['tanggal_bayar'], 0, 10),
            'type' => 'Pemasukan',
            'description' => $isInstallment
                ? 'Cicilan ' . (int) $row['nomor_cicilan'] . ' · ' . $row['periode']
                : 'Tagihan ' . $row['periode'],
            'person' => (string) $row['nama_penghuni'],
            'room' => (string) $row['no_kamar'],
            'amount' => (int) $row['nominal'],
            'status' => 'Terverifikasi',
        ];
    }

    foreach ($expenseRows as $row) {
        $transactions[] = [
            'id' => (string) $row['id_pengeluaran'],
            'reference' => 'PGN' . (string) $row['id_pengeluaran'],
            'date' => (string) $row['tanggal_transaksi'],
            'type' => 'Pengeluaran',
            'description' => (string) $row['judul'],
            'person' => '',
            'room' => $row['no_kamar'] === null ? '' : (string) $row['no_kamar'],
            'amount' => (int) $row['nominal'],
            'status' => 'Aktif',
        ];
    }

    usort($transactions, function ($left, $right) {
        $dateOrder = strcmp($right['date'], $left['date']);
        return $dateOrder !== 0 ? $dateOrder : strcmp($right['id'], $left['id']);
    });

    $incomeTotal = 0;
    $expenseTotal = 0;
    foreach ($transactions as $transaction) {
        if ($transaction['type'] === 'Pemasukan') {
            $incomeTotal += $transaction['amount'];
        } else {
            $expenseTotal += $transaction['amount'];
        }
    }

    return [
        'period' => $period,
        'timezone' => 'Asia/Jakarta',
        'start_date' => $range['start'],
        'end_date' => $range['end'],
        'summary' => [
            'income' => $incomeTotal,
            'expense' => $expenseTotal,
            'profit' => $incomeTotal - $expenseTotal,
            'arrears_current' => analytics_current_arrears($pdo),
            'unverified_lunas_count' => analytics_unverified_lunas_count($pdo),
            'undated_verified_income_count' => count($undatedIncomeRows),
            'undated_verified_income_amount' => array_sum(array_map(
                function ($row) {
                    return (int) $row['nominal'];
                },
                $undatedIncomeRows
            )),
            'transaction_count' => count($transactions),
        ],
        'series' => analytics_build_series($transactions, $period, $range),
        'transactions' => $transactions,
    ];
}
