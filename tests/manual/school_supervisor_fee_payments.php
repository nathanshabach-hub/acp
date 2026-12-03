<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Service\SchoolSupervisorFeePayments;
use Cake\Datasource\ConnectionManager;

$db = ConnectionManager::get('default');
$db->execute('CREATE TEMPORARY TABLE conventionregistrations (id BIGINT PRIMARY KEY, user_id BIGINT NOT NULL) ENGINE=InnoDB');
$db->execute('CREATE TEMPORARY TABLE conventionregistrationteachers (id BIGINT PRIMARY KEY, conventionregistration_id BIGINT NOT NULL, teacher_id BIGINT NOT NULL) ENGINE=InnoDB');
$db->execute('CREATE TEMPORARY TABLE transactionteachers (conventionregistration_id BIGINT NOT NULL, conventionregistrationteacher_id BIGINT NULL, teacher_id BIGINT NULL, status INT NULL) ENGINE=InnoDB');
$db->execute('CREATE TEMPORARY TABLE school_supervisor_fee_payments (
    conventionregistrationteacher_id BIGINT PRIMARY KEY, paid TINYINT NOT NULL,
    updated_by BIGINT NOT NULL, updated_at DATETIME NOT NULL
) ENGINE=InnoDB');
$db->execute('INSERT INTO conventionregistrations VALUES (1, 100), (2, 200)');
$db->execute('INSERT INTO conventionregistrationteachers VALUES (10, 1, 110), (11, 1, 111), (12, 1, 112), (20, 2, 120)');
$service = new SchoolSupervisorFeePayments($db);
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
$service->save(1, 100, ['10', '11', '12'], ['10', '11'], []);
$ids = $service->paidIds(1, 100);
sort($ids);
$check($ids === [10, 11], 'Two school payments must be recorded.');
$check($service->billableIds(1, 100) === [10, 11], 'Only supervisors paid to school are billable.');
$check($service->billableIds(1, 200) === [], 'Another school must not see billable supervisors.');
$db->execute('INSERT INTO transactionteachers VALUES (1, NULL, 110, 3)');
$check($service->billableIds(1, 100) === [11], 'An existing convention invoice must not be billed again.');
$db->execute('UPDATE transactionteachers SET status = 4');
$check($service->billableIds(1, 100) === [10, 11], 'Cancelled convention charges can be billed again.');
$db->execute('UPDATE transactionteachers SET status = NULL');
$check($service->billableIds(1, 100) === [11], 'Legacy convention charges with no status must not be billed again.');
$db->execute('UPDATE transactionteachers SET conventionregistrationteacher_id = 10, teacher_id = NULL');
$check($service->billableIds(1, 100) === [11], 'Registration-linked convention charges must not be billed again.');
$db->execute('DELETE FROM transactionteachers');
$check($service->paidIds(1, 200) === [], 'Another school must not see the payments.');
$service->save(1, 100, ['10', '12'], ['12'], ['10']);
$ids = $service->paidIds(1, 100);
sort($ids);
$check($ids === [11, 12], 'Unchecking must reverse only the displayed supervisor; other pages must be preserved.');
$check($service->billableIds(1, 100) === [11, 12], 'Reversing a school payment updates billable supervisors.');
$reject(fn() => $service->save(1, 100, [11], [11], []), 'Stale changes must not overwrite another update.');
$reject(fn() => $service->save(1, 200, [10], [10], []), 'Another school must not update this registration.');
$reject(fn() => $service->save(1, 100, [10, 20], [10], []), 'Foreign registrations must be rejected atomically.');
$reject(fn() => $service->save(1, 100, [10], [11], []), 'Paid IDs must be among displayed IDs.');
$reject(fn() => $service->save(1, 100, [10, 10], [], []), 'Duplicate IDs must be rejected.');
$reject(fn() => $service->save(1, 100, ['bad'], [], []), 'Malformed IDs must be rejected.');
$ids = $service->paidIds(1, 100);
sort($ids);
$check($ids === [11, 12], 'Rejected requests must not change payment marks.');
echo "School supervisor fee tracking checks passed.\n";
