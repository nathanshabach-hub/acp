<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$db = \Cake\Datasource\ConnectionManager::get('default');
$column = $db->execute("SHOW COLUMNS FROM users LIKE 'school_kind'")->fetch('assoc');
if (!$column) {
    $db->execute('ALTER TABLE users ADD COLUMN school_kind VARCHAR(10) NULL DEFAULT NULL');
    $column = $db->execute("SHOW COLUMNS FROM users LIKE 'school_kind'")->fetch('assoc');
}
if (!$column || strtolower((string)$column['Type']) !== 'varchar(10)' || $column['Null'] !== 'YES') {
    throw new RuntimeException('users.school_kind must be a nullable VARCHAR(10).');
}
$db->getSchemaCollection()->describe('users', ['forceRefresh' => true]);
echo "School/HSSP classification storage ready. Existing accounts remain unclassified.\n";
