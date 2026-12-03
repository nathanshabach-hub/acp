<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Controller\HearteventsController;
use App\Service\HeartEventAccess;
use App\Service\HeartEventFiles;
use Cake\Datasource\ConnectionManager;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Exception\MethodNotAllowedException;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Http\Session;
use Laminas\Diactoros\UploadedFile;

if (\App\Deployment\Environment::isHosted()) {
    throw new RuntimeException('Run these transactional fixture tests locally only.');
}
\Cake\Routing\Router::reload();
(require dirname(__DIR__, 2) . '/config/routes.php')(\Cake\Routing\Router::createRouteBuilder('/'));
$db = ConnectionManager::get('default');
$count = 0;
$check = static function (bool $ok, string $message) use (&$count): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
    $count++;
};
$reject = static function (callable $call, string $class, string $message) use ($check): void {
    try {
        $call();
    } catch (Throwable $error) {
        if (!$error instanceof $class) {
            throw $error;
        }
        $check(true, $message);
        return;
    }
    throw new RuntimeException($message);
};
$fixture = $db->execute(
    "SELECT r.id, r.user_id, s.student_id FROM conventionregistrations r
     JOIN users school ON school.id=r.user_id AND school.user_type='School' AND school.status=1 AND school.activation_status=1
     JOIN conventionregistrationstudents s ON s.conventionregistration_id=r.id AND s.user_id=r.user_id
     JOIN users u ON u.id=s.student_id AND u.school_id=r.user_id AND u.user_type='Student' AND u.status<>2
     LIMIT 1"
)->fetch('assoc');
if (!$fixture) {
    throw new RuntimeException('An active school and registered student are required.');
}
$schoolId = (int)$fixture['user_id'];
$regId = (int)$fixture['id'];
$studentId = (int)$fixture['student_id'];
$foreign = $db->execute(
    "SELECT r.id, r.user_id FROM conventionregistrations r
     JOIN users u ON u.id=r.user_id AND u.user_type='School' AND u.status=1 AND u.activation_status=1
     WHERE r.user_id<>? LIMIT 1", [$schoolId],
)->fetch('assoc');
if (!$foreign) {
    throw new RuntimeException('A second school registration is required.');
}
$access = new HeartEventAccess($db);
$registration = $access->registration($regId, $schoolId);
$check((int)$registration['user_id'] === $schoolId, 'Owned registration accepted');
$reject(fn() => $access->registration((int)$foreign['id'], $schoolId), ForbiddenException::class, 'Foreign registration denied');
$reject(fn() => $access->registration(0, $schoolId), ForbiddenException::class, 'Missing selection denied');
$reject(fn() => $access->registration($regId, $studentId), ForbiddenException::class, 'Student role denied');
$ids = $access->studentIds($registration, $schoolId, 'School');
$check(in_array($studentId, $ids, true), 'Owned registered student allowed');
$supervisor = $db->execute(
    "SELECT t.id, rt.conventionregistration_id FROM users t
     JOIN conventionregistrationteachers rt ON rt.teacher_id=t.id AND rt.user_id=t.school_id AND rt.status=1
     JOIN conventionregistrations r ON r.id=rt.conventionregistration_id AND r.user_id=t.school_id
     WHERE t.user_type='Teacher_Parent' AND t.status=1 AND t.activation_status=1 LIMIT 1"
)->fetch('assoc');
if (!$supervisor) {
    throw new RuntimeException('An active registered supervisor is required.');
}
$supervisorReg = $access->registration((int)$supervisor['conventionregistration_id'], (int)$supervisor['id']);
$check((int)$supervisorReg['id'] === (int)$supervisor['conventionregistration_id'], 'Registered supervisor accepted');
$reject(fn() => $access->registration(0, (int)$supervisor['id']), ForbiddenException::class, 'Supervisor cannot use an unrelated selection');
$assigned = $access->studentIds($supervisorReg, (int)$supervisor['id'], 'Teacher_Parent');
foreach ($assigned as $assignedId) {
    $check((bool)$db->execute(
        'SELECT id FROM conventionregistrationstudents WHERE conventionregistration_id=? AND student_id=? AND teacher_parent_id=?',
        [(int)$supervisorReg['id'], $assignedId, (int)$supervisor['id']],
    )->fetch('assoc'), 'Supervisor student list requires assignment');
}

$session = new Session(['defaults' => 'php', 'ini' => ['session.use_cookies' => 0]]);
$controller = static function (string $action, string $method = 'GET', array $data = [], ?int $selected = null) use ($session, $schoolId, $regId): HearteventsController {
    $session->write(['user_id' => $schoolId, 'user_type' => 'School',
        'sess_selected_convention_registration_id' => $selected ?? $regId, 'sess_selected_convention_id' => 1]);
    $request = new ServerRequest([
        'url' => '/heartevents/' . $action, 'session' => $session,
        'environment' => ['REQUEST_METHOD' => $method],
        'params' => ['controller' => 'Heartevents', 'action' => $action, 'pass' => [], 'prefix' => null, 'plugin' => null, '_ext' => null],
        'post' => $data,
    ]);
    \Cake\Routing\Router::setRequest($request);
    $controller = new HearteventsController($request);
    $controller->setResponse(new Response());
    return $controller;
};
$reject(fn() => $controller('viewlist', selected: (int)$foreign['id'])->viewlist(), ForbiddenException::class, 'Foreign listing denied');
$check($session->read('sess_selected_convention_registration_id') === null
    && $session->read('sess_selected_convention_id') === null, 'Invalid selection cleared');
$reject(fn() => $controller('viewlist', 'POST', ['action' => 'Delete', 'chkRecordId' => ['1) OR 1=1']])->viewlist(),
    ForbiddenException::class, 'Bulk SQL/mutation payload rejected');
$reject(fn() => $controller('addnew', 'POST', ['Heartevents' => ['student_id' => -1]])->addnew(),
    ForbiddenException::class, 'Foreign/unregistered student submission denied');
$reject(fn() => $controller('removedocument')->removedocument('missing'), MethodNotAllowedException::class, 'GET deletion denied');
$reject(fn() => $controller('download')->download('missing'), NotFoundException::class, 'Missing download denied');
$csrf = new \App\Middleware\ScopedPublicationCsrfMiddleware();
$handler = new class implements \Psr\Http\Server\RequestHandlerInterface {
    public function handle(\Psr\Http\Message\ServerRequestInterface $request): \Psr\Http\Message\ResponseInterface
    {
        return new Response();
    }
};
foreach (['addnew', 'removedocument', 'viewlist'] as $action) {
    $request = $controller($action, 'POST')->getRequest();
    $reject(fn() => $csrf->process($request, $handler), \Cake\Http\Exception\InvalidCsrfTokenException::class,
        "CSRF required for $action");
}

$meta = $db->execute('SHOW TABLE STATUS WHERE Name=?', ['heartevents'])->fetch('assoc');
$check($meta && strcasecmp((string)$meta['Engine'], 'InnoDB') === 0, 'Rollback-safe fixture table required');
$db->begin();
$privateFiles = new HeartEventFiles();
$source = tempnam(sys_get_temp_dir(), 'heart-upload-');
$storedFixture = null;
try {
    $base = $db->execute('SELECT * FROM heartevents LIMIT 1')->fetch('assoc');
    if (!$base) {
        throw new RuntimeException('An existing Events of the Heart fixture source is required.');
    }
    unset($base['id']);
    file_put_contents($source, "%PDF-1.4\n%%EOF\n");
    $storedFixture = $privateFiles->store(new UploadedFile($source, filesize($source), UPLOAD_ERR_OK, 'fixture.pdf'));
    $slug = 'heart-test-' . bin2hex(random_bytes(12));
    foreach ([$schoolId, (int)$foreign['user_id']] as $owner) {
        $row = array_replace($base, [
            'slug' => $owner === $schoolId ? $slug : $slug . '-foreign',
            'conventionregistration_id' => $regId, 'user_id' => $owner,
            'student_id' => $studentId, 'uploaded_by_user_id' => $owner,
            'mediafile_file_system_name' => $storedFixture['stored_name'],
            'mediafile_original_file_name' => 'fixture.pdf',
            'mediafile_title' => '<script>unsafe title</script>',
        ]);
        $db->execute('INSERT INTO heartevents (`' . implode('`,`', array_keys($row)) . '`) VALUES (' .
            implode(',', array_fill(0, count($row), '?')) . ')', array_values($row));
    }
    $listing = $controller('viewlist', 'POST', ['Heartevents' => ['keyword' => "' OR 1=1 --"]]);
    $listing->viewlist();
    $check($listing->viewBuilder()->getVar('heartevents')->items()->isEmpty(), 'SQL-like search stays bound');
    $listing = $controller('viewlist');
    $listing->viewlist();
    $foundFixture = false;
    foreach ($listing->viewBuilder()->getVar('heartevents') as $record) {
        $check((int)$record->user_id === $schoolId, 'Every visible submission belongs to the school');
        $foundFixture = $foundFixture || $record->slug === $slug;
    }
    $check($foundFixture, 'Owned submission remains visible');
    $view = $listing->createView();
    $html = $view->element('Heartevents/viewlist');
    $check(!str_contains($html, '<script>unsafe title</script>') && str_contains($html, '&lt;script&gt;unsafe title'),
        'Submission title escaped');
    $check(str_contains($html, '/heartevents/download/') && !str_contains($html, '/files/events_heart/'),
        'Listing links only to authorized downloads');
    $check(str_contains($html, 'method="post"') && str_contains($html, '/heartevents/removedocument/'),
        'Removal links generate POST forms');
    $download = $controller('download')->download($slug);
    $check((string)$download->getBody() === "%PDF-1.4\n%%EOF\n", 'Owned document downloads the saved bytes');
    $check($download->getHeaderLine('Content-Type') === 'application/octet-stream'
        && str_starts_with($download->getHeaderLine('Content-Disposition'), 'attachment')
        && str_contains($download->getHeaderLine('Cache-Control'), 'no-store'), 'Downloads are private attachments');
    $reject(fn() => $controller('download')->download($slug . '-foreign'), NotFoundException::class, 'Foreign-owned download denied');
    $reject(fn() => $controller('removedocument', 'POST')->removedocument($slug . '-foreign'), NotFoundException::class, 'Foreign-owned deletion denied');
    $deleted = $controller('removedocument', 'POST')->removedocument($slug);
    $check($deleted->getStatusCode() === 302 && !$db->execute('SELECT id FROM heartevents WHERE slug=?', [$slug])->fetch('assoc'),
        'Owned document deletion succeeds');
    $reject(fn() => $privateFiles->path($storedFixture['stored_name']), NotFoundException::class, 'Deleted file removed from private storage');
    $storedFixture = null;
} finally {
    $db->rollback();
    if ($storedFixture !== null) {
        $privateFiles->remove($storedFixture['stored_name']);
    }
    if (is_file($source)) {
        unlink($source);
    }
}

$root = sys_get_temp_dir() . '/heart-files-test-' . bin2hex(random_bytes(8));
mkdir($root, 0700);
$files = new HeartEventFiles($root . '/private', $root . '/legacy');
$source = $root . '/source';
$stored = null;
try {
    file_put_contents($source, '<?php echo "not a PDF";');
    $reject(fn() => $files->store(new UploadedFile($source, filesize($source), UPLOAD_ERR_OK, 'fake.pdf')),
        DomainException::class, 'Fake PDF rejected');
    $reject(fn() => $files->store(new UploadedFile($source, filesize($source), UPLOAD_ERR_OK, 'run.php')),
        DomainException::class, 'Executable upload rejected');
    $reject(fn() => $files->store(new UploadedFile($source, 11 * 1024 * 1024, UPLOAD_ERR_OK, 'large.pdf')),
        DomainException::class, 'Oversized upload rejected');
    file_put_contents($source, "%PDF-1.4\n%%EOF\n");
    $stored = $files->store(new UploadedFile($source, filesize($source), UPLOAD_ERR_OK, 'signed.pdf'));
    $check(is_file($files->path($stored['stored_name'])), 'Private upload downloadable');
    $check(preg_match('/^[a-f0-9]{32}\.pdf$/', $stored['stored_name']) === 1, 'Stored names are unpredictable');
    $reject(fn() => $files->path('../source'), NotFoundException::class, 'Path traversal denied');
    $files->remove($stored['stored_name']);
    $stored = null;
} finally {
    if ($stored !== null) {
        $files->remove($stored['stored_name']);
    }
    if (is_file($source)) {
        unlink($source);
    }
    if (is_dir($root . '/private')) {
        rmdir($root . '/private');
    }
    rmdir($root);
}
echo "PASS: $count Events of the Heart checks\n";
