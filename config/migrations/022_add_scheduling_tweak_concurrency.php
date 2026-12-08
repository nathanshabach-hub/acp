<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$db = \Cake\Datasource\ConnectionManager::get('default');
$column = $db->execute("SHOW COLUMNS FROM schedulingeventtweaks LIKE 'concurrent_students_at_once'")->fetch('assoc');
if (!$column) {
    $db->execute('ALTER TABLE schedulingeventtweaks ADD COLUMN concurrent_students_at_once INT NULL DEFAULT NULL');
    $column = $db->execute("SHOW COLUMNS FROM schedulingeventtweaks LIKE 'concurrent_students_at_once'")->fetch('assoc');
}
if (!$column || !preg_match('/^int(?:\(\d+\))?(?: unsigned)?$/i', (string)$column['Type']) || $column['Null'] !== 'YES') {
    throw new RuntimeException('schedulingeventtweaks.concurrent_students_at_once must be a nullable INT.');
}
\Cake\Cache\Cache::clear('_cake_model_');
echo "Scheduling tweak concurrency storage ready.\n";
