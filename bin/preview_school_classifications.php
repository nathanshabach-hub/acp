<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || getenv('ACP_ENV') !== 'demo') {
    throw new RuntimeException('Run this read-only preview in the hosted Demo environment only (ACP_ENV=demo).');
}
if ($argc !== 2 || !str_starts_with($argv[1], '/')) {
    throw new RuntimeException('Provide the absolute path to the exported CSV.');
}

require dirname(__DIR__) . '/config/bootstrap.php';

$input = fopen($argv[1], 'rb');
if ($input === false) {
    throw new RuntimeException('Could not open the exported CSV.');
}
$directory = \App\Deployment\Environment::settings()['storageRoot'] . '/tmp';
$reportPath = $directory . '/school-classification-preview-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.csv';
umask(0077);
$report = fopen($reportPath, 'x');
if ($report === false) {
    fclose($input);
    throw new RuntimeException('Could not create the private preview report.');
}

try {
    $counts = (new \App\Service\SchoolClassificationPreview())->generate(
        \Cake\Datasource\ConnectionManager::get('default'),
        $input,
        $report,
    );
    if (!fflush($report)) {
        throw new RuntimeException('Could not finish writing the preview report.');
    }
} catch (\Throwable $error) {
    fclose($report);
    fclose($input);
    if (!unlink($reportPath)) {
        throw new RuntimeException('Preview failed and the incomplete report could not be removed.', 0, $error);
    }
    throw $error;
}
fclose($report);
fclose($input);

echo "Read-only preview for hosted Demo. No accounts were changed.\n";
foreach ($counts as $result => $count) {
    echo "$result: $count\n";
}
echo "Private report: $reportPath\n";
