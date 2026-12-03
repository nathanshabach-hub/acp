<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$backupPath = null;
$input = $backup = null;
try {
    if (getenv('ACP_ENV') !== 'demo') {
        throw new RuntimeException('This update is restricted to hosted Demo (ACP_ENV=demo).');
    }
    if ($argc !== 4 || !str_starts_with($argv[1], '/') || $argv[2] !== '--apply'
        || !preg_match('/\A--expected-changes=([1-9][0-9]*)\z/', $argv[3], $match)) {
        throw new RuntimeException('Usage: php bin/apply_school_classifications.php /absolute/export.csv --apply --expected-changes=COUNT');
    }
    require dirname(__DIR__) . '/config/bootstrap.php';

    $input = fopen($argv[1], 'rb');
    if ($input === false) {
        throw new RuntimeException('Could not open the exported CSV.');
    }
    $directory = \App\Deployment\Environment::settings()['storageRoot'] . '/tmp';
    $backupPath = $directory . '/school-classification-backup-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.json';
    umask(0077);
    $backup = fopen($backupPath, 'x');
    if ($backup === false) {
        throw new RuntimeException('Could not create the private backup. No accounts were changed.');
    }
    echo "Target: hosted Demo only.\nPrivate backup: $backupPath\n";
    $updated = (new \App\Service\SchoolClassificationTransfer())->apply(
        \Cake\Datasource\ConnectionManager::get('default'),
        $input,
        $backup,
        (int)$match[1],
    );
    echo "Updated and verified: $updated account classifications.\n";
    echo "Only school_kind was changed. Keep the backup private.\n";
} catch (\Throwable $error) {
    fwrite(STDERR, 'ERROR: ' . $error->getMessage() . "\n");
    if ($backupPath !== null) {
        fwrite(STDERR, "Backup location (may be empty if validation failed): $backupPath\n");
    }
    exit(1);
} finally {
    if (is_resource($backup)) {
        fclose($backup);
    }
    if (is_resource($input)) {
        fclose($input);
    }
}
