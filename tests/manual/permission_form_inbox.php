<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Controller\Admin\AdminsController;
use App\Middleware\ScopedPublicationCsrfMiddleware;
use App\Service\PermissionFormSubmissions;
use App\View\AppView;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Exception\InvalidCsrfTokenException;
use Cake\Http\Exception\MethodNotAllowedException;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Http\Session;
use Cake\Routing\Router;
use Laminas\Diactoros\UploadedFile;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

Router::reload();
(require dirname(__DIR__, 2) . '/config/routes.php')(Router::createRouteBuilder('/'));
$root = TMP . 'permission-inbox-test-' . bin2hex(random_bytes(6));
$storage = new PermissionFormSubmissions($root);
$fixtures = [];
$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
};
$pdf = new TCPDF();
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->AddPage();
$pdf->Write(0, 'Isolated permission inbox fixture');
$contents = $pdf->Output('', 'S');
$session = new Session(['defaults' => 'php', 'ini' => ['session.use_cookies' => 0]]);
$session->write(['admin_id' => 1000, 'sess_admin_header_season_id' => 1000]);
$make = static function (bool $preview = false, string $method = 'GET', string $action = 'permissionforms') use ($session, $storage): AdminsController {
    $request = new ServerRequest([
        'session' => $session,
        'environment' => ['REQUEST_METHOD' => $method],
        'query' => $preview ? ['preview' => '1'] : [],
        'params' => ['prefix' => 'Admin', 'controller' => 'Admins', 'action' => $action, 'plugin' => null, '_ext' => null, 'pass' => []],
    ]);
    $request = $request->withAttribute('csrfToken', str_repeat('a', 64));
    Router::setRequest($request);
    $controller = new class($request) extends AdminsController {
        public PermissionFormSubmissions $testStorage;
        protected function permissionFormSubmissionService(): PermissionFormSubmissions
        {
            return $this->testStorage;
        }
    };
    $controller->testStorage = $storage;
    return $controller;
};

try {
    foreach ([
        ['schools', 1000, 1000, '2098-12-01 09:00:00'],
        ['adult_registration', 1000, 1000, '2098-12-03 10:00:00'],
        ['schools', 1000, 1000, '2098-12-03 11:00:00'],
        ['schools', 2000, 1000, '2098-12-02 12:00:00'],
        ['adult_registration', 1000, 2000, '2098-12-04 12:00:00'],
    ] as [$type, $userId, $seasonId, $date]) {
        $stream = tmpfile();
        if ($stream === false) {
            throw new RuntimeException('Unable to prepare inbox fixture PDF.');
        }
        try {
            fwrite($stream, $contents);
            rewind($stream);
            $item = $storage->submit(
                new UploadedFile($stream, strlen($contents), UPLOAD_ERR_OK, 'fixture.pdf', 'application/pdf'),
                $type, $userId, $userId, $seasonId, 'Fixture <School>'
            );
            $fixtures[] = array_replace($item, ['submitted_at' => $date]);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }
    file_put_contents($root . '/submissions.json', json_encode($fixtures, JSON_THROW_ON_ERROR));
    $groups = $storage->groupedForSeason(1000);
    $check(count($groups) === 2, 'Different school IDs must remain separate even with identical names.');
    $check($groups[0]['submitted_at'] === '2098-12-03 11:00:00'
        && count($groups[0]['submissions']) === 3 && count($groups[1]['submissions']) === 1,
        'Schools must be sorted by their latest submission, retaining every file only from the selected season.');
    $check($storage->groupedForSeason(3000) === [], 'An empty season must not show other seasons.');

    $controller = $make();
    $view = new AppView($controller->getRequest());
    $view->set(['permissionFormSchools' => $groups, 'convSD' => null]);
    $html = $view->render('Admin/Admins/permissionforms', false);
    $document = new DOMDocument();
    $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $check($xpath->query('//table/tbody/tr')->length === 2
        && $xpath->query('//table/tbody/tr[1]/td')->length === 3,
        'The inbox must render one three-column row per school.');
    $headers = [];
    foreach ($xpath->query('//table/thead/tr/th') as $header) {
        $headers[] = trim($header->textContent);
    }
    $check($headers === ['School', 'Submitted', 'File']
        && $xpath->query('//table/tbody/tr[1]/td[2]')->item(0)->textContent === '3 Dec 2098',
        'The inbox must omit the Form column and retain the latest submission date.');
    $check($xpath->query('//a[contains(@class, "js-permission-preview")]')->length === 4
        && str_contains($html, 'Fixture &lt;School&gt;') && !str_contains($html, 'Fixture <School>'),
        'Every stored file must have an escaped, labelled preview link.');
    $check($xpath->query('//dialog[@aria-labelledby="permission-form-preview-title"]//*[@id="permission-form-preview-pages"]')->length === 1
        && $xpath->query('//dialog//iframe | //dialog//embed | //dialog//object')->length === 0,
        'PDF previews must use a labelled rendered-page region, not the browser PDF plugin.');
    $check($xpath->query('//a[starts-with(@aria-label, "Delete ")]')->length === 4
        && $xpath->query('//form//input[@name="_csrfToken"]')->length === 4
        && str_contains($html, 'cannot be undone'),
        'Each submitted file must have a confirmed, CSRF-protected deletion control.');
    foreach ([false, true] as $preview) {
        $response = $make($preview)->downloadpermissionform($fixtures[0]['id']);
        $check($response->getType() === 'application/pdf'
            && str_contains($response->getHeaderLine('Cache-Control'), 'no-store'),
            'Both preview and download must serve a private PDF.');
        $check(str_contains($response->getHeaderLine('Content-Disposition'), 'attachment') === !$preview,
            'Preview must display inline while the existing download remains an attachment.');
        $check((string)$response->getBody() === $contents, 'The endpoint must serve the requested PDF unchanged.');
        foreach ([$fixtures[4]['id'], str_repeat('0', 32)] as $unavailableId) {
            try {
                $make($preview)->downloadpermissionform($unavailableId);
                throw new RuntimeException('Missing or other-season PDFs must not be accessible.');
            } catch (NotFoundException) {
            }
        }
    }
    try {
        $make()->deletepermissionform($fixtures[0]['id']);
        throw new RuntimeException('GET must not delete files.');
    } catch (MethodNotAllowedException) {
    }
    foreach (['anonymous', 'squad'] as $blockedRole) {
        if ($blockedRole === 'anonymous') {
            $session->delete('admin_id');
        } else {
            $session->write('admin_username', 'squad');
        }
        try {
            $make(false, 'POST', 'deletepermissionform')->deletepermissionform($fixtures[0]['id']);
            throw new RuntimeException('Unauthorised administrators must not delete files.');
        } catch (ForbiddenException) {
        } finally {
            $session->write('admin_id', 1000);
            $session->delete('admin_username');
        }
    }
    $handler = new class implements RequestHandlerInterface {
        public function handle(ServerRequestInterface $request): ResponseInterface
        {
            return new Response();
        }
    };
    try {
        $request = $make(false, 'POST', 'deletepermissionform')->getRequest()->withoutAttribute('csrfToken');
        (new ScopedPublicationCsrfMiddleware())->process($request, $handler);
        throw new RuntimeException('Deletion without a CSRF cookie/token must be rejected.');
    } catch (InvalidCsrfTokenException) {
    }
    foreach ([$fixtures[4]['id'], str_repeat('0', 32)] as $unavailableId) {
        try {
            $make(false, 'POST', 'deletepermissionform')->deletepermissionform($unavailableId);
            throw new RuntimeException('Missing or other-season files must not be deleted.');
        } catch (NotFoundException) {
        }
    }
    $check(count($storage->all()) === 5, 'Rejected deletion attempts must leave every submission intact.');
    $path = $storage->filePath($fixtures[0]);
    $response = $make(false, 'POST', 'deletepermissionform')->deletepermissionform($fixtures[0]['id']);
    $check($response->getStatusCode() === 302 && str_ends_with($response->getHeaderLine('Location'), '/admin/admins/permissionforms')
        && !is_file($path) && $storage->find($fixtures[0]['id']) === null && count($storage->all()) === 4,
        'Deletion must remove exactly the selected PDF and metadata record, then return to the inbox.');
    $check(!in_array($fixtures[0]['id'], array_column($storage->forRegistration(1000), 'id'), true),
        'A deleted submission must disappear from the school saved-copy list as well.');
    try {
        $make(true)->downloadpermissionform($fixtures[0]['id']);
        throw new RuntimeException('Deleted PDFs must no longer be previewable.');
    } catch (NotFoundException) {
    }
    try {
        $make(false, 'POST', 'deletepermissionform')->deletepermissionform($fixtures[0]['id']);
        throw new RuntimeException('Repeating a deletion must not affect a different submission.');
    } catch (NotFoundException) {
    }
    $missingPath = $storage->filePath($fixtures[1]);
    if (!rename($missingPath, $missingPath . '.held')) {
        throw new RuntimeException('Unable to prepare a missing-file fixture.');
    }
    try {
        try {
            $storage->delete($fixtures[1]['id'], 1000);
            throw new RuntimeException('A missing PDF must produce an explicit storage error.');
        } catch (RuntimeException $exception) {
            $check($exception->getMessage() === 'The submitted permission form file is missing.',
                'Missing files must not be reported as successfully deleted.');
        }
        $check($storage->find($fixtures[1]['id']) !== null && count($storage->all()) === 4,
            'A failed deletion must preserve the metadata and every other submission.');
    } finally {
        if (!rename($missingPath . '.held', $missingPath)) {
            throw new RuntimeException('Unable to restore the missing-file fixture.');
        }
    }
    $make(false, 'POST', 'deletepermissionform')->deletepermissionform($fixtures[3]['id']);
    $check(count($storage->groupedForSeason(1000)) === 1,
        'Deleting a school\'s last file must remove its empty inbox row.');
    foreach ($storage->all() as $item) {
        $check(file_get_contents($storage->filePath($item)) === $contents, 'Other submitted PDFs must remain unchanged.');
    }
    echo "Grouped permission inbox, private previews and deletion checks passed. Only isolated submission storage was used.\n";
} finally {
    foreach ($storage->all() as $item) {
        unlink($storage->filePath($item));
    }
    if (is_file($root . '/submissions.json')) {
        unlink($root . '/submissions.json');
    }
    if (is_dir($root . '/files')) {
        rmdir($root . '/files');
    }
    if (is_dir($root)) {
        rmdir($root);
    }
}
