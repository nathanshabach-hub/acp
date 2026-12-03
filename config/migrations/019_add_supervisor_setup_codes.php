<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$connection = \Cake\Datasource\ConnectionManager::get('default');
$connection->execute(<<<'SQL'
CREATE TABLE IF NOT EXISTS supervisor_setup_codes (
    user_id BIGINT NOT NULL PRIMARY KEY,
    school_id BIGINT NOT NULL,
    code_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    credential_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    issued DATETIME NOT NULL,
    expires DATETIME NOT NULL,
    consumed DATETIME DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL);
echo "Migration completed successfully.\n";
