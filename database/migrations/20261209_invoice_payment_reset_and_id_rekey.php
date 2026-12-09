<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$options = getopt('', [
    'database:',
    'apply',
    'confirm-production:',
    'database-backup:',
    'database-backup-sha256:',
    'pdf-archive:',
    'pdf-archive-sha256:',
    'mapping-file:',
    'marker-file:'
]);

$database = $options['database'] ?? '';
$apply = isset($options['apply']);
$productionConfirmation = 'RESET-KOSANS-TRANSACTIONS-20261209';

if (!is_string($database) || !preg_match('/^[A-Za-z0-9_]+$/D', $database)) {
    fwrite(STDERR, "Nama database tidak valid.\n");
    exit(2);
}

if ($database === 'kosans') {
    if (($options['confirm-production'] ?? '') !== $productionConfirmation) {
        fwrite(STDERR, "Database produksi memerlukan konfirmasi eksplisit.\n");
        exit(2);
    }

    foreach ([
        'database-backup' => 'database-backup-sha256',
        'pdf-archive' => 'pdf-archive-sha256'
    ] as $fileOption => $hashOption) {
        $path = $options[$fileOption] ?? '';
        $expectedHash = $options[$hashOption] ?? '';
        if (
            !is_string($path) ||
            !is_file($path) ||
            !is_string($expectedHash) ||
            !preg_match('/^[a-f0-9]{64}$/iD', $expectedHash) ||
            !hash_equals(strtolower($expectedHash), hash_file('sha256', $path))
        ) {
            fwrite(STDERR, "Backup produksi tidak ada atau hash tidak cocok: {$fileOption}.\n");
            exit(2);
        }
    }
} elseif (!preg_match('/^kosans_restore_verify_[A-Za-z0-9_]+$/D', $database)) {
    fwrite(STDERR, "Hanya database kosans atau schema restore-verification yang diizinkan.\n");
    exit(2);
}

$mappingFile = $options['mapping-file'] ?? '';
$markerFile = $options['marker-file'] ?? '';
if ($apply && (
    !is_string($mappingFile) ||
    $mappingFile === '' ||
    !is_string($markerFile) ||
    $markerFile === '' ||
    !is_dir(dirname($mappingFile)) ||
    !is_dir(dirname($markerFile)) ||
    file_exists($mappingFile) ||
    file_exists($markerFile)
)) {
    fwrite(STDERR, "Path mapping/marker tidak valid atau sudah ada; tidak ada perubahan dijalankan.\n");
    exit(2);
}

$host = getenv('KOSANS_DB_HOST');
$user = getenv('KOSANS_DB_USER');
$password = getenv('KOSANS_DB_PASSWORD');
$host = $host === false || $host === '' ? 'localhost' : $host;
$user = $user === false || $user === '' ? 'root' : $user;
$password = $password === false ? '' : $password;
$dsn = "mysql:host={$host};dbname={$database};charset=utf8mb4";

$entities = [
    'admin' => ['table' => 'admin', 'column' => 'id_admin', 'prefix' => 'ADM', 'temporary' => 'TMP-REKEY-ADM-'],
    'customer' => ['table' => 'customer', 'column' => 'id_customer', 'prefix' => 'PHN', 'temporary' => 'TMP-REKEY-PHN-'],
    'detail_sewa' => ['table' => 'detail_sewa', 'column' => 'id_sewa', 'prefix' => 'SWA', 'temporary' => 'TMP-REKEY-SWA-'],
    'reservasi' => ['table' => 'reservasi', 'column' => 'id_reservasi', 'prefix' => 'RSV', 'temporary' => 'TMP-REKEY-RSV-'],
    'keluhan' => ['table' => 'keluhan', 'column' => 'id_keluhan', 'prefix' => 'PRB', 'temporary' => 'TMP-REKEY-PRB-'],
    'pesan_kontak' => ['table' => 'pesan_kontak', 'column' => 'id_pesan', 'prefix' => 'MSG', 'temporary' => 'TMP-REKEY-MSG-'],
    'pengumuman' => ['table' => 'pengumuman', 'column' => 'id_pengumuman', 'prefix' => 'ANN', 'temporary' => 'TMP-REKEY-ANN-']
];

$transactionTables = [
    'invoice_snapshot_correction',
    'invoice_pdf_version',
    'invoice_snapshot',
    'invoice',
    'pembayaran'
];

$preservedTables = [
    'admin',
    'customer',
    'detail_sewa',
    'kamar',
    'jenis_kos',
    'reservasi',
    'keluhan',
    'pesan_kontak',
    'pengumuman'
];

$foreignKeys = [
    [
        'table' => 'detail_sewa',
        'name' => 'detail_sewa_ibfk_2',
        'column' => 'id_customer',
        'parent' => 'customer',
        'parent_column' => 'id_customer',
        'update' => 'RESTRICT',
        'delete' => 'RESTRICT'
    ],
    [
        'table' => 'reservasi',
        'name' => 'fk_reservasi_customer',
        'column' => 'id_customer',
        'parent' => 'customer',
        'parent_column' => 'id_customer',
        'update' => 'CASCADE',
        'delete' => 'CASCADE'
    ],
    [
        'table' => 'keluhan',
        'name' => 'fk_keluhan_customer',
        'column' => 'id_customer',
        'parent' => 'customer',
        'parent_column' => 'id_customer',
        'update' => 'CASCADE',
        'delete' => 'CASCADE'
    ]
];

$expectedForeignKeys = array_merge($foreignKeys, [
    [
        'table' => 'detail_sewa',
        'name' => 'detail_sewa_ibfk_1',
        'column' => 'id_kamar',
        'parent' => 'kamar',
        'parent_column' => 'id_kamar',
        'update' => 'RESTRICT',
        'delete' => 'RESTRICT'
    ],
    [
        'table' => 'invoice',
        'name' => 'fk_invoice_pembayaran',
        'column' => 'id_pembayaran',
        'parent' => 'pembayaran',
        'parent_column' => 'id_pembayaran',
        'update' => 'CASCADE',
        'delete' => 'RESTRICT'
    ],
    [
        'table' => 'invoice_pdf_version',
        'name' => 'fk_invoice_pdf_version_admin',
        'column' => 'id_admin',
        'parent' => 'admin',
        'parent_column' => 'id_admin',
        'update' => 'CASCADE',
        'delete' => 'SET NULL'
    ],
    [
        'table' => 'invoice_pdf_version',
        'name' => 'fk_invoice_pdf_version_invoice',
        'column' => 'id_invoice',
        'parent' => 'invoice',
        'parent_column' => 'id_invoice',
        'update' => 'CASCADE',
        'delete' => 'RESTRICT'
    ],
    [
        'table' => 'invoice_snapshot',
        'name' => 'fk_invoice_snapshot_invoice',
        'column' => 'id_invoice',
        'parent' => 'invoice',
        'parent_column' => 'id_invoice',
        'update' => 'CASCADE',
        'delete' => 'RESTRICT'
    ],
    [
        'table' => 'invoice_snapshot_correction',
        'name' => 'fk_invoice_snapshot_correction_admin',
        'column' => 'id_admin',
        'parent' => 'admin',
        'parent_column' => 'id_admin',
        'update' => 'CASCADE',
        'delete' => 'RESTRICT'
    ],
    [
        'table' => 'invoice_snapshot_correction',
        'name' => 'fk_invoice_snapshot_correction_snapshot',
        'column' => 'id_invoice',
        'parent' => 'invoice_snapshot',
        'parent_column' => 'id_invoice',
        'update' => 'CASCADE',
        'delete' => 'RESTRICT'
    ],
    [
        'table' => 'kamar',
        'name' => 'kamar_ibfk_1',
        'column' => 'id_jenis_kos',
        'parent' => 'jenis_kos',
        'parent_column' => 'id_jenis_kos',
        'update' => 'RESTRICT',
        'delete' => 'RESTRICT'
    ],
    [
        'table' => 'pembayaran',
        'name' => 'fk_pembayaran_admin_konfirmasi',
        'column' => 'id_admin_konfirmasi',
        'parent' => 'admin',
        'parent_column' => 'id_admin',
        'update' => 'CASCADE',
        'delete' => 'SET NULL'
    ],
    [
        'table' => 'pembayaran',
        'name' => 'fk_pembayaran_sewa',
        'column' => 'id_sewa',
        'parent' => 'detail_sewa',
        'parent_column' => 'id_sewa',
        'update' => 'CASCADE',
        'delete' => 'CASCADE'
    ]
]);

$deleteTriggers = [
    'trg_invoice_snapshot_no_delete' => [
        'table' => 'invoice_snapshot',
        'message' => 'Snapshot invoice tidak dapat dihapus.'
    ],
    'trg_invoice_snapshot_correction_no_delete' => [
        'table' => 'invoice_snapshot_correction',
        'message' => 'Riwayat koreksi snapshot tidak dapat dihapus.'
    ],
    'trg_invoice_pdf_version_no_delete' => [
        'table' => 'invoice_pdf_version',
        'message' => 'Riwayat versi PDF tidak dapat dihapus.'
    ]
];

$preservedTriggers = [
    'trg_invoice_snapshot_no_update' => [
        'table' => 'invoice_snapshot',
        'message' => 'Snapshot invoice tidak dapat diubah, gunakan koreksi append-only.'
    ],
    'trg_invoice_snapshot_correction_no_update' => [
        'table' => 'invoice_snapshot_correction',
        'message' => 'Riwayat koreksi snapshot hanya dapat ditambah.'
    ],
    'trg_invoice_pdf_version_no_update' => [
        'table' => 'invoice_pdf_version',
        'message' => 'Riwayat versi PDF hanya dapat ditambah.'
    ]
];

function kosans_migration_identifier($identifier)
{
    return '`' . str_replace('`', '``', $identifier) . '`';
}

function kosans_migration_table_count(PDO $pdo, $table)
{
    $statement = $pdo->query('SELECT COUNT(*) FROM ' . kosans_migration_identifier($table));
    return (int) $statement->fetchColumn();
}

function kosans_migration_rows(PDO $pdo, $table)
{
    return $pdo->query('SELECT * FROM ' . kosans_migration_identifier($table))->fetchAll(PDO::FETCH_ASSOC);
}

function kosans_migration_canonical_rows(array $rows)
{
    $canonical = [];
    foreach ($rows as $row) {
        $canonical[] = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    sort($canonical, SORT_STRING);
    return $canonical;
}

function kosans_migration_assert(PDO $pdo, $condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function kosans_migration_constraint_exists(PDO $pdo, $table, $name)
{
    $statement = $pdo->prepare("
        SELECT COUNT(*)
        FROM information_schema.REFERENTIAL_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND CONSTRAINT_NAME = ?
    ");
    $statement->execute([$table, $name]);
    return (int) $statement->fetchColumn() === 1;
}

function kosans_migration_trigger_exists(PDO $pdo, $name)
{
    $statement = $pdo->prepare("
        SELECT COUNT(*)
        FROM information_schema.TRIGGERS
        WHERE TRIGGER_SCHEMA = DATABASE()
          AND TRIGGER_NAME = ?
    ");
    $statement->execute([$name]);
    return (int) $statement->fetchColumn() === 1;
}

function kosans_migration_restore_foreign_keys(PDO $pdo, array $foreignKeys)
{
    foreach ($foreignKeys as $foreignKey) {
        if (kosans_migration_constraint_exists($pdo, $foreignKey['table'], $foreignKey['name'])) {
            continue;
        }

        $pdo->exec(
            'ALTER TABLE ' . kosans_migration_identifier($foreignKey['table']) .
            ' ADD CONSTRAINT ' . kosans_migration_identifier($foreignKey['name']) .
            ' FOREIGN KEY (' . kosans_migration_identifier($foreignKey['column']) . ')' .
            ' REFERENCES ' . kosans_migration_identifier($foreignKey['parent']) .
            ' (' . kosans_migration_identifier($foreignKey['parent_column']) . ')' .
            ' ON UPDATE ' . $foreignKey['update'] .
            ' ON DELETE ' . $foreignKey['delete']
        );
    }
}

function kosans_migration_restore_delete_triggers(PDO $pdo, array $triggers)
{
    foreach ($triggers as $name => $definition) {
        if (kosans_migration_trigger_exists($pdo, $name)) {
            continue;
        }

        $createStatement = $definition['create_statement'] ?? null;
        $characterSet = $definition['character_set_client'] ?? null;
        $collation = $definition['collation_connection'] ?? null;
        $sqlMode = $definition['sql_mode'] ?? null;
        if (
            !is_string($createStatement) ||
            !preg_match('/^[A-Za-z0-9_]+$/D', (string) $characterSet) ||
            !preg_match('/^[A-Za-z0-9_]+$/D', (string) $collation) ||
            !is_string($sqlMode)
        ) {
            throw new RuntimeException('Definisi trigger asli tidak lengkap: ' . $name);
        }

        $session = $pdo->query("
            SELECT @@SESSION.sql_mode AS sql_mode,
                   @@SESSION.character_set_client AS character_set_client,
                   @@SESSION.character_set_results AS character_set_results,
                   @@SESSION.collation_connection AS collation_connection
        ")->fetch();
        if (
            !preg_match('/^[A-Za-z0-9_]+$/D', $session['character_set_client']) ||
            !preg_match('/^[A-Za-z0-9_]+$/D', $session['collation_connection'])
        ) {
            throw new RuntimeException('Pengaturan character set koneksi tidak valid.');
        }
        try {
            $pdo->exec('SET SESSION sql_mode = ' . $pdo->quote($sqlMode));
            $pdo->exec('SET NAMES ' . $characterSet . ' COLLATE ' . $collation);
            $pdo->exec($createStatement);
        } finally {
            $pdo->exec('SET SESSION sql_mode = ' . $pdo->quote($session['sql_mode']));
            $pdo->exec(
                'SET NAMES ' . $session['character_set_client'] .
                ' COLLATE ' . $session['collation_connection']
            );
            $pdo->exec(
                'SET SESSION character_set_results = ' .
                $pdo->quote($session['character_set_results'])
            );
        }
    }
}

try {
    $pdo = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ]);

    $schemaStatement = $pdo->query("
        SELECT DEFAULT_CHARACTER_SET_NAME, DEFAULT_COLLATION_NAME
        FROM information_schema.SCHEMATA
        WHERE SCHEMA_NAME = DATABASE()
    ");
    $schema = $schemaStatement->fetch();
    kosans_migration_assert($pdo, (bool) $schema, 'Schema database tidak dapat diverifikasi.');

    $tableStatement = $pdo->query("
        SELECT TABLE_NAME, ENGINE
        FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_TYPE = 'BASE TABLE'
    ");
    $engines = [];
    foreach ($tableStatement->fetchAll() as $row) {
        $engines[$row['TABLE_NAME']] = $row['ENGINE'];
    }

    foreach (array_merge(array_keys($entities), $transactionTables, ['kamar', 'jenis_kos', 'kosans_id_sequence']) as $table) {
        kosans_migration_assert(
            $pdo,
            isset($engines[$table]) && $engines[$table] === 'InnoDB',
            'Tabel tidak ada atau bukan InnoDB: ' . $table
        );
    }

    $triggerStatement = $pdo->query("
        SELECT TRIGGER_NAME, EVENT_OBJECT_TABLE, ACTION_TIMING,
               EVENT_MANIPULATION, ACTION_STATEMENT
        FROM information_schema.TRIGGERS
        WHERE TRIGGER_SCHEMA = DATABASE()
    ");
    $existingTriggers = [];
    foreach ($triggerStatement->fetchAll() as $row) {
        $existingTriggers[$row['TRIGGER_NAME']] = $row;
    }
    foreach ($deleteTriggers as $name => $definition) {
        kosans_migration_assert(
            $pdo,
            isset($existingTriggers[$name]) &&
                $existingTriggers[$name]['EVENT_OBJECT_TABLE'] === $definition['table'] &&
                strpos($existingTriggers[$name]['ACTION_STATEMENT'], $definition['message']) !== false,
            'Trigger delete tidak sesuai baseline: ' . $name
        );
    }
    foreach ($preservedTriggers as $name => $definition) {
        kosans_migration_assert(
            $pdo,
            isset($existingTriggers[$name]) &&
                $existingTriggers[$name]['EVENT_OBJECT_TABLE'] === $definition['table'] &&
                $existingTriggers[$name]['ACTION_TIMING'] === 'BEFORE' &&
                $existingTriggers[$name]['EVENT_MANIPULATION'] === 'UPDATE' &&
                strpos($existingTriggers[$name]['ACTION_STATEMENT'], $definition['message']) !== false,
            'Trigger update tidak sesuai baseline: ' . $name
        );
    }
    kosans_migration_assert(
        $pdo,
        count($existingTriggers) === count($deleteTriggers) + count($preservedTriggers),
        'Daftar trigger berubah; migrasi dihentikan.'
    );

    $fkStatement = $pdo->query("
        SELECT k.TABLE_NAME, k.CONSTRAINT_NAME, k.COLUMN_NAME,
               k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME,
               r.UPDATE_RULE, r.DELETE_RULE
        FROM information_schema.KEY_COLUMN_USAGE k
        JOIN information_schema.REFERENTIAL_CONSTRAINTS r
          ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
         AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
         AND r.TABLE_NAME = k.TABLE_NAME
        WHERE k.CONSTRAINT_SCHEMA = DATABASE()
          AND k.REFERENCED_TABLE_NAME IS NOT NULL
    ");
    $existingForeignKeys = [];
    foreach ($fkStatement->fetchAll() as $row) {
        $existingForeignKeys[$row['TABLE_NAME'] . ':' . $row['CONSTRAINT_NAME']] = $row;
    }
    foreach ($expectedForeignKeys as $foreignKey) {
        $key = $foreignKey['table'] . ':' . $foreignKey['name'];
        $actual = $existingForeignKeys[$key] ?? null;
        kosans_migration_assert(
            $pdo,
            $actual !== null &&
                $actual['COLUMN_NAME'] === $foreignKey['column'] &&
                $actual['REFERENCED_TABLE_NAME'] === $foreignKey['parent'] &&
                $actual['REFERENCED_COLUMN_NAME'] === $foreignKey['parent_column'] &&
                $actual['UPDATE_RULE'] === $foreignKey['update'] &&
                $actual['DELETE_RULE'] === $foreignKey['delete'],
            'Foreign key tidak sesuai baseline: ' . $key
        );
    }
    kosans_migration_assert(
        $pdo,
        count($existingForeignKeys) === count($expectedForeignKeys),
        'Daftar foreign key berubah; migrasi dihentikan.'
    );

    $baselineCounts = [];
    foreach ($preservedTables as $table) {
        $baselineCounts[$table] = kosans_migration_table_count($pdo, $table);
    }
    $transactionCounts = [];
    foreach ($transactionTables as $table) {
        $transactionCounts[$table] = kosans_migration_table_count($pdo, $table);
    }

    $protectedIds = [
        'kamar.id_kamar' => $pdo->query('SELECT id_kamar FROM kamar ORDER BY BINARY id_kamar')->fetchAll(PDO::FETCH_COLUMN),
        'jenis_kos.id_jenis_kos' => $pdo->query('SELECT id_jenis_kos FROM jenis_kos ORDER BY BINARY id_jenis_kos')->fetchAll(PDO::FETCH_COLUMN)
    ];
    $beforeRows = [];
    foreach ($preservedTables as $table) {
        $beforeRows[$table] = kosans_migration_rows($pdo, $table);
    }

    $maps = [];
    foreach ($entities as $entity => $definition) {
        $column = kosans_migration_identifier($definition['column']);
        $table = kosans_migration_identifier($definition['table']);
        $ids = $pdo->query('SELECT ' . $column . ' FROM ' . $table . ' ORDER BY BINARY ' . $column)
            ->fetchAll(PDO::FETCH_COLUMN);
        $maps[$entity] = [];
        $number = 0;
        foreach ($ids as $oldId) {
            $number++;
            $newId = $definition['prefix'] . str_pad((string) $number, 3, '0', STR_PAD_LEFT);
            $temporaryId = $definition['temporary'] . str_pad((string) $number, 8, '0', STR_PAD_LEFT);
            kosans_migration_assert($pdo, !isset($maps[$entity][$oldId]), 'ID lama duplikat: ' . $entity);
            $maps[$entity][$oldId] = [
                'temporary_id' => $temporaryId,
                'new_id' => $newId
            ];
        }

        $currentIds = array_fill_keys($ids, true);
        foreach ($maps[$entity] as $entry) {
            kosans_migration_assert(
                $pdo,
                !isset($currentIds[$entry['temporary_id']]),
                'Benturan ID sementara pada tabel ' . $definition['table']
            );
        }
    }

    echo 'DATABASE=' . $database . PHP_EOL;
    echo 'MODE=' . ($apply ? 'APPLY' : 'DRY-RUN') . PHP_EOL;
    foreach ($transactionCounts as $table => $count) {
        echo 'DELETE ' . $table . '=' . $count . PHP_EOL;
    }
    foreach ($maps as $entity => $mapping) {
        echo 'REKEY ' . $entity . '=' . count($mapping) . PHP_EOL;
    }
    echo 'ROOM_IDS=' . count($protectedIds['kamar.id_kamar']) . '; TYPE_IDS=' . count($protectedIds['jenis_kos.id_jenis_kos']) . PHP_EOL;
    if (!$apply) {
        exit(0);
    }

    $mapDocument = [
        'database' => $database,
        'migration' => '20261209_invoice_payment_reset_and_id_rekey',
        'generated_at' => (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format(DateTimeInterface::ATOM),
        'entities' => $entities,
        'foreign_keys' => $expectedForeignKeys,
        'transaction_row_counts_before_reset' => $transactionCounts,
        'mapping' => $maps
    ];
    $mappingHandle = @fopen($mappingFile, 'x');
    if ($mappingHandle === false) {
        throw new RuntimeException('File mapping tidak dapat dibuat tanpa menimpa file lama.');
    }
    $mappingJson = json_encode(
        $mapDocument,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    if ($mappingJson === false || fwrite($mappingHandle, $mappingJson . PHP_EOL) !== strlen($mappingJson . PHP_EOL)) {
        fclose($mappingHandle);
        throw new RuntimeException('File mapping migrasi tidak dapat ditulis lengkap.');
    }
    fclose($mappingHandle);

    $markerHandle = @fopen($markerFile, 'x');
    if ($markerHandle === false) {
        throw new RuntimeException('Marker migrasi tidak dapat dibuat tanpa menimpa file lama.');
    }
    if (fwrite($markerHandle, "in_progress\n") !== strlen("in_progress\n")) {
        fclose($markerHandle);
        throw new RuntimeException('Marker migrasi tidak dapat ditulis lengkap.');
    }
    fclose($markerHandle);

    $droppedForeignKeys = [];
    $droppedTriggers = [];
    try {
        foreach ($deleteTriggers as $name => $definition) {
            $create = $pdo->query(
                'SHOW CREATE TRIGGER ' . kosans_migration_identifier($name)
            )->fetch();
            kosans_migration_assert(
                $pdo,
                is_array($create) &&
                    isset(
                        $create['SQL Original Statement'],
                        $create['sql_mode'],
                        $create['character_set_client'],
                        $create['collation_connection']
                    ),
                'Definisi trigger asli tidak dapat disimpan: ' . $name
            );
            $pdo->exec('DROP TRIGGER ' . kosans_migration_identifier($name));
            $droppedTriggers[$name] = array_merge($definition, [
                'create_statement' => $create['SQL Original Statement'],
                'sql_mode' => $create['sql_mode'],
                'character_set_client' => $create['character_set_client'],
                'collation_connection' => $create['collation_connection']
            ]);
        }
        foreach ($foreignKeys as $foreignKey) {
            $pdo->exec(
                'ALTER TABLE ' . kosans_migration_identifier($foreignKey['table']) .
                ' DROP FOREIGN KEY ' . kosans_migration_identifier($foreignKey['name'])
            );
            $droppedForeignKeys[] = $foreignKey;
        }

        $pdo->beginTransaction();
        try {
            foreach ($transactionTables as $table) {
                $pdo->exec('DELETE FROM ' . kosans_migration_identifier($table));
            }

            foreach ($entities as $entity => $definition) {
                $statement = $pdo->prepare(
                    'UPDATE ' . kosans_migration_identifier($definition['table']) .
                    ' SET ' . kosans_migration_identifier($definition['column']) . ' = ?' .
                    ' WHERE ' . kosans_migration_identifier($definition['column']) . ' = ?'
                );
                foreach ($maps[$entity] as $oldId => $entry) {
                    $statement->execute([$entry['temporary_id'], $oldId]);
                    kosans_migration_assert($pdo, $statement->rowCount() === 1, 'PK lama berubah saat migrasi: ' . $entity);
                }
            }

            foreach (['detail_sewa', 'reservasi', 'keluhan'] as $childTable) {
                $statement = $pdo->prepare(
                    'UPDATE ' . kosans_migration_identifier($childTable) .
                    ' SET id_customer = ? WHERE id_customer = ?'
                );
                foreach ($maps['customer'] as $oldId => $entry) {
                    $statement->execute([$entry['temporary_id'], $oldId]);
                }
            }

            foreach ($entities as $entity => $definition) {
                $statement = $pdo->prepare(
                    'UPDATE ' . kosans_migration_identifier($definition['table']) .
                    ' SET ' . kosans_migration_identifier($definition['column']) . ' = ?' .
                    ' WHERE ' . kosans_migration_identifier($definition['column']) . ' = ?'
                );
                foreach ($maps[$entity] as $entry) {
                    $statement->execute([$entry['new_id'], $entry['temporary_id']]);
                    kosans_migration_assert($pdo, $statement->rowCount() === 1, 'PK sementara berubah saat migrasi: ' . $entity);
                }
            }

            foreach (['detail_sewa', 'reservasi', 'keluhan'] as $childTable) {
                $statement = $pdo->prepare(
                    'UPDATE ' . kosans_migration_identifier($childTable) .
                    ' SET id_customer = ? WHERE id_customer = ?'
                );
                foreach ($maps['customer'] as $entry) {
                    $statement->execute([$entry['new_id'], $entry['temporary_id']]);
                }
            }

            foreach ($transactionTables as $table) {
                kosans_migration_assert(
                    $pdo,
                    kosans_migration_table_count($pdo, $table) === 0,
                    'Tabel transaksi belum kosong: ' . $table
                );
            }

            foreach ($preservedTables as $table) {
                kosans_migration_assert(
                    $pdo,
                    kosans_migration_table_count($pdo, $table) === $baselineCounts[$table],
                    'Jumlah record tabel yang dipertahankan berubah: ' . $table
                );

                $expectedRows = $beforeRows[$table];
                foreach ($expectedRows as &$row) {
                    foreach ([
                        'id_admin' => 'admin',
                        'id_customer' => 'customer',
                        'id_sewa' => 'detail_sewa',
                        'id_reservasi' => 'reservasi',
                        'id_keluhan' => 'keluhan',
                        'id_pesan' => 'pesan_kontak',
                        'id_pengumuman' => 'pengumuman'
                    ] as $column => $entity) {
                        if (isset($row[$column]) && isset($maps[$entity][$row[$column]])) {
                            $row[$column] = $maps[$entity][$row[$column]]['new_id'];
                        }
                    }
                }
                unset($row);
                $actualRows = kosans_migration_rows($pdo, $table);
                kosans_migration_assert(
                    $pdo,
                    kosans_migration_canonical_rows($expectedRows) === kosans_migration_canonical_rows($actualRows),
                    'Data non-ID berubah pada tabel yang dipertahankan: ' . $table
                );
            }

            foreach ([
                'detail_sewa' => 'customer',
                'reservasi' => 'customer',
                'keluhan' => 'customer'
            ] as $childTable => $parentTable) {
                $orphans = (int) $pdo->query(
                    'SELECT COUNT(*) FROM ' . kosans_migration_identifier($childTable) .
                    ' c LEFT JOIN customer p ON c.id_customer = p.id_customer' .
                    ' WHERE p.id_customer IS NULL'
                )->fetchColumn();
                kosans_migration_assert($pdo, $orphans === 0, 'Foreign key yatim setelah rekey: ' . $childTable);
            }

            foreach ([
                'tagihan' => 0,
                'invoice_pk' => 0,
                'invoice_no_' . (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Ym') => 0
            ] as $sequenceName => $lastValue) {
                $statement = $pdo->prepare("
                    INSERT INTO kosans_id_sequence (sequence_name, last_value)
                    VALUES (?, ?)
                    ON DUPLICATE KEY UPDATE last_value = VALUES(last_value)
                ");
                $statement->execute([$sequenceName, $lastValue]);
            }

            foreach ($entities as $entity => $definition) {
                $statement = $pdo->prepare("
                    INSERT INTO kosans_id_sequence (sequence_name, last_value)
                    VALUES (?, ?)
                    ON DUPLICATE KEY UPDATE last_value = GREATEST(last_value, VALUES(last_value))
                ");
                $statement->execute([$entity, count($maps[$entity])]);
            }

            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        kosans_migration_restore_foreign_keys($pdo, $droppedForeignKeys);
        $droppedForeignKeys = [];
        kosans_migration_restore_delete_triggers($pdo, $droppedTriggers);
        $droppedTriggers = [];

        foreach ($foreignKeys as $foreignKey) {
            kosans_migration_assert(
                $pdo,
                kosans_migration_constraint_exists($pdo, $foreignKey['table'], $foreignKey['name']),
                'Foreign key tidak pulih: ' . $foreignKey['name']
            );
        }
        foreach ($deleteTriggers as $name => $definition) {
            kosans_migration_assert(
                $pdo,
                kosans_migration_trigger_exists($pdo, $name),
                'Trigger tidak pulih: ' . $name
            );
        }
        $finalForeignKeyCount = (int) $pdo->query("
                SELECT COUNT(*)
                FROM information_schema.KEY_COLUMN_USAGE
                WHERE CONSTRAINT_SCHEMA = DATABASE()
                  AND REFERENCED_TABLE_NAME IS NOT NULL
        ")->fetchColumn();
        $finalTriggerCount = (int) $pdo->query("
                SELECT COUNT(*)
                FROM information_schema.TRIGGERS
                WHERE TRIGGER_SCHEMA = DATABASE()
        ")->fetchColumn();
        kosans_migration_assert(
            $pdo,
                $finalForeignKeyCount === count($expectedForeignKeys),
            'Jumlah foreign key berubah setelah migrasi.'
        );
        kosans_migration_assert(
                $pdo,
                $finalTriggerCount === count($deleteTriggers) + count($preservedTriggers),
                'Jumlah trigger berubah setelah migrasi.'
        );

        $finalRoomIds = $pdo->query('SELECT id_kamar FROM kamar ORDER BY BINARY id_kamar')->fetchAll(PDO::FETCH_COLUMN);
        $finalTypeIds = $pdo->query('SELECT id_jenis_kos FROM jenis_kos ORDER BY BINARY id_jenis_kos')->fetchAll(PDO::FETCH_COLUMN);
        kosans_migration_assert($pdo, $protectedIds['kamar.id_kamar'] === $finalRoomIds, 'ID kamar berubah.');
        kosans_migration_assert($pdo, $protectedIds['jenis_kos.id_jenis_kos'] === $finalTypeIds, 'ID jenis kos berubah.');

        $markerContent = [
            'status' => 'complete',
            'database' => $database,
            'completed_at' => (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format(DateTimeInterface::ATOM),
            'mapping_file' => basename($mappingFile)
        ];
        $markerBytes = file_put_contents(
            $markerFile,
            json_encode($markerContent, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL,
            LOCK_EX
        );
        if ($markerBytes === false) {
            throw new RuntimeException('Marker migrasi selesai tidak dapat ditulis.');
        }
        echo "MIGRATION_RESULT=PASS\n";
        echo 'MAPPING_FILE=' . $mappingFile . PHP_EOL;
        echo 'MARKER_FILE=' . $markerFile . PHP_EOL;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        try {
            kosans_migration_restore_foreign_keys($pdo, $droppedForeignKeys);
            kosans_migration_restore_delete_triggers($pdo, $droppedTriggers);
        } catch (Throwable $restoreException) {
            fwrite(STDERR, 'CRITICAL: constraint/trigger restoration failed: ' . $restoreException->getMessage() . PHP_EOL);
        }
        throw $exception;
    }
} catch (Throwable $exception) {
    fwrite(STDERR, 'MIGRATION_RESULT=FAIL: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
