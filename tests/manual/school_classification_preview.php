<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/config/bootstrap.php';

use App\Deployment\Environment;
use App\Service\SchoolClassificationPreview;
use App\Service\SchoolClassificationTransfer;
use Cake\Datasource\ConnectionManager;

if (Environment::isHosted()) {
    throw new RuntimeException('Run preview fixtures locally only.');
}
$db = ConnectionManager::get('default');
$schema = $db->execute('SHOW CREATE TABLE users')->fetch('num')[1];
$db->execute(preg_replace('/^CREATE TABLE /', 'CREATE TEMPORARY TABLE ', $schema));
$accounts = [
    [1, 'A', 'Alpha', null],
    [2, 'B', 'Beta', 'hssp'],
    [3, 'C', 'Charlie', 'school'],
    [4, 'D', 'Delta', 'school'],
    [5, 'dup-live', 'Duplicate', 'school'],
    [6, 'DUP-LIVE', 'Duplicate', 'hssp'],
    [7, 'case', 'Case', 'school'],
    [8, 'name', 'Old name', 'school'],
    [9, 'bad', 'Bad type', 'unexpected'],
    [10, 'empty-name', '', 'school'],
];
foreach ($accounts as [$id, $code, $name, $kind]) {
    $db->execute(
        'INSERT INTO users (id, slug, user_type, customer_code, first_name, school_kind) VALUES (?, ?, ?, ?, ?, ?)',
        [$id, 'preview-' . $id, 'School', $code, $name, $kind]
    );
}
$input = tmpfile();
$report = tmpfile();
if ($input === false || $report === false) {
    throw new RuntimeException('Could not create temporary test files.');
}
$header = ['#', 'BP Code', 'BP Name', 'Telephone 1', 'Telephone 2', 'E-Mail',
    'Bill-to Street', 'Bill-to Block', 'Bill-to City', 'Bill-to Zip Code', 'Bill-to Country', 'Account Type'];
fputcsv($input, $header, ',', '"', '');
$fixture = [
    ['A', 'Alpha', 'HSSP', 'proposed change'],
    ['B', 'Beta', 'HSSP', 'already matches'],
    ['C', 'Charlie', 'Unclassified', 'unclassified skipped'],
    ['D', 'Delta', 'invalid', 'invalid CSV type'],
    ['', 'No code', 'School', 'missing BP Code'],
    ['MISSING', 'Missing', 'School', 'no matching account'],
    ['dup-live', 'Duplicate', 'School', 'duplicate destination BP Code'],
    ['CASE', 'Case', 'HSSP', 'BP Code differs in case or spacing'],
    ['name', 'New name', 'HSSP', 'account name differs'],
    ['bad', 'Bad type', 'HSSP', 'invalid destination type'],
    ['empty-name', '', 'HSSP', 'missing account name'],
    ['SOURCE', 'Duplicate', 'School', 'duplicate CSV BP Code'],
    ['source', 'Duplicate', 'HSSP', 'duplicate CSV BP Code'],
    ["'=code", 'Escaped', 'School', 'escaped BP Code requires review'],
];
foreach ($fixture as [$code, $name, $kind]) {
    fputcsv($input, ['', $code, $name, '', '', '', '', '', '', '', '', $kind], ',', '"', '');
}
rewind($input);
$before = $db->execute('SELECT id, school_kind FROM users ORDER BY id')->fetchAll('assoc');
$counts = (new SchoolClassificationPreview())->generate($db, $input, $report);
$after = $db->execute('SELECT id, school_kind FROM users ORDER BY id')->fetchAll('assoc');
if ($before !== $after || array_sum($counts) !== count($fixture)) {
    throw new RuntimeException('Preview must report all records without changing accounts.');
}
rewind($report);
fgetcsv($report, 0, ',', '"', '');
foreach ($fixture as $index => $expected) {
    $row = fgetcsv($report, 0, ',', '"', '');
    if ($row === false || (int)$row[0] !== $index + 2 || $row[7] !== $expected[3]) {
        throw new RuntimeException('Unexpected preview result for fixture ' . ($index + 1));
    }
}
$bad = tmpfile();
fputcsv($bad, ['wrong', 'header'], ',', '"', '');
rewind($bad);
try {
    (new SchoolClassificationPreview())->generate($db, $bad, $report);
    throw new RuntimeException('Invalid headers must be rejected.');
} catch (RuntimeException $error) {
    if (!str_contains($error->getMessage(), 'header')) {
        throw $error;
    }
}
$transfer = new SchoolClassificationTransfer();
$backup = tmpfile();
rewind($input);
try {
    $transfer->apply($db, $input, $backup, 2);
    throw new RuntimeException('An unexpected change count must block the transfer.');
} catch (RuntimeException $error) {
    if (!str_contains($error->getMessage(), 'Expected 2 proposed changes, found 1')) {
        throw $error;
    }
}
if ($db->execute('SELECT id, school_kind FROM users ORDER BY id')->fetchAll('assoc') !== $before
    || fstat($backup)['size'] !== 0) {
    throw new RuntimeException('A count mismatch must not write a backup or change classifications.');
}

$readOnly = fopen(__FILE__, 'rb');
rewind($input);
set_error_handler(static function (int $severity, string $message): never {
    throw new RuntimeException($message);
});
try {
    try {
        $transfer->apply($db, $input, $readOnly, 1);
        throw new RuntimeException('A failed backup must prevent all updates.');
    } catch (RuntimeException $error) {
        if (!str_contains($error->getMessage(), 'Transfer stopped after 0 updates')) {
            throw $error;
        }
    }
} finally {
    restore_error_handler();
    fclose($readOnly);
}
if ($db->execute('SELECT id, school_kind FROM users ORDER BY id')->fetchAll('assoc') !== $before) {
    throw new RuntimeException('A backup failure must not change classifications.');
}

rewind($input);
$allBefore = $db->execute('SELECT * FROM users ORDER BY id')->fetchAll('assoc');
$updated = $transfer->apply($db, $input, $backup, 1);
$allAfter = $db->execute('SELECT * FROM users ORDER BY id')->fetchAll('assoc');
$allBefore[0]['school_kind'] = 'hssp';
if ($updated !== 1 || $allBefore !== $allAfter) {
    throw new RuntimeException('Only the proposed classification may change; all other fields and exceptions must be preserved.');
}
rewind($backup);
$saved = json_decode(stream_get_contents($backup), true, 512, JSON_THROW_ON_ERROR);
if (count($saved['changes']) !== 1 || $saved['changes'][0]['id'] !== '1'
    || $saved['changes'][0]['previous_kind'] !== null || $saved['changes'][0]['new_kind'] !== 'hssp') {
    throw new RuntimeException('The persisted backup must include the exact previous and new classifications.');
}
rewind($input);
try {
    $transfer->apply($db, $input, $backup, 1);
    throw new RuntimeException('A repeated transfer must refuse an outdated expected count.');
} catch (RuntimeException $error) {
    if (!str_contains($error->getMessage(), 'Expected 1 proposed changes, found 0')) {
        throw $error;
    }
}
echo "School classification preview and transfer checks passed. Only a temporary table was used.\n";
