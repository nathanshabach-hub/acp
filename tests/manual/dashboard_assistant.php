<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Middleware\ScopedPublicationCsrfMiddleware;
use App\Service\ConventionStatistics;
use App\Service\DashboardAssistant;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Http\Client;
use Cake\Http\Client\Response;
use Cake\Http\Exception\InvalidCsrfTokenException;
use Cake\Http\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

if (Configure::read('Environment.name') !== 'local') {
    throw new RuntimeException('Run this test locally only.');
}

$checks = 0;
$check = static function (bool $valid, string $message) use (&$checks): void {
    if (!$valid) {
        throw new RuntimeException($message);
    }
    $checks++;
};
$client = new class extends Client {
    public array $payloads = [];
    public string $content = '{"topic":"students","groupBy":"none","place":0,"status":"all"}';
    public int $status = 200;

    public function post(string $url, mixed $data = [], array $options = []): Response
    {
        $this->payloads[] = json_decode($data, true, 32, JSON_THROW_ON_ERROR);
        return new Response(['HTTP/1.1 ' . $this->status], json_encode([
            'choices' => [['message' => ['content' => $this->content]]],
        ], JSON_THROW_ON_ERROR));
    }
};
$assistant = new DashboardAssistant($client, 'test-key-not-a-secret');
$question = 'How many students are registered?';
$check($assistant->plan($question)['topic'] === 'students', 'Expected the validated student topic.');
$payload = json_encode($client->payloads[0]);
$check(!str_contains($payload, $question), 'The raw question must not leave the server.');
$check($client->payloads[0]['messages'][1]['content'] === 'Question words: how many students are registered', 'Only approved words may be sent.');
foreach (['How many students from Private School?', 'Email student@example.com', 'DROP TABLE users', 'students in 2026',
    'delete submissions without evaluations', 'female students without evaluations',
    'submissions without evaluations without payments', '', str_repeat('x', 301)] as $question) {
    try {
        $assistant->plan($question);
        throw new RuntimeException('Unsupported input was accepted.');
    } catch (DomainException) {
        $check(count($client->payloads) === 1, 'Rejected input must not call Groq.');
    }
}
foreach (['{"topic":"payments"}', '{"topic":"DROP TABLE users"}', '{invalid', 'null'] as $content) {
    $client->content = $content;
    try {
        $assistant->plan('students');
        throw new LogicException('Invalid provider output was accepted.');
    } catch (RuntimeException) {
        $checks++;
    }
}
$client->status = 429;
try {
    $assistant->plan('students');
    throw new LogicException('A provider rate limit was ignored.');
} catch (RuntimeException $error) {
    $check(str_contains($error->getMessage(), 'usage limits'), 'Rate limits should be explicit.');
}
$client->status = 200;
foreach ([
    ['How many 1st places?', ['results', 'none', 1, 'all']],
    ['How many third places by school?', ['results', 'school', 3, 'all']],
    ['Break down 2nd places by event', ['results', 'event', 2, 'all']],
    ['Show pending payments by school', ['payments', 'school', 0, 'pending']],
    ['Show submissions without evaluations by event', ['evaluations', 'event', 0, 'unevaluated']],
] as [$question, $values]) {
    $plan = array_combine(['topic', 'groupBy', 'place', 'status'], $values);
    $client->content = json_encode($plan, JSON_THROW_ON_ERROR);
    $check($assistant->plan($question) === $plan, 'Typed questions must preserve the complete report plan.');
}
foreach ([
    ['How many 1st places?', ['results', 'none', 2, 'all']],
    ['How many places?', ['results', 'none', 1, 'all']],
    ['How many first and second places?', ['results', 'none', 1, 'all']],
    ['Show pending payments by school', ['payments', 'none', 0, 'pending']],
    ['Show pending payments', ['payments', 'none', 0, 'all']],
    ['How many payments?', ['payments', 'none', 0, 'paid']],
    ['Show submissions without evaluations', ['evaluations', 'none', 0, 'evaluated']],
    ['How many students?', ['students', 'event', 0, 'all']],
    ['How many payments?', ['payments', 'none', 0, 'unevaluated']],
    ['How many places?', ['results', 'none', 7, 'all']],
] as [$question, $values]) {
    $client->content = json_encode(array_combine(['topic', 'groupBy', 'place', 'status'], $values), JSON_THROW_ON_ERROR);
    try {
        $assistant->plan($question);
        throw new LogicException('An invalid or changed report request was accepted.');
    } catch (DomainException | RuntimeException) {
        $checks++;
    }
}
try {
    DashboardAssistant::validatePlan(['topic' => 'students', 'groupBy' => 'none', 'place' => 0, 'status' => 'all', 'sql' => 'DELETE FROM users']);
    throw new LogicException('Extra provider instructions must be rejected.');
} catch (RuntimeException) {
    $checks++;
}
$handler = new class implements RequestHandlerInterface {
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if (!$request->getAttribute('csrfToken')) {
            throw new RuntimeException('Dashboard must receive a CSRF token.');
        }
        return new \Cake\Http\Response();
    }
};
$middleware = new ScopedPublicationCsrfMiddleware();
$request = (new ServerRequest())->withAttribute('params', [
    'prefix' => 'Admin', 'controller' => 'Admins', 'action' => 'dashboard',
]);
$check($middleware->process($request, $handler)->getStatusCode() === 200, 'Dashboard CSRF setup failed.');
try {
    $middleware->process($request->withMethod('POST')->withAttribute('params', [
        'prefix' => 'Admin', 'controller' => 'Admins', 'action' => 'askstatistics',
    ]), $handler);
    throw new RuntimeException('Statistics endpoint must require CSRF.');
} catch (InvalidCsrfTokenException) {
    $checks++;
}

$db = ConnectionManager::get('default');
$tables = [
    'conventions' => 'id INT, name VARCHAR(80)',
    'conventionseasons' => 'id INT, convention_id INT, season_id INT, season_year INT',
    'users' => 'id INT, user_type VARCHAR(30), is_judge INT, first_name VARCHAR(80)',
    'conventionregistrations' => 'id INT, conventionseason_id INT, user_id INT',
    'conventionregistrationstudents' => 'convention_id INT, season_id INT, season_year INT, student_id INT, conventionregistration_id INT DEFAULT 1',
    'transactions' => 'conventionseason_id INT, status INT, user_id INT DEFAULT 1',
    'schedulingtimings' => 'conventionseasons_id INT, room_id INT, sch_date_time DATETIME, start_time VARCHAR(10), finish_time VARCHAR(10), event_id INT DEFAULT 1',
    'eventsubmissions' => 'id INT, conventionseason_id INT, event_id INT DEFAULT 1, user_id INT DEFAULT 1, guideline_breach INT DEFAULT 0',
    'judgeevaluations' => 'id INT, conventionseason_id INT, eventsubmission_id INT',
    'events' => 'id INT, event_name VARCHAR(80)',
    'resultpositions' => 'id INT, conventionseason_id INT, convention_id INT, season_id INT, season_year INT, eventsubmission_id INT, event_id INT, user_id INT, position INT',
];
$created = [];
try {
    foreach ($tables as $table => $columns) {
        $db->execute("CREATE TEMPORARY TABLE $table ($columns)");
        $created[] = $table;
    }
    $db->execute("INSERT INTO conventions VALUES (1, 'Test convention')");
    $db->execute('INSERT INTO conventionseasons VALUES (10,1,7,2026),(20,1,7,2027)');
    $db->execute("INSERT INTO users VALUES (1,'School',0,'Test School A'),(2,'Judge',1,'Test Judge'),(3,'Teacher_Parent',0,'Test Supervisor'),(4,'School',0,'Test School B')");
    $db->execute('INSERT INTO conventionregistrations VALUES (1,10,1),(2,10,2),(3,20,1)');
    $db->execute('INSERT INTO conventionregistrationstudents (convention_id,season_id,season_year,student_id) VALUES (1,7,2026,1),(1,7,2026,1),(1,7,2026,2),(1,7,2027,3),(1,7,2026,0)');
    $db->execute('INSERT INTO transactions (conventionseason_id,status) VALUES (10,1),(10,2),(10,3),(10,4),(20,1)');
    $db->execute("INSERT INTO schedulingtimings (conventionseasons_id,room_id,sch_date_time,start_time,finish_time) VALUES (10,1,'2026-12-07 09:00:00','09:00','10:00'),(10,0,NULL,NULL,NULL),(20,1,'2027-01-01','09:00','10:00')");
    $db->execute('INSERT INTO eventsubmissions (id,conventionseason_id) VALUES (1,10),(2,10),(3,20)');
    $db->execute('INSERT INTO judgeevaluations VALUES (1,10,1),(2,10,1),(3,20,2)');
    $db->execute("INSERT INTO events VALUES (1,'Test Event A'),(2,'Test Event B')");
    $db->execute('UPDATE eventsubmissions SET guideline_breach = 2 WHERE id = 2');
    $db->execute('INSERT INTO resultpositions VALUES
        (1,10,1,7,2026,1,1,1,1),(2,10,1,7,2026,1,1,1,1),(3,10,1,7,2026,NULL,2,4,1),
        (4,10,1,7,2026,1,1,1,2),(5,10,1,7,2026,2,1,1,1),(6,20,1,7,2027,3,1,1,1),
        (7,10,1,7,2027,1,1,1,1)');
    $stats = new ConventionStatistics($db);
    $values = static fn(string $topic): array => array_column($stats->answer(10, $topic)['metrics'], 'value', 'label');
    $check($values('students')['Registered students (unique)'] === 2, 'Students must be distinct and season-scoped.');
    $check($values('schools')['School registrations'] === 1, 'Schools must be season-scoped.');
    $check($values('judges')['Judge registrations'] === 1, 'Only registered judges are counted.');
    $check($values('registrations')['Convention registrations (all statuses)'] === 2, 'Registration season isolation failed.');
    $payments = $values('payments');
    $check($payments['Confirmed / paid transactions'] === 1 && $payments['Cancelled transactions'] === 1
        && $payments['Pending transactions'] === 1 && $payments['Invoiced transactions'] === 1, 'Payment status meanings must match the application.');
    $check($values('schedules')['Unplaced schedule rows'] === 1, 'Unplaced schedules must be counted.');
    $evaluations = $values('evaluations');
    $check($evaluations['Submitted evaluations'] === 2 && $evaluations['Submissions with no evaluation'] === 1
        && $evaluations['Submissions with at least one evaluation'] === 1, 'Multiple judges must not inflate evaluated submissions.');
    $check(count($stats->answer(10, 'overview')['metrics']) === 17, 'Overview must contain all supported metrics.');
    $plan = ['topic' => 'results', 'groupBy' => 'none', 'place' => 1, 'status' => 'all'];
    $check($stats->answer(10, $plan)['metrics'][0]['value'] === 3, 'First places must respect season scope, ties and breach exclusions.');
    $plan['groupBy'] = 'school';
    $check($stats->answer(10, $plan)['report']['rows'] === [['Test School A', 2], ['Test School B', 1]], 'School placement breakdown must be exact.');
    $plan['groupBy'] = 'event';
    $check($stats->answer(10, $plan)['report']['rows'] === [['Test Event A', 2], ['Test Event B', 1]], 'Event placement breakdown must be exact.');
    $plan['place'] = 2;
    $check($stats->answer(10, $plan)['metrics'][0]['value'] === 1, 'Second places must not include first places.');
    $plan['place'] = 6;
    $check($stats->answer(10, $plan)['report']['rows'] === [], 'Empty placement report must be empty, not invented.');
    $plan = ['topic' => 'evaluations', 'groupBy' => 'event', 'place' => 0, 'status' => 'unevaluated'];
    $check($stats->answer(10, $plan)['report']['rows'] === [['Test Event A', 1]], 'Unevaluated submissions must support event grouping.');
    $plan = ['topic' => 'payments', 'groupBy' => 'school', 'place' => 0, 'status' => 'pending'];
    $check($stats->answer(10, $plan)['report']['rows'] === [['Test School A', 1]], 'Payment status must filter school reports.');
    $plan = ['topic' => 'students', 'groupBy' => 'school', 'place' => 0, 'status' => 'all'];
    $check($stats->answer(10, $plan)['report']['rows'] === [['Test School A', 2]], 'Student grouping must deduplicate student IDs.');
    $plan = ['topic' => 'schedules', 'groupBy' => 'event', 'place' => 0, 'status' => 'unplaced'];
    $check($stats->answer(10, $plan)['report']['rows'] === [['Test Event A', 1]], 'Unplaced schedules must support event grouping.');
    for ($i = 100; $i <= 600; $i++) {
        $db->execute('INSERT INTO events VALUES (?, ?)', [$i, 'Extra event ' . $i]);
        $db->execute('INSERT INTO resultpositions VALUES (?,10,1,7,2026,NULL,?,1,3)', [$i, $i]);
    }
    $answer = $stats->answer(10, ['topic' => 'results', 'groupBy' => 'event', 'place' => 3, 'status' => 'all']);
    $check(count($answer['report']['rows']) === 500 && $answer['metrics'][0]['value'] === 501,
        'Grouped reports must cap rows at 500 while retaining the complete total.');
    $check(in_array('Showing the first 500 groups; the total includes all matching entries.', $answer['notes'], true),
        'Truncation must be explained explicitly.');
    try {
        $stats->answer(999, 'students');
        throw new RuntimeException('A missing season was accepted.');
    } catch (DomainException) {
        $checks++;
    }
} finally {
    foreach (array_reverse($created) as $table) {
        $db->execute("DROP TEMPORARY TABLE $table");
    }
}
echo "Dashboard assistant: $checks checks passed. No external API requests made.\n";
