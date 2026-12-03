<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/config/bootstrap.php';
\Cake\Routing\Router::reload();
(require dirname(__DIR__, 2) . '/config/routes.php')(\Cake\Routing\Router::createRouteBuilder('/'));

use App\Controller\Admin\UsersController;
use Cake\Datasource\ConnectionManager;
use Cake\Http\ServerRequest;
use Cake\Http\Session;
use Cake\Http\Exception\ForbiddenException;
use Laminas\Diactoros\UploadedFile;

if (\App\Deployment\Environment::isHosted()) {
    throw new RuntimeException('Run CSV export fixtures locally only.');
}
$db = ConnectionManager::get('default');
$adminId = $db->execute('SELECT id FROM admins WHERE status = 1 LIMIT 1')->fetchColumn(0);
if (!$adminId) {
    throw new RuntimeException('An active administrator is required for this local test.');
}
$firstId = 900000000000;
if ((int)$db->execute('SELECT COUNT(*) FROM conventionregistrations WHERE user_id >= ?', [$firstId])->fetchColumn(0) !== 0) {
    throw new RuntimeException('CSV fixture IDs overlap existing registrations.');
}
$schema = $db->execute('SHOW CREATE TABLE users')->fetch('num')[1];
$db->execute(preg_replace('/^CREATE TABLE /', 'CREATE TEMPORARY TABLE ', $schema));
for ($i = 0; $i < 105; $i++) {
    $db->execute(
        'INSERT INTO users (id, slug, user_type, customer_code, first_name, middle_name, email_address, phone, created, status, activation_status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?)',
        [$firstId + $i, 'csv-test-' . $i, 'School', 'CSV' . $i,
            $i === 0 ? '=unsafe' : ($i === 1 ? "School, \"One\"\nSecond line" : 'School ' . $i),
            'Contact ' . $i, 'csv-' . $i . '@example.invalid', $i === 0 ? '+612345' : '012345',
            $i === 2 ? 2 : 1, 1]
    );
}
$db->execute("INSERT INTO users (id, slug, user_type, first_name) VALUES (?, 'csv-other', 'Judge', 'Other')", [$firstId + 105]);
$db->execute("UPDATE users SET school_kind = 'school' WHERE id = ?", [$firstId]);
$db->execute("UPDATE users SET school_kind = 'hssp' WHERE id = ?", [$firstId + 1]);
$db->execute("UPDATE users SET customer_hash_from_csv = '7732', phone2 = '03456', bill_to_street = 'Street, One', bill_to_block = 'Block B', bill_to_city = 'City', bill_to_zip = '04000', bill_to_country = 'AU' WHERE id = ?", [$firstId]);
$db->execute('UPDATE users SET bill_to_street = ? WHERE id = ?', ['Street, ending \\', $firstId + 1]);
$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
};
$controller = static function (?int $id, string $method = 'GET'): UsersController {
    $session = new Session(['defaults' => 'php', 'ini' => ['session.use_cookies' => 0]]);
    $session->write(['admin_id' => $id, 'sess_admin_header_season_id' => 999999]);
    return new UsersController(new ServerRequest([
        'session' => $session,
        'query' => ['keyword' => 'no-matching-school', 'page' => 3],
        'environment' => ['REQUEST_METHOD' => $method],
        'params' => ['prefix' => 'Admin', 'controller' => 'Users', 'action' => 'exportschoolscsv'],
    ]));
};
try {
    $controller(null)->exportschoolscsv();
    throw new RuntimeException('An anonymous request must be rejected.');
} catch (ForbiddenException) {
}
$response = $controller((int)$adminId)->exportschoolscsv();
$check(str_contains($response->getHeaderLine('Content-Disposition'), 'attachment;'), 'CSV must be a download.');
$check(str_contains($response->getHeaderLine('Cache-Control'), 'no-store'), 'CSV must not be cached.');
$csv = (string)$response->getBody();
$check(str_starts_with($csv, "\xEF\xBB\xBF"), 'CSV must include a UTF-8 BOM.');
$stream = fopen('php://temp', 'w+');
fwrite($stream, substr($csv, 3));
rewind($stream);
$headers = fgetcsv($stream, 0, ',', '"', '');
$template = (string)$controller((int)$adminId)->downloadcsvformat()->getBody();
$templateStream = fopen('php://temp', 'w+');
fwrite($templateStream, $template);
rewind($templateStream);
$templateHeader = fgetcsv($templateStream, 0, ',', '"', '');
fclose($templateStream);
$check($headers === $templateHeader && $headers === ['#', 'BP Code', 'BP Name', 'Telephone 1', 'Telephone 2', 'E-Mail',
    'Bill-to Street', 'Bill-to Block', 'Bill-to City', 'Bill-to Zip Code', 'Bill-to Country', 'Account Type'], 'Export and template columns must match exactly.');
$rows = [];
while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
    $rows[$row[1]] = $row;
}
fclose($stream);
$check(count($rows) === 105, 'Export must include all schools across pages and ignore list filters.');
$check($rows['CSV0'] === ['7732', 'CSV0', "'=unsafe", "'+612345", '03456', 'csv-0@example.invalid',
    'Street, One', 'Block B', 'City', '04000', 'AU', 'School'], 'Export must map every template column and neutralize spreadsheet formulas.');
$check($rows['CSV1'][2] === "School, \"One\"\nSecond line" && $rows['CSV1'][6] === 'Street, ending \\', 'CSV quoting must preserve commas, quotes, newlines and backslashes.');
$check(isset($rows['CSV2']) && $rows['CSV2'][11] === 'Unclassified', 'Archived and unclassified accounts must be included.');
$check($rows['CSV1'][11] === 'HSSP', 'CSV must show the HSSP classification.');

$uploadStream = fopen('php://temp', 'w+');
fwrite($uploadStream, $csv);
rewind($uploadStream);
$session = new Session(['defaults' => 'php', 'ini' => ['session.use_cookies' => 0]]);
$session->write(['admin_id' => (int)$adminId]);
$import = new UsersController(new ServerRequest([
    'session' => $session,
    'post' => ['Users' => ['csv_file' => new UploadedFile($uploadStream, strlen($csv), UPLOAD_ERR_OK, 'export.csv')]],
    'environment' => ['REQUEST_METHOD' => 'POST'],
    'params' => ['prefix' => 'Admin', 'controller' => 'Users', 'action' => 'csvimport'],
]));
$importResponse = $import->csvimport();
$check($importResponse && $importResponse->getStatusCode() === 302, 'The newly generated export must be accepted by the importer.');
$messages = implode(' ', array_column($import->getRequest()->getSession()->read('Flash.flash'), 'message'));
$check(str_contains($messages, 'Customer code already exists = 105') && str_contains($messages, 'Total records imported = 0'), 'Re-importing the export must skip existing accounts.');
$check($db->execute('SELECT school_kind FROM users WHERE id = ?', [$firstId + 1])->fetch('assoc')['school_kind'] === 'hssp', 'Re-import must not change existing classifications.');
echo "School CSV export checks passed. Only a temporary table was changed.\n";
