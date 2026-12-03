<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/config/bootstrap.php';
\Cake\Routing\Router::reload();
(require dirname(__DIR__, 2) . '/config/routes.php')(\Cake\Routing\Router::createRouteBuilder('/'));

use App\Controller\Admin\UsersController;
use App\Middleware\ScopedPublicationCsrfMiddleware;
use Cake\Datasource\ConnectionManager;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Exception\InvalidCsrfTokenException;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Http\Session;
use Laminas\Diactoros\UploadedFile;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

if (\App\Deployment\Environment::isHosted()) {
    throw new RuntimeException('Run CSV import fixtures locally only.');
}
$db = ConnectionManager::get('default');
$adminId = (int)$db->execute('SELECT id FROM admins WHERE status = 1 LIMIT 1')->fetchColumn(0);
if (!$adminId) {
    throw new RuntimeException('An active administrator is required.');
}
$schema = $db->execute('SHOW CREATE TABLE users')->fetch('num')[1];
$db->execute(preg_replace('/^CREATE TABLE /', 'CREATE TEMPORARY TABLE ', $schema));
$db->execute("INSERT INTO users (id, slug, user_type, school_kind, customer_code, first_name, email_address) VALUES (900000001000, 'existing-import-test', 'School', 'hssp', 'EXISTING', 'Existing', 'existing@example.invalid')");
$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
};
$upload = static function (string $content, string $name = 'schools.csv', int $error = UPLOAD_ERR_OK): UploadedFile {
    $stream = fopen('php://temp', 'w+');
    fwrite($stream, $content);
    rewind($stream);
    return new UploadedFile($stream, strlen($content), $error, $name, 'text/csv');
};
$controller = static function (?int $id, ?UploadedFile $file = null): UsersController {
    $session = new Session(['defaults' => 'php', 'ini' => ['session.use_cookies' => 0]]);
    $session->write(['admin_id' => $id]);
    return new UsersController(new ServerRequest([
        'session' => $session,
        'post' => ['Users' => ['csv_file' => $file]],
        'environment' => ['REQUEST_METHOD' => 'POST'],
        'params' => ['prefix' => 'Admin', 'controller' => 'Users', 'action' => 'csvimport'],
    ]));
};
$header = "#,BP Code,BP Name,Telephone 1,Telephone 2,E-Mail,Bill-to Street,Bill-to Block,Bill-to City,Bill-to Zip Code,Bill-to Country\n";
$csv = $header
    . "1,NEW1,\"New, School\",012345,,new1@example.invalid,Street,,City,4000,AU\n"
    . "2,EXISTING,Duplicate Code,012345,,other@example.invalid,Street,,City,4000,AU\n"
    . "3,NEW2,Duplicate Email,012345,,existing@example.invalid,Street,,City,4000,AU\n"
    . "4,NEW3,Other School,012345,,new3@example.invalid,Street,,City,4000,AU\n";
$import = $controller($adminId, $upload($csv));
$response = $import->csvimport();
$rows = $db->execute('SELECT customer_code, first_name, user_type, school_kind FROM users ORDER BY id')->fetchAll('assoc');
$check($response && $response->getStatusCode() === 302, 'A valid upload must redirect after import.');
$check(count($rows) === 3 && $rows[1]['first_name'] === 'New, School' && $rows[1]['user_type'] === 'School'
    && $rows[1]['school_kind'] === null && $rows[2]['customer_code'] === 'NEW3', 'Valid CSV rows must be imported as unclassified School accounts.');
$check($rows[0]['school_kind'] === 'hssp', 'Duplicate accounts must retain their classification.');
$messages = $import->getRequest()->getSession()->read('Flash.flash');
$text = implode(' ', array_column($messages, 'message'));
$check(str_contains($text, 'Customer code already exists = 1') && str_contains($text, 'Email already exists = 1')
    && str_contains($text, 'Total records imported = 2'), 'Import counts must report duplicates and successful saves.');

$typedHeader = rtrim($header, "\n") . ",Account Type\n";
$typedCsv = $typedHeader
    . "5,TYPE1,Type School,123,,type1@example.invalid,Street,,City,4000,AU, sChOoL \n"
    . "6,TYPE2,Type HSSP,123,,type2@example.invalid,Street,,City,4000,AU,HSSP\n"
    . "7,TYPE3,Type Blank,123,,type3@example.invalid,Street,,City,4000,AU,\n"
    . "8,TYPE4,Type Unclassified,123,,type4@example.invalid,Street,,City,4000,AU,Unclassified\n"
    . "9,EXISTING,Duplicate Code,123,,another@example.invalid,Street,,City,4000,AU,School\n";
$controller($adminId, $upload($typedCsv))->csvimport();
$rows = $db->execute("SELECT customer_code, user_type, school_kind FROM users WHERE customer_code IN ('TYPE1', 'TYPE2', 'TYPE3', 'TYPE4', 'EXISTING') ORDER BY customer_code")->fetchAll('assoc');
$check(array_column($rows, 'school_kind') === ['hssp', 'school', 'hssp', null, null]
    && array_unique(array_column($rows, 'user_type')) === ['School'], 'Account types must be saved for new accounts, with blanks unclassified and duplicates unchanged.');

$badType = $controller($adminId, $upload($typedHeader
    . "1,INVALID1,Would Be Valid,123,,invalid1@example.invalid,Street,,City,4000,AU,School\n"
    . "2,INVALID2,Invalid Type,123,,invalid2@example.invalid,Street,,City,4000,AU,Homeschool\n"));
$badType->csvimport();
$check(!$db->execute("SELECT id FROM users WHERE customer_code IN ('INVALID1', 'INVALID2')")->fetch('assoc'), 'An invalid account type must prevent the entire import.');
$messages = $badType->getRequest()->getSession()->read('Flash.flash');
$check(str_contains((string)end($messages)['message'], 'record 3 has an invalid Account Type'), 'Invalid account type errors must identify the record.');

$extra = $controller($adminId, $upload(rtrim($header, "\n") . ",Other\n1,EXTRA1,Extra Field,123,,extra1@example.invalid,Street,,City,4000,AU,HSSP\n"));
$extra->csvimport();
$check($db->execute("SELECT school_kind FROM users WHERE customer_code = 'EXTRA1'")->fetch('assoc')['school_kind'] === null, 'Unrelated extra columns must not classify an account.');
$messages = $extra->getRequest()->getSession()->read('Flash.flash');
$check(str_contains(implode(' ', array_column($messages, 'message')), 'not named Account Type'), 'Unrecognized extra columns must be reported.');

$bad = $controller($adminId, $upload($header . "5,NEW4,Not Imported,123,,new4@example.invalid,Street,,City,4000,AU\n6,BROKEN\n"));
$bad->csvimport();
$check(!$db->execute("SELECT id FROM users WHERE customer_code = 'NEW4'")->fetch('assoc'), 'A malformed later row must prevent the entire import.');
$messages = $bad->getRequest()->getSession()->read('Flash.flash');
$check(str_contains((string)end($messages)['message'], 'record 3 is incomplete'), 'Malformed CSV errors must identify the record.');
$export = $controller($adminId, $upload("ID,Customer Code,School/HSSP Name,Main Contact Person,Email,Telephone 1,Sign Up Date,Verified,Status,Submitted (all seasons),Account Type\n"));
$export->csvimport();
$messages = $export->getRequest()->getSession()->read('Flash.flash');
$check(str_contains((string)end($messages)['message'], 'older schools export has different columns'), 'Older exports must not be interpreted as an import template.');
foreach ([$upload($csv, 'schools.txt'), $upload('', 'schools.csv'), $upload('', 'schools.csv', UPLOAD_ERR_PARTIAL)] as $invalid) {
    $invalidController = $controller($adminId, $invalid);
    $invalidController->csvimport();
    $messages = $invalidController->getRequest()->getSession()->read('Flash.flash');
    $check(str_contains((string)end($messages)['message'], 'valid, non-empty CSV'), 'Invalid uploads must show an error.');
}
try {
    $controller(null, $upload($csv))->csvimport();
    throw new RuntimeException('Anonymous CSV imports must be rejected.');
} catch (ForbiddenException) {
}
$handler = new class implements RequestHandlerInterface {
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return new Response();
    }
};
$request = (new ServerRequest(['environment' => ['REQUEST_METHOD' => 'POST']]))
    ->withAttribute('params', ['prefix' => 'Admin', 'controller' => 'Users', 'action' => 'csvimport']);
try {
    (new ScopedPublicationCsrfMiddleware())->process($request, $handler);
    throw new RuntimeException('CSV import must require CSRF protection.');
} catch (InvalidCsrfTokenException) {
}
echo "School CSV import checks passed. Only a temporary table was changed.\n";
