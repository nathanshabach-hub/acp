<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Controller\ConventionregistrationsController;
use App\Middleware\ScopedPublicationCsrfMiddleware;
use App\Service\PermissionFormSubmissions;
use App\Service\SchoolPermissionForm;
use App\View\AppView;
use Cake\Datasource\ConnectionManager;
use Cake\Database\Connection;
use Cake\Database\StatementInterface;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Exception\InvalidCsrfTokenException;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Http\Session;
use Cake\Routing\Router;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

if (\App\Deployment\Environment::isHosted()) {
    throw new RuntimeException('Run school permission form fixtures locally only.');
}
Router::reload();
(require dirname(__DIR__, 2) . '/config/routes.php')(Router::createRouteBuilder('/'));
// MySQL cannot join the same temporary table twice; use an equivalent temporary copy.
class PermissionFixtureConnection extends Connection
{
    public function execute(string $sql, array $params = [], array $types = []): StatementInterface
    {
        $sql = str_replace('JOIN users supervisor ON', 'JOIN fixture_supervisor_users supervisor ON', $sql);
        return parent::execute($sql, $params, $types);
    }
}
$config = ConnectionManager::getConfig('default');
ConnectionManager::setConfig('permission_fixture', new PermissionFixtureConnection($config));
ConnectionManager::alias('permission_fixture', 'default');
$db = ConnectionManager::get('default');
foreach (['users', 'conventions', 'conventionregistrations', 'conventionregistrationteachers', 'conventionregistrationstudents', 'supervisor_agreements'] as $table) {
    $schema = $db->execute("SHOW CREATE TABLE $table")->fetch('num')[1];
    $db->execute(preg_replace('/^CREATE TABLE /', 'CREATE TEMPORARY TABLE ', $schema));
}
$schema = $db->execute('SHOW CREATE TABLE users')->fetch('num')[1];
$db->execute(preg_replace('/^CREATE (?:TEMPORARY )?TABLE `users`/', 'CREATE TEMPORARY TABLE `fixture_supervisor_users`', $schema));
$db->execute("INSERT INTO users (id, user_type, first_name, middle_name, status, activation_status, school_kind) VALUES (1000, 'School', 'Fixture School', 'Fixture Administrator', 1, 1, 'school')");
$db->execute("INSERT INTO conventions (id, name, status, created, modified) VALUES (1000, 'Fixture Convention', 1, NOW(), NOW())");
$db->execute('INSERT INTO conventionregistrations (id, user_id, convention_id, conventionseason_id, season_id, season_year, status) VALUES (1000, 1000, 1000, 1000, 1, 2098, 1)');
$root = TMP . 'school-permission-test-' . bin2hex(random_bytes(6));
$storage = new PermissionFormSubmissions($root);
$make = static function (string $method = 'GET', array $body = [], int $userId = 1000, int $registrationId = 1000, string $action = 'permissionsformschools') use ($storage): ConventionregistrationsController {
    $session = new Session(['defaults' => 'php', 'ini' => ['session.use_cookies' => 0]]);
    $session->write(['user_id' => $userId, 'user_type' => 'School', 'sess_selected_convention_registration_id' => $registrationId]);
    $request = new ServerRequest([
        'session' => $session,
        'environment' => ['REQUEST_METHOD' => $method],
        'post' => $body,
        'params' => ['controller' => 'Conventionregistrations', 'action' => $action, 'plugin' => null, '_ext' => null, 'pass' => []],
    ]);
    $request = $request->withAttribute('csrfToken', str_repeat('a', 64));
    Router::setRequest($request);
    $controller = new class($request) extends ConventionregistrationsController {
        public PermissionFormSubmissions $testStorage;
        protected function permissionFormSubmissionService(): PermissionFormSubmissions
        {
            return $this->testStorage;
        }
    };
    $controller->testStorage = $storage;
    return $controller;
};
$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
};
$values = [
    'school_name' => 'Fixture School',
    'convention_name' => 'Fixture Convention',
    'season_year' => '2098',
    'ack_permission' => '1',
    'ack_privilege' => '1',
    'ack_risks' => '1',
    'ack_activities' => '1',
    'ack_transport' => '1',
    'ack_competitions' => '1',
    'ack_responsibility' => '1',
    'notes' => "Fixture note <script>alert('no');</script>\nSecond line",
    'first_aid_officer' => 'Test Officer',
    'training_updated' => '03/12/2097',
    'signatories' => 'Test Signatory',
    'position' => 'Principal',
    'phone' => '12345678',
    'date' => '03/12/2098',
];
$body = ['fields' => $values, 'registration_id' => '1000'];
try {
    $get = $make();
    $get->permissionsformschools();
    $view = new AppView($get->getRequest());
    $view->set($get->viewBuilder()->getVars());
    $html = $view->render('Conventionregistrations/permissionsformschools', false);
    $check(str_contains($html, 'type="submit" form="school-permission-form"')
        && str_contains($html, 'name="_csrfToken"')
        && str_contains($html, 'name="registration_id"')
        && !str_contains($html, 'window.print()'), 'The form must POST with a CSRF token and bound registration.');
    $check(count($storage->all()) === 0, 'Viewing a form must not create a submission.');
    $document = new DOMDocument();
    $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $check($xpath->query('//input[@type="checkbox" and @required]')->length === 7
        && $xpath->query('//input[@type="checkbox" and @checked]')->length === 0,
        'All seven acknowledgements must render as required, initially unticked checkboxes.');

    $anonymous = $make('POST', $body, 0);
    $check($anonymous->permissionsformschools()?->getStatusCode() === 302, 'Anonymous submissions must redirect to login.');
    try {
        $make('POST', $body, 1000, 1001)->permissionsformschools();
        throw new RuntimeException('An unowned registration must be rejected.');
    } catch (ForbiddenException) {
    }
    $changedRegistration = $make('POST', array_replace($body, ['registration_id' => '1001']));
    $check($changedRegistration->permissionsformschools()?->getStatusCode() === 302 && count($storage->all()) === 0,
        'A stale registration must not save a submission.');

    $invalid = $body;
    unset($invalid['fields']['ack_permission']);
    $invalid['fields']['notes'] = 'Keep my notes';
    $invalidController = $make('POST', $invalid);
    $check($invalidController->permissionsformschools() === null && count($storage->all()) === 0
        && $invalidController->viewBuilder()->getVar('formValues')['notes'] === 'Keep my notes',
        'An unticked box must reject saving without losing entered values.');
    $invalidView = new AppView($invalidController->getRequest());
    $invalidView->set($invalidController->viewBuilder()->getVars());
    $invalidHtml = $invalidView->render('Conventionregistrations/permissionsformschools', false);
    $document->loadHTML($invalidHtml, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $check($xpath->query('//input[@type="checkbox" and @checked]')->length === 6,
        'Previously ticked boxes must remain ticked when validation fails.');
    foreach ([
        ['signatories' => ''],
        ['ack_risks' => []],
        ['ack_risks' => '0'],
        ['ack_risks' => 'on'],
        ['ack_risks' => 'AB'],
        ['notes' => str_repeat('x', 4001)],
        ['season_year' => 'not a year'],
    ] as $bad) {
        try {
            (new SchoolPermissionForm())->validate(array_replace($values, $bad));
            throw new RuntimeException('Invalid form values must be rejected.');
        } catch (InvalidArgumentException) {
        }
    }

    $submitted = $make('POST', $body);
    $response = $submitted->permissionsformschools();
    $check($response?->getStatusCode() === 302 && str_contains($response->getHeaderLine('Location'), '/conventionregistrations/permissionsforms'),
        'A successful submission must return to the school portal, not the admin area.');
    $inbox = $storage->forSeason(1000);
    $check(count($inbox) === 1 && $inbox[0]['form_type'] === 'schools'
        && $inbox[0]['user_id'] === 1000 && $inbox[0]['conventionregistration_id'] === 1000,
        'The submission must appear in the existing admin season inbox for the owning school.');
    $path = $storage->filePath($inbox[0]);
    $pdf = file_get_contents($path);
    $check(str_starts_with($pdf, '%PDF-') && str_contains($pdf, '%%EOF')
        && (new finfo(FILEINFO_MIME_TYPE))->file($path) === 'application/pdf', 'The saved submission must be a complete PDF.');
    $process = proc_open(['pdftotext', '-layout', $path, '-'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to inspect the submitted PDF with pdftotext.');
    }
    $text = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $check(proc_close($process) === 0, 'The submitted PDF must be readable: ' . $errors);
    foreach (['Test Signatory', 'Test Officer', 'Principal', '12345678', 'Fixture School',
        'Fixture Convention', '2098', 'Fixture note', 'Second line', '03/12/2097', '03/12/2098'] as $value) {
        $check(str_contains($text, $value), 'The PDF must preserve the submitted value: ' . $value . "\nActual PDF text:\n" . $text);
    }
    $check(substr_count($text, "\u{2611}") === 7, 'All seven ticked boxes must appear in the submitted PDF.');
    $plainText = preg_replace('/\s+/u', ' ', $text);
    foreach ([
        'parent/guardian permission and consent',
        'may be revoked at any time for cause',
        'photographs and video footage may be used',
        'Students under protection orders',
        'assume all risks associated with convention participation',
        'Activities prior to, during, and after convention week',
        'Transportation to and from the convention',
        'Participation in competitions and activities',
        'Direct responsibility of participating students',
        'releases Southern Cross Educational Enterprises Ltd.',
        'my ticked boxes and typed name acknowledge the statements above',
    ] as $statement) {
        $check(str_contains($plainText, $statement), 'The PDF must retain the acknowledgement: ' . $statement);
    }
    $check(count($storage->forSeason(1001)) === 0, 'Other convention seasons must not receive the submission.');

    $pdfView = new AppView();
    $pdfView->set(['pdfMode' => true, 'formValues' => $values]);
    $pdfHtml = $pdfView->render('Conventionregistrations/permissionsformschools', false);
    $check(str_contains($pdfHtml, 'Test Signatory') && str_contains($pdfHtml, 'Test Officer')
        && str_contains($pdfHtml, '&lt;script&gt;') && !str_contains($pdfHtml, '<input')
        && !str_contains($pdfHtml, '<script>') && !str_contains($pdfHtml, '<form'),
        'PDF rendering must preserve entered values safely as plain text, not editable fields.');

    $db->execute("INSERT INTO users (id, school_id, user_type, first_name, last_name, gender, phone, status, activation_status) VALUES
        (1001, 1000, 'Teacher_Parent', 'First', 'Supervisor', 'M', '11111111', 1, 1),
        (1002, 1000, 'Teacher_Parent', 'Second', 'Supervisor', 'F', '22222222', 1, 1),
        (2001, 2000, 'Teacher_Parent', 'Other', 'School', 'M', '33333333', 1, 1)");
    $db->execute("INSERT INTO fixture_supervisor_users SELECT * FROM users WHERE user_type='Teacher_Parent'");
    $db->execute("INSERT INTO users (id, school_id, user_type, first_name, last_name, gender, birth_year) VALUES
        (1101, 1000, 'Student', 'Assigned', 'Student', 'M', 2082),
        (2101, 2000, 'Student', 'Other', 'Student', 'F', 2082)");
    $db->execute('INSERT INTO conventionregistrationteachers (id, conventionregistration_id, user_id, teacher_id, status) VALUES
        (1001, 1000, 1000, 1001, 1), (1002, 1000, 1000, 1002, 1), (2001, 1000, 1000, 2001, 1)');
    $db->execute('INSERT INTO conventionregistrationstudents (id, conventionregistration_id, convention_id, season_id, season_year, user_id, student_id, teacher_parent_id, status) VALUES
        (1000, 1000, 1000, 1, 2098, 1000, 1101, 1001, 1), (2000, 1000, 1000, 1, 2098, 1000, 2101, 1001, 1)');
    $adultController = static fn(string $method = 'GET', array $data = [], int $user = 1000, int $registration = 1000)
        => $make($method, $data, $user, $registration, 'permissionsformadult');
    $permissionPage = $make('GET', [], 1000, 1000, 'permissionsforms');
    $permissionPage->permissionsforms();
    $check(str_contains($permissionPage->viewBuilder()->getVar('adultAgreementBlock'), 'accept their agreement in their Supervisors Portal Notification'),
        'The school sees why the adult form is unavailable while an assigned supervisor has not accepted.');
    $permissionView = new AppView($permissionPage->getRequest());
    $permissionView->set($permissionPage->viewBuilder()->getVars());
    $permissionHtml = $permissionView->render('Conventionregistrations/permissionsforms', false);
    $check(str_contains($permissionHtml, 'disabled>Open Fillable Form</button>')
        && !str_contains($permissionHtml, 'href="/conventionregistrations/permissionsformadult"')
        && str_contains($permissionHtml, 'href="/conventionregistrations/permissionsformschools"'),
        'The adult form is disabled with an explanation while other permission forms remain available.');
    foreach (['GET', 'POST'] as $method) {
        $blocked = $adultController($method)->permissionsformadult();
        $check($blocked?->getStatusCode() === 302
            && str_contains($blocked->getHeaderLine('Location'), '/conventionregistrations/permissionsforms')
            && count($storage->all()) === 1, "$method cannot open or submit the adult form while acceptance is pending.");
    }
    $upload = $make('POST', ['form_type' => 'adult_registration'], 1000, 1000, 'permissionsformsubmit');
    $check($upload->permissionsformsubmit()?->getStatusCode() === 302 && count($storage->all()) === 1,
        'An uploaded adult form cannot bypass the pending agreement.');
    $db->execute("INSERT INTO supervisor_agreements (supervisor_id, convention_id, season_id, season_year, created, accepted_at) VALUES
        (1001, 1000, 1, 2097, NOW(), NOW())");
    $check($adultController()->permissionsformadult()?->getStatusCode() === 302,
        'Acceptance for another year does not unlock the form.');
    $db->execute("INSERT INTO supervisor_agreements (supervisor_id, convention_id, season_id, season_year, created, accepted_at) VALUES
        (1001, 1000, 1, 2098, NOW(), NOW())");
    $permissionPage = $make('GET', [], 1000, 1000, 'permissionsforms');
    $permissionPage->permissionsforms();
    $check($permissionPage->viewBuilder()->getVar('adultAgreementBlock') === null,
        'An unassigned supervisor does not block the form once the assigned supervisor has accepted.');
    $permissionView = new AppView($permissionPage->getRequest());
    $permissionView->set($permissionPage->viewBuilder()->getVars());
    $permissionHtml = $permissionView->render('Conventionregistrations/permissionsforms', false);
    $check(str_contains($permissionHtml, 'href="/conventionregistrations/permissionsformadult"'),
        'The adult form link returns after all assigned supervisors accept.');
    $db->execute('UPDATE conventionregistrationstudents SET teacher_parent_id=1002 WHERE id=1000');
    $check($adultController()->permissionsformadult()?->getStatusCode() === 302,
        'A newly assigned supervisor must accept before the form can open.');
    $db->execute("INSERT INTO supervisor_agreements (supervisor_id, convention_id, season_id, season_year, created, accepted_at) VALUES
        (1002, 1000, 1, 2098, NOW(), NOW())");
    $db->execute('UPDATE conventionregistrationstudents SET teacher_parent_id=1001 WHERE id=1000');
    $db->execute('INSERT INTO conventionregistrationstudents (id, conventionregistration_id, convention_id, season_id, season_year, user_id, student_id, teacher_parent_id, status)
        VALUES (1003, 1000, 1000, 1, 2098, 1000, 1101, 1002, 1)');
    $db->execute('UPDATE supervisor_agreements SET accepted_at=NULL WHERE supervisor_id=1002 AND season_year=2098');
    $check($adultController()->permissionsformadult()?->getStatusCode() === 302,
        'One accepted supervisor cannot unlock the form while another assigned supervisor is pending.');
    $db->execute('UPDATE supervisor_agreements SET accepted_at=NOW() WHERE supervisor_id=1002 AND season_year=2098');
    $db->execute('DELETE FROM conventionregistrationstudents WHERE id=1003');
    $adultGet = $adultController();
    $adultGet->permissionsformadult();
    $roster = $adultGet->viewBuilder()->getVar('adultForms');
    $check(count($roster) === 2 && count($roster[0]['students']) === 1 && count($roster[1]['students']) === 0,
        'Adult forms must only include owned supervisors and their owned, registered students.');
    $adultView = new AppView($adultGet->getRequest());
    $adultView->set($adultGet->viewBuilder()->getVars());
    $adultHtml = $adultView->render('Conventionregistrations/permissionsformadult', false);
    $check(str_contains($adultHtml, 'type="submit" form="adult-registration-forms"')
        && str_contains($adultHtml, 'name="_csrfToken"') && str_contains($adultHtml, 'name="roster_revision"')
        && !str_contains($adultHtml, '<fieldset disabled>') && !str_contains($adultHtml, 'Print preview'),
        'Adult forms must be fillable and have one CSRF-protected bulk submit button.');
    $check(!str_contains($adultHtml, 'aria-label="Mobile Phone" maxlength="255" required'),
        'Adult mobile phone fields must not require a value in the browser.');
    foreach ($roster as $adult) {
        $check(str_contains($adultHtml, 'name="adults[' . $adult['id'] . '][signature]" class="pf-input" value="' . h($adult['name']) . '"'),
            'Each typed signature must default to that supervisor\'s full name.');
    }
    $adultValues = [
        1001 => ['phone' => '11111111', 'years' => '2', 'months' => '3', 'other_position' => 'Test & Coach',
            'supervisor' => '1', 'over_21' => '1', 'signature' => 'First Signatory', 'date' => '03/12/2098'],
        1002 => ['phone' => '22222222', 'years' => '', 'months' => '', 'other_position' => '',
            'supervisor' => '1', 'first_aid' => '1', 'signature' => 'Second Signatory', 'date' => '04/12/2098'],
    ];
    $adultBody = [
        'adults' => $adultValues, 'registration_id' => '1000', 'authorised_submit' => '1',
        'roster_revision' => $adultGet->viewBuilder()->getVar('rosterRevision'),
    ];
    foreach (['admin_id' => 1000, 'admin_impersonation' => ['active' => 1, 'admin_id' => 1000]] as $sessionKey => $sessionValue) {
        $adminGet = $adultController();
        $adminSession = $adminGet->getRequest()->getSession();
        $adminSession->write($sessionKey, $sessionValue);
        try {
            $adminGet->permissionsformadult();
            $adminView = new AppView($adminGet->getRequest());
            $adminView->set($adminGet->viewBuilder()->getVars());
            $adminHtml = $adminView->render('Conventionregistrations/permissionsformadult', false);
            $check(str_contains($adminHtml, 'Read-only admin view.')
                && !str_contains($adminHtml, 'name="adults[')
                && str_contains($adminHtml, 'type="submit" form="adult-registration-forms"')
                && str_contains($adminHtml, 'name="_csrfToken"')
                && str_contains($adminHtml, 'name="authorised_submit"'),
                'Admin and Login As sessions must see read-only details with protected submission controls.');
            $adminPost = $adultController('POST', array_replace($adultBody, ['authorised_submit' => '0']));
            $adminPost->getRequest()->getSession()->write($sessionKey, $sessionValue);
            $check($adminPost->permissionsformadult() === null && count($storage->all()) === 1,
                'Admin submissions must still require authorisation confirmation.');
        } finally {
            $adminSession->delete($sessionKey);
        }
    }
    $db->execute("UPDATE users SET school_kind = 'hssp' WHERE id = 1000");
    try {
        $hsspGet = $adultController();
        $hsspGet->permissionsformadult();
        $hsspView = new AppView($hsspGet->getRequest());
        $hsspView->set($hsspGet->viewBuilder()->getVars());
        $hsspHtml = $hsspView->render('Conventionregistrations/permissionsformadult', false);
        $check(str_contains($hsspHtml, 'name="adults[1001][signature]"')
            && str_contains($hsspHtml, 'type="submit" form="adult-registration-forms"'),
            'HSSP accounts must retain editable forms and submission controls.');
    } finally {
        $db->execute("UPDATE users SET school_kind = 'school' WHERE id = 1000");
    }
    $invalidAdult = $adultBody;
    $invalidAdult['adults'][1002]['signature'] = '';
    $invalidAdultController = $adultController('POST', $invalidAdult);
    $check($invalidAdultController->permissionsformadult() === null && count($storage->all()) === 1
        && $invalidAdultController->viewBuilder()->getVar('formValues')[1001]['signature'] === 'First Signatory',
        'An incomplete adult form must block the whole batch and retain all entered values.');
    $invalidAdultView = new AppView($invalidAdultController->getRequest());
    $invalidAdultView->set($invalidAdultController->viewBuilder()->getVars());
    $invalidAdultHtml = $invalidAdultView->render('Conventionregistrations/permissionsformadult', false);
    $check(str_contains($invalidAdultHtml, 'name="adults[1001][signature]" class="pf-input" value="First Signatory"')
        && str_contains($invalidAdultHtml, 'name="adults[1002][signature]" class="pf-input" value=""'),
        'Edited or cleared signatures must not be replaced with defaults after a validation error.');
    $check($adultController('POST', array_replace($adultBody, ['authorised_submit' => '0']))->permissionsformadult() === null
        && count($storage->all()) === 1, 'Bulk submission must require confirmation of authorisation.');
    $db->execute('UPDATE conventionregistrationstudents SET teacher_parent_id = 1002 WHERE id = 1000');
    $check($adultController('POST', $adultBody)->permissionsformadult()?->getStatusCode() === 302
        && count($storage->all()) === 1, 'A changed student assignment must block stale adult form submission.');
    $db->execute('UPDATE conventionregistrationstudents SET teacher_parent_id = 1001 WHERE id = 1000');
    $check($adultController('POST', array_replace($adultBody, ['registration_id' => '1001']))->permissionsformadult()?->getStatusCode() === 302
        && count($storage->all()) === 1, 'A changed registration must block adult form submission.');
    try {
        $adultController('POST', $adultBody, 1000, 1001)->permissionsformadult();
        throw new RuntimeException('An unowned adult registration must be rejected.');
    } catch (ForbiddenException) {
    }
    $adultForm = new \App\Service\AdultPermissionForm();
    $optionalPhones = $adultValues;
    $optionalPhones[1001]['phone'] = '';
    unset($optionalPhones[1002]['phone']);
    $validatedOptionalPhones = $adultForm->validate($optionalPhones, $roster);
    $check($validatedOptionalPhones[1001]['phone'] === '' && $validatedOptionalPhones[1002]['phone'] === '',
        'Adult forms must accept both blank and omitted optional phone numbers.');
    foreach ([
        [1001 => $adultValues[1001]],
        array_replace($adultValues, [2001 => $adultValues[1001]]),
        array_replace($adultValues, [1002 => array_replace($adultValues[1002], ['first_aid' => 'yes'])]),
    ] as $invalidValues) {
        try {
            $adultForm->validate($invalidValues, $roster);
            throw new RuntimeException('Unexpected or invalid adult form entries must be rejected.');
        } catch (InvalidArgumentException) {
        }
    }
    $adultResponse = $adultController('POST', $adultBody)->permissionsformadult();
    $check($adultResponse?->getStatusCode() === 302 && count($storage->all()) === 2,
        'All completed adults must save as one additional submission, not separate partial submissions.');
    $adultSubmission = array_values(array_filter($storage->forSeason(1000), static fn(array $item): bool => $item['form_type'] === 'adult_registration'));
    $check(count($adultSubmission) === 1 && $adultSubmission[0]['original_name'] === 'adult-registration-forms.pdf',
        'The combined adult PDF must appear under Adult Registration Form in the existing admin inbox.');
    $adultPdfPath = $storage->filePath($adultSubmission[0]);
    $process = proc_open(['pdftotext', '-layout', $adultPdfPath, '-'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to inspect the submitted adult PDF.');
    }
    $adultText = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $check(proc_close($process) === 0, 'The submitted adult PDF must be readable: ' . $errors);
    foreach (['First Supervisor', 'Second Supervisor', 'First Signatory', 'Second Signatory', 'Assigned Student',
        '11111111', '22222222', 'Test & Coach', '03/12/2098', '04/12/2098'] as $value) {
        $check(str_contains($adultText, $value), 'The adult PDF must preserve ' . $value . "\nActual text:\n" . $adultText);
    }
    $check(!str_contains($adultText, 'Other Student') && !str_contains($adultText, 'Other School')
        && substr_count($adultText, "\f") === 2, 'The combined PDF must contain two adult pages without cross-school information.');

    foreach (['admin_id' => 1000, 'admin_impersonation' => ['active' => 1, 'admin_id' => 1000]] as $sessionKey => $sessionValue) {
        $before = count($storage->all());
        $adminPost = $adultController('POST', $adultBody);
        $adminSession = $adminPost->getRequest()->getSession();
        $adminSession->write($sessionKey, $sessionValue);
        try {
            $adminResponse = $adminPost->permissionsformadult();
            $adminValues = $adminPost->viewBuilder()->getVar('formValues');
            $check($adminResponse?->getStatusCode() === 302
                && str_ends_with($adminResponse->getHeaderLine('Location'), '/conventionregistrations/permissionsforms')
                && count($storage->all()) === $before + 1,
                'An admin must submit one combined PDF and return to the school Permission Forms page.');
            $check($adminValues[1001]['signature'] === 'First Supervisor'
                && $adminValues[1002]['signature'] === 'Second Supervisor'
                && $adminValues[1001]['phone'] === '11111111'
                && $adminValues[1001]['date'] === date('d/m/Y')
                && !isset($adminValues[1001]['other_position']) && !isset($adminValues[1001]['over_21']),
                'Admin submissions must use displayed server defaults, never posted edits to form details.');
            $db->execute("UPDATE users SET phone = '' WHERE id = 1001");
            $withoutPhone = $adultController('POST', array_replace($adultBody, [
                'roster_revision' => (new \App\Service\AdultPermissionForm())->revision(array_replace($roster, [
                    0 => array_replace($roster[0], ['phone' => '']),
                ])),
            ]));
            $withoutPhone->getRequest()->getSession()->write($sessionKey, $sessionValue);
            $check($withoutPhone->permissionsformadult()?->getStatusCode() === 302
                && count($storage->all()) === $before + 2
                && $withoutPhone->viewBuilder()->getVar('formValues')[1001]['phone'] === '',
                'Admin submissions must accept missing optional phones without using forged posted values.');
        } finally {
            $db->execute("UPDATE users SET phone = '11111111' WHERE id = 1001");
            $adminSession->delete($sessionKey);
        }
    }

    $db->execute("INSERT INTO users (id, school_id, user_type, first_name, middle_name, last_name) VALUES
        (1102, 1000, 'Student', 'Second', 'Middle', 'Student'),
        (1103, 1000, 'Student', 'Third', '', 'Student'),
        (1104, 1000, 'Student', 'Fourth', '', 'Student'),
        (1105, 1000, 'Student', 'Fifth', '', 'Student'),
        (1106, 1000, 'Student', 'Sixth', '', 'Student'),
        (1107, 1000, 'Student', 'Seventh', '', 'Student'),
        (1108, 1000, 'Student', 'Cancelled', '', 'Student'),
        (1109, 1000, 'Student', 'Unregistered', '', 'Student'),
        (1110, 1000, 'Student', 'Different', '', 'Registration'),
        (1111, 1000, 'Student', 'Wrong', '', 'Registrant')");
    $db->execute('INSERT INTO conventionregistrations (id, user_id, convention_id, conventionseason_id, season_year) VALUES (1001, 2000, 1000, 1000, 2098)');
    $db->execute('INSERT INTO conventionregistrationstudents (id, conventionregistration_id, user_id, student_id, status) VALUES
        (1102, 1000, 1000, 1102, 1), (1103, 1000, 1000, 1103, 1),
        (1104, 1000, 1000, 1104, 1), (1105, 1000, 1000, 1105, 1),
        (1106, 1000, 1000, 1106, 1), (1107, 1000, 1000, 1107, 1),
        (1108, 1000, 1000, 1108, 0), (1110, 1001, 1000, 1110, 1),
        (1111, 1000, 2000, 1111, 1)');
    $hsspController = static fn(string $method = 'GET', array $data = [], int $user = 1000, int $registration = 1000)
        => $make($method, $data, $user, $registration, 'permissionsformhssp');
    $beforeHssp = count($storage->all());
    $hsspGet = $hsspController();
    $hsspGet->permissionsformhssp();
    $hsspVars = $hsspGet->viewBuilder()->getVars();
    $check(array_column($hsspVars['hsspStudents'], 'id') === [1101, 1102, 1103, 1104, 1105, 1106, 1107]
        && $hsspVars['hsspStudents'][1]['name'] === 'Second Middle Student'
        && count($storage->all()) === $beforeHssp,
        'The HSSP form must prefill every active owned student, including middle names, without saving on GET.');
    $hsspView = new AppView($hsspGet->getRequest());
    $hsspView->set($hsspVars);
    $hsspHtml = $hsspView->render('Conventionregistrations/permissionsformhssp', false);
    $document->loadHTML($hsspHtml, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $check($xpath->query('//form[@id="hssp-permission-form"]//input[@name="_csrfToken"]')->length === 1
        && $xpath->query('//input[@name="registration_id"] | //input[@name="roster_revision"]')->length === 2
        && $xpath->query('//input[@type="checkbox" and @required]')->length === 7
        && $xpath->query('//input[@type="checkbox" and @checked]')->length === 0
        && $xpath->query('//td[@class="pf-student-name"]')->length === 7
        && $xpath->query('//form[@id="hssp-permission-form"]//button[@type="submit" and not(@disabled)]')->length === 1
        && !str_contains($hsspHtml, 'window.print()'),
        'The HSSP form must show all attendees, seven unticked required acknowledgements, CSRF, roster binding and Submit.');
    $check($xpath->query('//input[@name="fields[phone]" and @required]')->length === 0,
        'The HSSP phone number must remain optional.');
    $check($xpath->query('//input[@name="fields[signature]" and @value="Fixture Administrator" and not(@readonly) and not(@disabled)]')->length === 1
        && $xpath->query('//input[@name="fields[address]" and @required]')->length === 0,
        'The HSSP signature must default to the account administrator/main contact, remain editable, and allow an optional address.');
    $hsspValues = [
        'signature' => 'Fixture Guardian',
        'address' => '123 Fixture Street',
        'phone' => '',
        'date' => '03/12/2098',
        'notes' => "Keep <script>medical note</script>\nSecond medical line",
        'ack_permission' => '1', 'ack_privilege' => '1', 'ack_risks' => '1',
        'ack_transport' => '1', 'ack_activities' => '1', 'ack_responsibility' => '1', 'ack_release' => '1',
        'school_name' => 'Forged HSSP', 'convention_name' => 'Forged Convention', 'season_year' => '1900',
        'students' => ['Forged Student'],
    ];
    $hsspBody = [
        'registration_id' => '1000',
        'roster_revision' => $hsspVars['rosterRevision'],
        'fields' => $hsspValues,
    ];
    $check($hsspController('POST', $hsspBody, 0)->permissionsformhssp()?->getStatusCode() === 302,
        'Anonymous HSSP submissions must redirect to login.');
    foreach (['GET', 'POST'] as $method) {
        try {
            $hsspController($method, $hsspBody, 1000, 1001)->permissionsformhssp();
            throw new RuntimeException('HSSP forms must reject unowned registrations.');
        } catch (ForbiddenException) {
        }
    }
    $invalidHsspBody = $hsspBody;
    unset($invalidHsspBody['fields']['ack_permission']);
    $invalidHssp = $hsspController('POST', $invalidHsspBody);
    $check($invalidHssp->permissionsformhssp() === null
        && count($storage->all()) === $beforeHssp
        && $invalidHssp->viewBuilder()->getVar('formValues')['notes'] === $hsspValues['notes'],
        'Missing HSSP acknowledgements must not save or discard entered values.');
    $invalidHsspView = new AppView($invalidHssp->getRequest());
    $invalidHsspView->set($invalidHssp->viewBuilder()->getVars());
    $invalidHsspHtml = $invalidHsspView->render('Conventionregistrations/permissionsformhssp', false);
    $document->loadHTML($invalidHsspHtml, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $check($xpath->query('//input[@type="checkbox" and @checked]')->length === 6
        && str_contains($invalidHsspHtml, '&lt;script&gt;medical note&lt;/script&gt;')
        && $xpath->query('//input[@name="fields[signature]" and @value="Fixture Guardian"]')->length === 1,
        'HSSP validation must preserve ticked boxes and safely escaped medical notes/signatures.');
    $hsspForm = new \App\Service\HsspPermissionForm();
    $clearedSignature = $hsspController('POST', array_replace($hsspBody, [
        'fields' => array_replace($hsspValues, ['signature' => '']),
    ]));
    $check($clearedSignature->permissionsformhssp() === null
        && $clearedSignature->viewBuilder()->getVar('formValues')['signature'] === ''
        && count($storage->all()) === $beforeHssp,
        'Clearing the HSSP signature must fail validation without replacing the cleared name with its default.');
    $optionalAddress = $hsspValues;
    unset($optionalAddress['address']);
    $check($hsspForm->validate($optionalAddress, $hsspVars['hsspStudents'])['address'] === ''
        && $hsspForm->validate(array_replace($hsspValues, ['address' => '']), $hsspVars['hsspStudents'])['address'] === '',
        'Omitted and blank optional HSSP addresses must both be accepted.');
    foreach ([
        ['signature' => ''], ['address' => []], ['date' => []],
        ['notes' => str_repeat('x', 4001)], ['phone' => []],
        ['ack_release' => '0'], ['ack_risks' => 'on'], ['ack_transport' => []],
    ] as $bad) {
        try {
            $hsspForm->validate(array_replace($hsspValues, $bad), $hsspVars['hsspStudents']);
            throw new RuntimeException('Invalid HSSP values must be rejected.');
        } catch (InvalidArgumentException) {
        }
    }
    foreach ([
        ['registration_id' => '1001'], ['roster_revision' => 'stale'], ['roster_revision' => []],
    ] as $stale) {
        $check($hsspController('POST', array_replace($hsspBody, $stale))->permissionsformhssp()?->getStatusCode() === 302
            && count($storage->all()) === $beforeHssp, 'Stale HSSP registration/roster bindings must not save a PDF.');
    }
    $db->execute('UPDATE conventionregistrationstudents SET status = 0 WHERE id = 1107');
    $check($hsspController('POST', $hsspBody)->permissionsformhssp()?->getStatusCode() === 302
        && count($storage->all()) === $beforeHssp, 'A student removed after opening the HSSP form must require reopening.');
    $db->execute('UPDATE conventionregistrationstudents SET status = 1 WHERE id = 1107');
    $db->execute('UPDATE conventionregistrationstudents SET status = 0 WHERE id IN (1000, 1102, 1103, 1104, 1105, 1106, 1107)');
    $emptyHssp = $hsspController();
    $emptyHssp->permissionsformhssp();
    $emptyHsspView = new AppView($emptyHssp->getRequest());
    $emptyHsspView->set($emptyHssp->viewBuilder()->getVars());
    $emptyHsspHtml = $emptyHsspView->render('Conventionregistrations/permissionsformhssp', false);
    $document->loadHTML($emptyHsspHtml, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    $check($xpath->query('//button[@type="submit" and @disabled]')->length === 1,
        'An empty HSSP student list must display a disabled Submit button.');
    $emptyHsspPost = $hsspController('POST', array_replace($hsspBody, [
        'roster_revision' => $emptyHssp->viewBuilder()->getVar('rosterRevision'),
    ]));
    $check($emptyHsspPost->permissionsformhssp() === null && count($storage->all()) === $beforeHssp,
        'The server must reject empty HSSP rosters even when Submit is bypassed.');
    $db->execute('UPDATE conventionregistrationstudents SET status = 1 WHERE id IN (1000, 1102, 1103, 1104, 1105, 1106, 1107)');
    $hsspResponse = $hsspController('POST', $hsspBody)->permissionsformhssp();
    $check($hsspResponse?->getStatusCode() === 302
        && str_ends_with($hsspResponse->getHeaderLine('Location'), '/conventionregistrations/permissionsforms')
        && count($storage->all()) === $beforeHssp + 1,
        'A completed HSSP form must save one PDF and return to Permission Forms.');
    $hsspSubmissions = array_values(array_filter($storage->forSeason(1000), static fn(array $item): bool => $item['form_type'] === 'hssp_students'));
    $check(count($hsspSubmissions) === 1 && $hsspSubmissions[0]['user_id'] === 1000
        && $hsspSubmissions[0]['conventionregistration_id'] === 1000
        && $hsspSubmissions[0]['original_name'] === 'hssp-students-permission-form.pdf',
        'The HSSP submission must be saved in the selected season inbox with the correct ownership and form type.');
    $process = proc_open(['pdftotext', '-layout', $storage->filePath($hsspSubmissions[0]), '-'],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to inspect the submitted HSSP PDF.');
    }
    $hsspText = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $check(proc_close($process) === 0, 'The submitted HSSP PDF must be readable: ' . $errors);
    foreach (array_merge(array_column($hsspVars['hsspStudents'], 'name'), [
        'Fixture School', 'Fixture Convention', '2098', 'Fixture Guardian', '123 Fixture Street',
        '03/12/2098', 'medical note', 'Second medical line',
    ]) as $value) {
        $check(str_contains($hsspText, $value), 'The HSSP PDF must preserve ' . $value . "\nActual text:\n" . $hsspText);
    }
    foreach (['Other Student', 'Cancelled Student', 'Unregistered Student', 'Different Registration',
        'Wrong Registrant', 'Forged HSSP', 'Forged Convention', 'Forged Student'] as $excluded) {
        $check(!str_contains($hsspText, $excluded), 'The HSSP PDF must exclude ' . $excluded);
    }
    $check(substr_count($hsspText, "\u{2611}") === 7,
        'The saved HSSP PDF must contain all seven checked acknowledgements.');
    $hsspPdfView = new AppView();
    $hsspPdfView->set(array_replace($hsspVars, ['pdfMode' => true, 'formValues' => $hsspValues]));
    $hsspPdfHtml = $hsspPdfView->render('Conventionregistrations/permissionsformhssp', false);
    $check(!str_contains($hsspPdfHtml, '<input') && !str_contains($hsspPdfHtml, '<form')
        && !str_contains($hsspPdfHtml, '<script>') && str_contains($hsspPdfHtml, '&lt;script&gt;'),
        'The HSSP PDF must render plain text rather than editable fields or executable markup.');
    $optionalAddressResponse = $hsspController('POST', array_replace($hsspBody, [
        'fields' => $optionalAddress,
    ]))->permissionsformhssp();
    $check($optionalAddressResponse?->getStatusCode() === 302 && count($storage->all()) === $beforeHssp + 2,
        'A completed HSSP form without an address must save successfully.');

    $foreignCopy = $storage->submitSchoolsForm($values, 2000, 1000, 1000, 'Other school');
    $otherSeasonCopy = $storage->submitSchoolsForm($values, 1000, 1000, 2000, 'Fixture School');
    $otherRegistrationCopy = $storage->submitSchoolsForm($values, 1000, 1001, 1000, 'Fixture School');
    $copiesController = $make('GET', [], 1000, 1000, 'permissionsforms');
    $copiesController->permissionsforms();
    $copies = $copiesController->viewBuilder()->getVar('permissionFormSubmissions');
    $expectedCopies = array_values(array_filter($storage->all(), static fn(array $item): bool =>
        $item['user_id'] === 1000 && $item['conventionregistration_id'] === 1000 && $item['conventionseason_id'] === 1000));
    $check(array_column($copies, 'id') === array_column($expectedCopies, 'id')
        && in_array($inbox[0]['id'], array_column($copies, 'id'), true)
        && in_array($adultSubmission[0]['id'], array_column($copies, 'id'), true)
        && in_array($hsspSubmissions[0]['id'], array_column($copies, 'id'), true),
        'The Permission Forms page must retain all submitted form types, scoped to the current school, registration and season.');
    $copiesView = new AppView($copiesController->getRequest());
    $copiesView->set($copiesController->viewBuilder()->getVars());
    $copiesHtml = $copiesView->render('Conventionregistrations/permissionsforms', false);
    $check(substr_count($copiesHtml, 'View submitted PDF') === count($expectedCopies)
        && !str_contains($copiesHtml, $foreignCopy['id']) && !str_contains($copiesHtml, $otherSeasonCopy['id']),
        'Each owned submission must offer a saved PDF copy without exposing other schools or seasons.');
    foreach ([false, true] as $preview) {
        $download = $make('GET', [], 1000, 1000, 'downloadpermissionform');
        $download->setRequest($download->getRequest()->withQueryParams($preview ? ['preview' => '1'] : []));
        $copyResponse = $download->downloadpermissionform($inbox[0]['id']);
        $check((string)$copyResponse->getBody() === $pdf
            && str_contains($copyResponse->getHeaderLine('Cache-Control'), 'no-store')
            && str_contains($copyResponse->getHeaderLine('Content-Disposition'), 'attachment') === !$preview,
            'Saved copies must serve the original private PDF for previews and downloads.');
        foreach ([$foreignCopy['id'], $otherSeasonCopy['id'], $otherRegistrationCopy['id'], str_repeat('0', 32)] as $unavailableId) {
            try {
                $download->downloadpermissionform($unavailableId);
                throw new RuntimeException('An unavailable saved copy must be rejected.');
            } catch (NotFoundException) {
            }
        }
    }
    $check($make('GET', [], 0, 1000, 'permissionsforms')->permissionsforms()?->getStatusCode() === 302,
        'Anonymous users must not reach saved copies.');
    try {
        $make('GET', [], 1000, 1001, 'permissionsforms')->permissionsforms();
        throw new RuntimeException('An unowned registration must not expose saved copies.');
    } catch (ForbiddenException) {
    }

    $handler = new class implements RequestHandlerInterface {
        public function handle(ServerRequestInterface $request): ResponseInterface
        {
            return new Response();
        }
    };
    try {
        (new ScopedPublicationCsrfMiddleware())->process($make('POST', $body)->getRequest()->withoutAttribute('csrfToken'), $handler);
        throw new RuntimeException('POST without a valid CSRF cookie/token must be rejected.');
    } catch (InvalidCsrfTokenException) {
    }
    try {
        (new ScopedPublicationCsrfMiddleware())->process($adultController('POST', $adultBody)->getRequest()->withoutAttribute('csrfToken'), $handler);
        throw new RuntimeException('Adult POST without CSRF must be rejected.');
    } catch (InvalidCsrfTokenException) {
    }
    try {
        (new ScopedPublicationCsrfMiddleware())->process($hsspController('POST', $hsspBody)->getRequest()->withoutAttribute('csrfToken'), $handler);
        throw new RuntimeException('HSSP POST without CSRF must be rejected.');
    } catch (InvalidCsrfTokenException) {
    }
    echo "School, adult and HSSP form submission checks passed. Only temporary tables and isolated submission storage were used.\n";
} finally {
    foreach ($storage->all() as $submission) {
        unlink($storage->filePath($submission));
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
