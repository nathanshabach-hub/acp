<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Service\SupervisorSetup;
use Cake\Database\Connection;
use Cake\Database\StatementInterface;
use Cake\Datasource\ConnectionManager;

// MySQL cannot join a temporary table to itself, so use a separate temporary school table.
final class SupervisorFixtureConnection extends Connection
{
    public function execute(string $sql, array $params = [], array $types = []): StatementInterface
    {
        return parent::execute(str_replace('JOIN users school', 'JOIN fixture_schools school', $sql), $params, $types);
    }
}

$db = new SupervisorFixtureConnection(ConnectionManager::get('default')->config());
$db->execute(
    'CREATE TEMPORARY TABLE users (
        id BIGINT PRIMARY KEY, school_id BIGINT NOT NULL, user_type VARCHAR(30) NOT NULL,
        first_name VARCHAR(100), last_name VARCHAR(100), email_address VARCHAR(255),
        password VARCHAR(255), status INT NOT NULL, activation_status INT NOT NULL,
        forgot_password_status INT NOT NULL DEFAULT 0
    ) ENGINE=InnoDB'
);
$db->execute(
    'CREATE TEMPORARY TABLE supervisor_setup_codes (
        user_id BIGINT PRIMARY KEY, school_id BIGINT NOT NULL, code_hash CHAR(64) NOT NULL,
        credential_hash CHAR(64) NOT NULL, issued DATETIME NOT NULL, expires DATETIME NOT NULL,
        consumed DATETIME DEFAULT NULL
    ) ENGINE=InnoDB'
);
$db->execute(
    'CREATE TEMPORARY TABLE fixture_schools (
        id BIGINT PRIMARY KEY, user_type VARCHAR(30) NOT NULL, status INT NOT NULL, activation_status INT NOT NULL
    ) ENGINE=InnoDB'
);
$db->execute("INSERT INTO fixture_schools VALUES (1, 'School', 1, 1), (2, 'School', 1, 1)");
$db->execute(
    "INSERT INTO users (id, school_id, user_type, first_name, last_name, email_address, password, status, activation_status) VALUES
    (1, 0, 'School', 'School', 'One', '', 'school', 1, 1),
    (2, 0, 'School', 'School', 'Two', '', 'school', 1, 1),
    (10, 1, 'Teacher_Parent', 'Active', 'Verified', 'a@example.invalid', NULL, 1, 1),
    (11, 1, 'Teacher_Parent', 'Active', 'Unverified', 'b@example.invalid', '', 1, 0),
    (12, 1, 'Teacher_Parent', 'Active', 'With Password', 'c@example.invalid', 'hash', 1, 1),
    (13, 1, 'Teacher_Parent', 'Inactive', 'Unverified', 'd@example.invalid', NULL, 0, 0),
    (14, 2, 'Teacher_Parent', 'Other', 'School', 'e@example.invalid', NULL, 1, 1),
    (15, 1, 'Teacher_Parent', 'Invalid', 'Verification', 'f@example.invalid', NULL, 1, 2)"
);
$portal = new SupervisorSetup($db);
$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$reject = static function (callable $call, string $message): void {
    try {
        $call();
    } catch (DomainException) {
        return;
    }
    throw new RuntimeException($message);
};

$preview = $portal->bulkSupervisors(1);
$check(array_map('intval', array_column($preview, 'id')) === [10, 11], 'Preview must include only active supervisors without passwords from the school.');
$check((int)$db->execute('SELECT COUNT(*) FROM supervisor_setup_codes')->fetchColumn(0) === 0, 'Preview must not issue codes.');
$portal->issue(11, 1);
$previousHash = $db->execute('SELECT code_hash FROM supervisor_setup_codes WHERE user_id = 11')->fetchColumn(0);
$reject(fn() => $portal->issueBulk(1), 'Recent issuance must reject the entire batch.');
$check((int)$db->execute('SELECT COUNT(*) FROM supervisor_setup_codes')->fetchColumn(0) === 1, 'A failed batch must roll back earlier codes.');
$check($db->execute('SELECT code_hash FROM supervisor_setup_codes WHERE user_id = 11')->fetchColumn(0) === $previousHash, 'A failed batch must preserve existing codes.');
$db->execute('UPDATE supervisor_setup_codes SET issued = DATE_SUB(NOW(), INTERVAL 2 MINUTE) WHERE user_id = 11');
$issued = $portal->issueBulk(1);
$check(array_column($issued, 'login_id') === ['SUP-10', 'SUP-11'], 'Batch must produce individual supervisor IDs.');
$check($issued[0]['code'] !== $issued[1]['code'], 'Each supervisor must receive a different code.');
foreach ($issued as $entry) {
    $id = (int)substr($entry['login_id'], 4);
    $hash = $db->execute('SELECT code_hash FROM supervisor_setup_codes WHERE user_id = ?', [$id])->fetchColumn(0);
    $check(hash_equals($hash, hash('sha256', $entry['code'])), 'Only the code hash must be stored.');
}
$portal->setup(11, $issued[1]['code'], 'test-password', 'test-password');
$check(password_verify('test-password', $db->execute('SELECT password FROM users WHERE id = 11')->fetchColumn(0)), 'Issued codes must work with supervisor setup.');
$reject(fn() => $portal->setup(11, $issued[1]['code'], 'test-password', 'test-password'), 'Setup codes must be single-use.');
$reject(fn() => $portal->issue(14, 1), 'Schools must not issue codes for another school.');
echo "Supervisor bulk setup checks passed.\n";
