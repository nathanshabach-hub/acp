<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/config/bootstrap.php';
\Cake\Routing\Router::reload();
(require dirname(__DIR__, 2) . '/config/routes.php')(\Cake\Routing\Router::createRouteBuilder('/'));

use Cake\Datasource\ConnectionManager;
use Cake\Http\ServerRequest;
use Cake\Http\Session;
use App\Controller\TransactionsController;

if (\App\Deployment\Environment::isHosted()) {
    throw new RuntimeException('Run supervisor billing fixtures locally only.');
}

$db = ConnectionManager::get('default');
$registration = $db->execute(
    "SELECT r.id, r.user_id FROM conventionregistrations r
     JOIN users u ON u.id = r.user_id
     JOIN conventionseasons s ON s.id = r.conventionseason_id
     WHERE u.user_type = 'School' AND u.status = 1 AND u.activation_status = 1
       AND r.price_per_student > 0 AND s.supervisor_registration_fees > 0
       AND (SELECT COUNT(*) FROM conventionregistrationteachers t WHERE t.conventionregistration_id = r.id) >= 3
       AND EXISTS (SELECT 1 FROM conventionregistrationstudents st WHERE st.conventionregistration_id = r.id)
     LIMIT 1"
)->fetch('assoc');
if (!$registration) {
    throw new RuntimeException('A registration with a student, three supervisors and configured prices is required.');
}
$teachers = $db->execute(
    'SELECT * FROM conventionregistrationteachers WHERE conventionregistration_id = ? ORDER BY id LIMIT 3',
    [$registration['id']]
)->fetchAll('assoc');
$student = $db->execute(
    'SELECT * FROM conventionregistrationstudents WHERE conventionregistration_id = ? ORDER BY id LIMIT 1',
    [$registration['id']]
)->fetch('assoc');

$schemas = [];
foreach (['conventionregistrationteachers', 'conventionregistrationstudents', 'school_supervisor_fee_payments',
    'transactions', 'transactionteachers', 'transactionstudents'] as $table) {
    $schemas[] = $db->execute("SHOW CREATE TABLE `$table`")->fetch('num')[1];
}
foreach ($schemas as $schema) {
    $db->execute(preg_replace('/^CREATE TABLE /', 'CREATE TEMPORARY TABLE ', $schema));
}
foreach ($teachers as $teacher) {
    $columns = array_keys($teacher);
    $db->execute(
        'INSERT INTO conventionregistrationteachers (`' . implode('`,`', $columns) . '`) VALUES (' .
        implode(',', array_fill(0, count($columns), '?')) . ')',
        array_values($teacher)
    );
}
$session = new Session(['defaults' => 'php', 'ini' => ['session.use_cookies' => 0]]);
$session->write([
    'user_id' => (int)$registration['user_id'],
    'user_type' => 'School',
    'sess_selected_convention_registration_id' => (int)$registration['id'],
]);
$controller = static function (string $method, array $data = []) use ($session): TransactionsController {
    return new TransactionsController(new ServerRequest([
        'session' => $session,
        'environment' => ['REQUEST_METHOD' => $method],
        'post' => $data,
        'params' => ['controller' => 'Transactions', 'action' => 'paymentsummary'],
    ]));
};
$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
};
$none = $controller('GET');
$none->paymentsummary();
$noneVars = $none->viewBuilder()->getVars();
$check($noneVars['pendingPaymentTeachers'] === 0 && (float)$noneVars['payableAmount'] === 0.0,
    'No supervisors are billable until paid to the school.');
$nonePost = $controller('POST', ['hidd_pay_type' => 'invoice', 'billable_teacher_ids' => '']);
$nonePost->paymentsummary();
$check((int)$db->execute('SELECT COUNT(*) FROM transactions')->fetchColumn(0) === 0,
    'An empty payment must not create a transaction.');

foreach (array_slice($teachers, 0, 2) as $teacher) {
    $db->execute(
        'INSERT INTO school_supervisor_fee_payments (conventionregistrationteacher_id, paid, updated_by, updated_at)
         VALUES (?, 1, ?, NOW())',
        [$teacher['id'], $registration['user_id']]
    );
}
$summary = $controller('GET');
$summary->paymentsummary();
$vars = $summary->viewBuilder()->getVars();
$check($vars['totalTeachersReg'] === 3 && $vars['teachersPaidToSchool'] === 2
    && $vars['pendingPaymentTeachers'] === 2, 'Only the two checked supervisors should be billed.');
$check((float)$vars['payableAmount'] === 2 * (float)$vars['pricePerTeacher'], 'The total must match two supervisor fees.');

$stale = $controller('POST', ['hidd_pay_type' => 'invoice', 'billable_teacher_ids' => '']);
$stale->paymentsummary();
$check((int)$db->execute('SELECT COUNT(*) FROM transactions')->fetchColumn(0) === 0, 'Stale submissions must not create transactions.');

$post = $controller('POST', [
    'hidd_pay_type' => 'invoice',
    'billable_teacher_ids' => implode(',', $vars['billableTeacherIds']),
]);
$response = $post->paymentsummary();
$check($response->getStatusCode() === 302, 'A teacher-only invoice request should succeed.');
$transaction = $db->execute('SELECT id, payable_amount FROM transactions')->fetch('assoc');
$check($transaction && (float)$transaction['payable_amount'] === (float)$vars['payableAmount'], 'Invoice total must match the summary.');
$rows = $db->execute('SELECT conventionregistrationteacher_id FROM transactionteachers ORDER BY conventionregistrationteacher_id')->fetchAll('assoc');
$check(array_map(static fn($row) => (int)$row['conventionregistrationteacher_id'], $rows) === $vars['billableTeacherIds'],
    'Invoice lines must contain the checked supervisors only.');

$db->execute(
    'INSERT INTO school_supervisor_fee_payments (conventionregistrationteacher_id, paid, updated_by, updated_at)
     VALUES (?, 1, ?, NOW())',
    [$teachers[2]['id'], $registration['user_id']]
);
$db->execute('UPDATE school_supervisor_fee_payments SET paid = 0 WHERE conventionregistrationteacher_id = ?', [$teachers[0]['id']]);
$columns = array_keys($student);
$db->execute(
    'INSERT INTO conventionregistrationstudents (`' . implode('`,`', $columns) . '`) VALUES (' .
    implode(',', array_fill(0, count($columns), '?')) . ')',
    array_values($student)
);
$after = $controller('GET');
$after->paymentsummary();
$afterVars = $after->viewBuilder()->getVars();
$check($afterVars['pendingPaymentTeachers'] === 1 && $afterVars['billableTeacherIds'] === [(int)$teachers[2]['id']],
    'A later school payment becomes billable without billing prior invoice lines again.');
$check($afterVars['pendingPaymentStudents'] === 1 && (float)$afterVars['payableAmount']
    === (float)$afterVars['netPayableAmountStudent'] + (float)$afterVars['pricePerTeacher'],
    'Student charges must remain included alongside eligible supervisor charges.');
$check((int)$db->execute('SELECT COUNT(*) FROM transactionteachers WHERE transaction_id = ?', [$transaction['id']])->fetchColumn(0) === 2,
    'Reversing a school payment must not change an existing invoice.');

echo "School supervisor billing checks passed. Only temporary tables were changed.\n";
