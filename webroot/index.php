<?php
declare(strict_types=1);

if (php_sapi_name() === 'cli-server') {
    $_SERVER['PHP_SELF'] = '/' . basename(__FILE__);

    $url = parse_url(urldecode($_SERVER['REQUEST_URI']));
    if (preg_match('~(?:^|/)files/events_heart(?:/|$)~i', $url['path'] ?? '') === 1) {
        http_response_code(403);
        exit('Direct document access is disabled.');
    }
    $file = __DIR__ . $url['path'];
    if (strpos($url['path'], '..') === false && strpos($url['path'], '.') !== false && is_file($file)) {
        return false;
    }
}

require dirname(__DIR__) . '/config/bootstrap.php';

use App\Application;
use Cake\Http\Server;

$server = new Server(new Application(dirname(__DIR__) . '/config'));
$server->emit($server->run());
