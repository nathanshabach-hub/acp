<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Model\Entity\User;
use App\View\AppView;
use Cake\Http\ServerRequest;
use Cake\Http\Session;
use Cake\Routing\Router;

Router::reload();
(require dirname(__DIR__, 2) . '/config/routes.php')(Router::createRouteBuilder('/'));
$session = new Session(['defaults' => 'php', 'ini' => ['session.use_cookies' => 0]]);
$session->write(['user_type' => 'School', 'sess_selected_convention_registration_id' => 1]);
$request = new ServerRequest([
    'session' => $session,
    'params' => ['controller' => 'Conventionregistrations', 'action' => 'permissionsforms', 'plugin' => null, '_ext' => null],
]);
Router::setRequest($request);

foreach ([
    'school' => ['Schools Form', 'Adult Registration Form'],
    'hssp' => ['HSSP Students Form', 'Adult Registration Form'],
    '' => ['HSSP Students Form', 'Schools Form', 'Adult Registration Form'],
] as $kind => $expected) {
    $user = new User();
    $user->school_kind = $kind === '' ? null : $kind;
    $view = new AppView($request);
    $view->set('userDetails', $user);
    $html = $view->render('Conventionregistrations/permissionsforms', false);
    $document = new DOMDocument();
    if (!$document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING)) {
        throw new RuntimeException('Could not parse the permission forms page.');
    }
    $xpath = new DOMXPath($document);
    $headings = $xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " cr-permforms-card ")]//h2');
    $actual = [];
    foreach ($headings as $heading) {
        $actual[] = trim($heading->textContent);
    }
    if ($actual !== $expected) {
        throw new RuntimeException('Unexpected permission form cards for ' . ($kind ?: 'unclassified') . '.');
    }
    if ($xpath->query('//input[@type="file"] | //section[contains(@class, "cr-permforms-upload")]')->length !== 0
        || str_contains($html, 'permissionsformsubmit')) {
        throw new RuntimeException('The signed form upload section must not be rendered.');
    }
    if ($xpath->query('//dialog[@id="cr-permform-dialog" and @aria-labelledby="cr-permform-dialog-title"]')->length !== 1
        || $xpath->query('//a[contains(@class, "js-permform-popup") and @target="_blank"]')->length !== 0
        || !str_contains($html, 'front/permission-form-dialog.js') || str_contains($html, 'window.open(')) {
        throw new RuntimeException('Fillable forms must open in the in-page dialog, not a new browser window.');
    }
}
echo "Permission form visibility checks passed for School, HSSP and Unclassified accounts. No accounts changed.\n";
