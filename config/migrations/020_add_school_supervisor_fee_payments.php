<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$db = \Cake\Datasource\ConnectionManager::get('default');
foreach (['conventionregistrations', 'conventionregistrationteachers'] as $name) {
    $table = $db->execute('SHOW TABLE STATUS WHERE Name = ?', [$name])->fetch('assoc');
    if (!$table || strcasecmp((string)$table['Engine'], 'InnoDB') !== 0) {
        throw new RuntimeException($name . ' must use InnoDB.');
    }
}
$db->execute(<<<'SQL'
CREATE TABLE IF NOT EXISTS school_supervisor_fee_payments (
    conventionregistrationteacher_id BIGINT NOT NULL PRIMARY KEY,
    paid TINYINT NOT NULL,
    updated_by BIGINT NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL);
$table = $db->execute('SHOW TABLE STATUS WHERE Name = ?', ['school_supervisor_fee_payments'])->fetch('assoc');
if (!$table || strcasecmp((string)$table['Engine'], 'InnoDB') !== 0) {
    throw new RuntimeException('school_supervisor_fee_payments must use InnoDB.');
}
echo "School supervisor fee tracking storage ready. No payment statuses changed.\n";
