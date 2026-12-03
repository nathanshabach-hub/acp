<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Database\Connection;
use RuntimeException;

final class SchoolClassificationPreview
{
    /**
     * Compare a school export with existing school accounts without changing either.
     *
     * @param resource $input
     * @param resource $report
     * @return array<string, int>
     */
    public function generate(Connection $db, $input, $report): array
    {
        return $this->compare($db, $input, $report)['counts'];
    }

    /**
     * @param resource $input
     * @return array{counts: array<string, int>, changes: list<array>}
     */
    public function plan(Connection $db, $input): array
    {
        $report = tmpfile();
        if ($report === false) {
            throw new RuntimeException('Could not create the temporary comparison report.');
        }
        try {
            return $this->compare($db, $input, $report);
        } finally {
            fclose($report);
        }
    }

    /**
     * @param resource $input
     * @param resource $report
     * @return array{counts: array<string, int>, changes: list<array>}
     */
    private function compare(Connection $db, $input, $report): array
    {
        $header = fgetcsv($input, 0, ',', '"', '');
        if ($header === false) {
            throw new RuntimeException('The CSV is empty.');
        }
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]);
        $expected = ['#', 'BP Code', 'BP Name', 'Telephone 1', 'Telephone 2', 'E-Mail',
            'Bill-to Street', 'Bill-to Block', 'Bill-to City', 'Bill-to Zip Code', 'Bill-to Country', 'Account Type'];
        if ($header !== $expected) {
            throw new RuntimeException('The CSV header does not match the current all-schools export.');
        }

        $source = [];
        $sourceCodes = [];
        $record = 1;
        while (($row = fgetcsv($input, 0, ',', '"', '')) !== false) {
            $record++;
            if ($row === [null]) {
                continue;
            }
            if (count($row) !== count($expected)) {
                throw new RuntimeException("CSV record $record has the wrong number of columns.");
            }
            if (!mb_check_encoding(implode('', $row), 'UTF-8')) {
                throw new RuntimeException("CSV record $record is not valid UTF-8.");
            }
            $key = self::key($row[1]);
            $sourceCodes[$key] = ($sourceCodes[$key] ?? 0) + 1;
            $source[] = ['record' => $record, 'code' => $row[1], 'name' => $row[2], 'kind' => $row[11]];
        }
        if (!$source) {
            throw new RuntimeException('The CSV contains no account records.');
        }

        $accounts = [];
        $rows = $db->execute("SELECT id, customer_code, first_name, school_kind FROM users WHERE user_type = 'School'");
        while ($account = $rows->fetch('assoc')) {
            $key = self::key((string)$account['customer_code']);
            $accounts[$key][] = $account;
        }

        $this->write($report, ['CSV record', 'BP Code', 'CSV name', 'Live account ID', 'Live name',
            'Current type', 'CSV type', 'Result']);
        $counts = [];
        $changes = [];
        foreach ($source as $row) {
            $key = self::key($row['code']);
            $matches = $accounts[$key] ?? [];
            $account = count($matches) === 1 ? $matches[0] : null;
            $kind = strtolower(trim($row['kind']));
            if (trim($row['code']) === '') {
                $result = 'missing BP Code';
            } elseif (preg_match("/^'[\\x00-\\x20]*[=+\\-@]/", $row['code'])) {
                $result = 'escaped BP Code requires review';
            } elseif ($sourceCodes[$key] > 1) {
                $result = 'duplicate CSV BP Code';
            } elseif (!$matches) {
                $result = 'no matching account';
            } elseif (count($matches) > 1) {
                $result = 'duplicate destination BP Code';
            } elseif ($row['code'] !== (string)$account['customer_code']) {
                $result = 'BP Code differs in case or spacing';
            } elseif (trim($row['name']) === '' || trim((string)$account['first_name']) === '') {
                $result = 'missing account name';
            } elseif (self::key($row['name']) !== self::key((string)$account['first_name'])) {
                $result = 'account name differs';
            } elseif (!in_array($account['school_kind'], [null, 'school', 'hssp'], true)) {
                $result = 'invalid destination type';
            } elseif (in_array($kind, ['', 'unclassified'], true)) {
                $result = 'unclassified skipped';
            } elseif (!in_array($kind, ['school', 'hssp'], true)) {
                $result = 'invalid CSV type';
            } elseif ($kind === $account['school_kind']) {
                $result = 'already matches';
            } else {
                $result = 'proposed change';
                $changes[] = [
                    'id' => (string)$account['id'],
                    'customer_code' => (string)$account['customer_code'],
                    'first_name' => (string)$account['first_name'],
                    'previous_kind' => $account['school_kind'],
                    'new_kind' => $kind,
                ];
            }
            $counts[$result] = ($counts[$result] ?? 0) + 1;
            $this->write($report, [
                (string)$row['record'], $row['code'], $row['name'],
                (string)($account['id'] ?? ''), (string)($account['first_name'] ?? ''),
                $account === null ? '' : (string)($account['school_kind'] ?? 'unclassified'),
                $row['kind'], $result,
            ]);
        }

        return ['counts' => $counts, 'changes' => $changes];
    }

    private static function key(string $value): string
    {
        return 'v:' . mb_strtolower(trim($value), 'UTF-8');
    }

    /** @param resource $report */
    private function write($report, array $row): void
    {
        $row = array_map(static function (string $value): string {
            return preg_match('/\A(?:[\x00-\x20]*[=+\-@]|[\t\r\n])/', $value) ? "'" . $value : $value;
        }, $row);
        if (fputcsv($report, $row, ',', '"', '') === false) {
            throw new RuntimeException('Could not write the preview report.');
        }
    }
}
