<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/config/bootstrap.php';
\Cake\Routing\Router::reload();
(require dirname(__DIR__, 2) . '/config/routes.php')(\Cake\Routing\Router::createRouteBuilder('/'));

use App\Controller\Admin\UsersController;
use App\Middleware\ScopedPublicationCsrfMiddleware;
use App\View\Helper\PaginatorHelper;
use Cake\Datasource\ConnectionManager;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Exception\InvalidCsrfTokenException;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Http\Session;
use Cake\View\View;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

if (\App\Deployment\Environment::isHosted()) {
    throw new RuntimeException('Run classification fixtures locally only.');
}
$db = ConnectionManager::get('default');
$adminId = (int)$db->execute('SELECT id FROM admins WHERE status = 1 LIMIT 1')->fetchColumn(0);
if (!$adminId) {
    throw new RuntimeException('An active administrator is required.');
}
$baseId = 900000001000;
if ((int)$db->execute('SELECT COUNT(*) FROM conventionregistrations WHERE user_id >= ?', [$baseId])->fetchColumn(0)) {
    throw new RuntimeException('Fixture IDs overlap existing registrations.');
}
$schema = $db->execute('SHOW CREATE TABLE users')->fetch('num')[1];
$db->execute(preg_replace('/^CREATE TABLE /', 'CREATE TEMPORARY TABLE ', $schema));
for ($i = 0; $i < 55; $i++) {
    $kind = $i === 0 ? null : ($i === 1 ? 'school' : 'hssp');
    $db->execute(
        'INSERT INTO users (id, slug, user_type, school_kind, customer_code, first_name, email_address, created, status, activation_status) VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), 1, 1)',
        [$baseId + $i, 'classification-' . $i, 'School', $kind, 'CLASS' . $i, 'Classification ' . $i, 'classification-' . $i . '@example.invalid']
    );
}
$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
};
$controller = static function (?int $id, string $action, string $method = 'GET', array $body = [], array $query = []): UsersController {
    $session = new Session(['defaults' => 'php', 'ini' => ['session.use_cookies' => 0]]);
    $session->write(['admin_id' => $id]);
    $request = new ServerRequest([
        'session' => $session, 'post' => $body, 'query' => $query,
        'environment' => ['REQUEST_METHOD' => $method],
        'params' => ['prefix' => 'Admin', 'controller' => 'Users', 'action' => $action, 'pass' => [], 'plugin' => null, '_ext' => null],
    ]);
    \Cake\Routing\Router::setRequest($request);
    return new UsersController($request);
};
try {
    $controller(null, 'hssp')->hssp();
    throw new RuntimeException('Anonymous listing must be rejected.');
} catch (ForbiddenException) {
}
$schools = $controller($adminId, 'index');
$schools->index();
$ids = array_map(static fn($user) => (int)$user->id, $schools->viewBuilder()->getVar('users')->items()->toList());
sort($ids);
$check($ids === [$baseId, $baseId + 1], 'Schools list must include schools and unclassified accounts only.');
for ($i = 0; $i < 50; $i++) {
    $db->execute(
        'INSERT INTO users (id, slug, user_type, school_kind, customer_code, first_name, email_address, created, status, activation_status) VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), 1, 1)',
        [$baseId + 1000 + $i, 'classification-school-' . $i, 'School', 'school', 'SCHOOL' . $i, 'School fixture ' . $i, 'school-fixture-' . $i . '@example.invalid']
    );
}
$schools = $controller($adminId, 'index');
$schools->index();
$checkSchoolPagination = new PaginatorHelper(new View($schools->getRequest()));
$check($checkSchoolPagination->counter(['model' => 'Users']) === '1 of 2', 'Schools paginator must show the correct page count.');
$check(str_contains($checkSchoolPagination->numbers(), 'page=2') && str_contains($checkSchoolPagination->next(), 'page=2'), 'Schools paginator must link to the next page.');
$schoolsPage2 = $controller($adminId, 'index', 'GET', [], ['page' => 2]);
$schoolsPage2->index();
$check(count($schoolsPage2->viewBuilder()->getVar('users')->items()->toList()) === 2, 'Schools second page must retain the classification filter.');
$hssp = $controller($adminId, 'hssp');
$hssp->hssp();
$ids = array_map(static fn($user) => (int)$user->id, $hssp->viewBuilder()->getVar('users')->items()->toList());
$check(count($ids) === 50 && !in_array($baseId, $ids, true) && !in_array($baseId + 1, $ids, true), 'HSSP listing must paginate and exclude other account types.');
$checkHsspPagination = new PaginatorHelper(new View($hssp->getRequest()));
$check($checkHsspPagination->counter(['model' => 'Users']) === '1 of 2' && str_contains($checkHsspPagination->next(), 'page=2'), 'HSSP paginator must show and link to the next page.');
$secondPage = $controller($adminId, 'hssp', 'GET', [], ['page' => 2]);
$secondPage->hssp();
$check(count($secondPage->viewBuilder()->getVar('users')->items()->toList()) === 3, 'HSSP pagination must retain the classification filter.');
$secondPagePaginator = new PaginatorHelper(new View($secondPage->getRequest()));
$check($secondPagePaginator->counter(['model' => 'Users']) === '2 of 2' && str_contains($secondPagePaginator->prev(), 'page=1'), 'HSSP second page must link back to the first page.');
$search = $controller($adminId, 'hssp', 'GET', [], ['keyword' => 'CLASS2']);
$search->hssp();
$searchIds = array_map(static fn($user) => (int)$user->id, $search->viewBuilder()->getVar('users')->items()->toList());
$check(in_array($baseId + 2, $searchIds, true) && !in_array($baseId + 1, $searchIds, true), 'HSSP search must retain classification filtering.');
$postSearch = $controller($adminId, 'hssp', 'POST', ['Users' => ['keyword' => 'CLASS2']], ['page' => 2, 'keyword' => 'old']);
$postSearch->hssp();
$check($postSearch->viewBuilder()->getVar('keyword') === 'CLASS2' && $postSearch->viewBuilder()->getVar('users')->currentPage() === 1 && $postSearch->getRequest()->getQuery('keyword') === 'CLASS2', 'AJAX search must reset the page and retain the submitted keyword.');
$clearedSearch = $controller($adminId, 'hssp', 'POST', ['Users' => ['keyword' => '']], ['page' => 2, 'keyword' => 'old']);
$clearedSearch->hssp();
$check($clearedSearch->viewBuilder()->getVar('users')->currentPage() === 1 && $clearedSearch->getRequest()->getQuery('keyword') === null, 'Clearing AJAX search must reset the page and remove the old keyword.');

$input = ['Users' => ['school_kind' => 'hssp', 'first_name' => 'Changed', 'user_type' => 'Admin']];
$response = $controller($adminId, 'edit', 'POST', $input)->edit('classification-0');
$row = $db->execute('SELECT school_kind, first_name, user_type FROM users WHERE id = ?', [$baseId])->fetch('assoc');
$check($response && $response->getStatusCode() === 302 && $row === ['school_kind' => 'hssp', 'first_name' => 'Changed', 'user_type' => 'School'], 'Edit must save the classification and permitted fields without changing the login type: ' . json_encode($row));
$controller($adminId, 'edit', 'POST', ['Users' => ['school_kind' => '']])->edit('classification-0');
$check($db->execute('SELECT school_kind FROM users WHERE id = ?', [$baseId])->fetch('assoc')['school_kind'] === null, 'Edit must allow returning an account to unclassified.');
try {
    $controller($adminId, 'edit', 'POST', ['Users' => ['school_kind' => 'invalid']])->edit('classification-0');
    throw new RuntimeException('Invalid classifications must be rejected.');
} catch (BadRequestException) {
}
$controller($adminId, 'edit', 'POST', ['Users' => ['first_name' => 'Still unclassified']])->edit('classification-0');
$check($db->execute('SELECT school_kind FROM users WHERE id = ?', [$baseId])->fetch('assoc')['school_kind'] === null, 'Omitting the selector must preserve classification.');
$controller($adminId, 'edit', 'POST', ['Users' => ['first_name' => 'Still a school']])->edit('classification-1');
$check($db->execute('SELECT school_kind FROM users WHERE id = ?', [$baseId + 1])->fetch('assoc')['school_kind'] === 'school', 'Omitting the selector must not reset classified accounts.');
$new = ['Users' => ['school_kind' => 'hssp', 'customer_code' => 'CLASSNEW', 'first_name' => 'New HSSP', 'email_address' => 'classification-new@example.invalid']];
$controller($adminId, 'add', 'POST', $new)->add();
$row = $db->execute('SELECT school_kind, user_type FROM users WHERE customer_code = ?', ['CLASSNEW'])->fetch('assoc');
$check($row === ['school_kind' => 'hssp', 'user_type' => 'School'], 'New HSSP accounts must retain School login type.');
try {
    $controller($adminId, 'add', 'POST', ['Users' => ['school_kind' => 'invalid']])->add();
    throw new RuntimeException('Invalid new account classifications must be rejected.');
} catch (BadRequestException) {
}
try {
    $controller(null, 'edit', 'POST', ['Users' => ['school_kind' => 'hssp']])->edit('classification-0');
    throw new RuntimeException('Anonymous classification changes must be rejected.');
} catch (ForbiddenException) {
}
$entity = \Cake\ORM\TableRegistry::getTableLocator()->get('Users')->get($baseId + 1);
\Cake\ORM\TableRegistry::getTableLocator()->get('Users')->patchEntity($entity, ['school_kind' => 'hssp']);
$check($entity->school_kind === 'school', 'Other mass-assignment paths must not change classification.');

$batch = [
    'types' => [$baseId => 'school', $baseId + 1 => 'hssp', $baseId + 2 => 'hssp'],
    'original' => [$baseId => '', $baseId + 1 => 'school', $baseId + 2 => 'hssp'],
    'return_action' => 'index',
    'keyword' => 'CLASS',
];
$response = $controller($adminId, 'saveaccounttypes', 'POST', $batch)->saveaccounttypes();
$rows = $db->execute('SELECT id, school_kind, user_type FROM users WHERE id IN (?, ?, ?) ORDER BY id', [$baseId, $baseId + 1, $baseId + 2])->fetchAll('assoc');
$check($response->getStatusCode() === 302 && str_contains($response->getHeaderLine('Location'), 'keyword=CLASS'), 'Batch save must return to the filtered list.');
$check(array_column($rows, 'school_kind') === ['school', 'hssp', 'hssp'] && array_unique(array_column($rows, 'user_type')) === ['School'], 'Batch save must update different selections without changing account login types.');
$stale = [
    'types' => [$baseId => 'hssp', $baseId + 2 => 'school'],
    'original' => [$baseId => '', $baseId + 2 => 'hssp'],
    'return_action' => 'hssp',
];
$save = $controller($adminId, 'saveaccounttypes', 'POST', $stale);
$save->saveaccounttypes();
$rows = $db->execute('SELECT school_kind FROM users WHERE id IN (?, ?) ORDER BY id', [$baseId, $baseId + 2])->fetchAll('assoc');
$check(array_column($rows, 'school_kind') === ['school', 'school'], 'Batch save must not overwrite classifications changed since the page loaded.');
$messages = $save->getRequest()->getSession()->read('Flash.flash');
$check(str_contains((string)end($messages)['message'], 'Saved 1 of 2'), 'A partial save must report the conflict.');
$controller($adminId, 'saveaccounttypes', 'POST', [
    'types' => [$baseId + 1 => ''], 'original' => [$baseId + 1 => 'hssp'], 'return_action' => 'hssp',
])->saveaccounttypes();
$check($db->execute('SELECT school_kind FROM users WHERE id = ?', [$baseId + 1])->fetch('assoc')['school_kind'] === null, 'Batch save must allow returning a classified account to unclassified.');
foreach ([
    ['types' => [$baseId => 'invalid'], 'original' => [$baseId => 'school'], 'return_action' => 'index'],
    ['types' => [$baseId => 'hssp'], 'original' => [], 'return_action' => 'index'],
    ['types' => [$baseId => 'hssp'], 'original' => [$baseId => 'school'], 'return_action' => 'https://example.invalid'],
] as $invalid) {
    try {
        $controller($adminId, 'saveaccounttypes', 'POST', $invalid)->saveaccounttypes();
        throw new RuntimeException('Invalid batch submissions must be rejected.');
    } catch (BadRequestException) {
    }
}
$db->execute("INSERT INTO users (id, slug, user_type, school_kind) VALUES (?, 'classification-judge', 'Judge', NULL)", [$baseId + 100]);
$controller($adminId, 'saveaccounttypes', 'POST', [
    'types' => [$baseId + 100 => 'hssp'], 'original' => [$baseId + 100 => ''], 'return_action' => 'index',
])->saveaccounttypes();
$check($db->execute('SELECT school_kind FROM users WHERE id = ?', [$baseId + 100])->fetch('assoc')['school_kind'] === null, 'Batch save must not change non-school users.');
try {
    $controller(null, 'saveaccounttypes', 'POST', $batch)->saveaccounttypes();
    throw new RuntimeException('Anonymous batch changes must be rejected.');
} catch (ForbiddenException) {
}

$handler = new class implements RequestHandlerInterface {
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return new Response();
    }
};
$csrf = new ScopedPublicationCsrfMiddleware();
foreach (['add', 'edit', 'index', 'hssp', 'saveaccounttypes'] as $action) {
    $request = (new ServerRequest(['environment' => ['REQUEST_METHOD' => 'POST']]))
        ->withAttribute('params', ['prefix' => 'Admin', 'controller' => 'Users', 'action' => $action]);
    try {
        $csrf->process($request, $handler);
        throw new RuntimeException('CSRF token must be required for ' . $action . '.');
    } catch (InvalidCsrfTokenException) {
    }
}
echo "School/HSSP classification checks passed. Only a temporary table was changed.\n";
