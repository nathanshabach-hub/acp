<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$db = \Cake\Datasource\ConnectionManager::get('default');
foreach (['schedulingtimings', 'conventionseasons'] as $table) {
    $status = $db->execute('SHOW TABLE STATUS WHERE Name = ?', [$table])->fetch('assoc');
    if (!$status || strcasecmp((string)$status['Engine'], 'InnoDB') !== 0) {
        throw new RuntimeException($table . ' must use InnoDB for live match result protection.');
    }
}
$column = $db->execute("SHOW COLUMNS FROM conventionseasons LIKE 'knockout_schedule_token'")->fetch('assoc');
if (!$column) {
    $db->execute('ALTER TABLE conventionseasons ADD COLUMN knockout_schedule_token VARCHAR(64) NULL DEFAULT NULL');
    $column = $db->execute("SHOW COLUMNS FROM conventionseasons LIKE 'knockout_schedule_token'")->fetch('assoc');
}
if (!$column || strtolower((string)$column['Type']) !== 'varchar(64)' || $column['Null'] !== 'YES') {
    throw new RuntimeException('conventionseasons.knockout_schedule_token must be a nullable VARCHAR(64).');
}
$db->execute(
    'CREATE TABLE IF NOT EXISTS knockout_match_results (
        schedulingtiming_id BIGINT NOT NULL PRIMARY KEY,
        winner_key VARCHAR(40) NOT NULL,
        recorded_by_user_id BIGINT NOT NULL,
        modified DATETIME NOT NULL,
        CONSTRAINT fk_knockout_result_match FOREIGN KEY (schedulingtiming_id)
            REFERENCES schedulingtimings(id) ON DELETE RESTRICT ON UPDATE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
);
$fk = $db->execute(
    "SELECT rc.DELETE_RULE, kcu.COLUMN_NAME, kcu.REFERENCED_TABLE_NAME, kcu.REFERENCED_COLUMN_NAME
     FROM information_schema.REFERENTIAL_CONSTRAINTS rc
     INNER JOIN information_schema.KEY_COLUMN_USAGE kcu
       ON kcu.CONSTRAINT_SCHEMA=rc.CONSTRAINT_SCHEMA AND kcu.TABLE_NAME=rc.TABLE_NAME AND kcu.CONSTRAINT_NAME=rc.CONSTRAINT_NAME
     WHERE rc.CONSTRAINT_SCHEMA=DATABASE() AND rc.TABLE_NAME='knockout_match_results'
       AND rc.CONSTRAINT_NAME='fk_knockout_result_match'"
)->fetch('assoc');
if (!$fk || !in_array(strtoupper((string)$fk['DELETE_RULE']), ['RESTRICT', 'NO ACTION'], true)
    || $fk['COLUMN_NAME'] !== 'schedulingtiming_id' || $fk['REFERENCED_TABLE_NAME'] !== 'schedulingtimings'
    || $fk['REFERENCED_COLUMN_NAME'] !== 'id') {
    throw new RuntimeException('Live match results require a restrictive schedulingtimings foreign key.');
}
\Cake\Cache\Cache::clear('_cake_model_');
echo "Live knockout result storage ready.\n";
