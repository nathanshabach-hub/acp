<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Database\Connection;
use RuntimeException;
use Throwable;

final class SchoolClassificationTransfer
{
    /**
     * @param resource $input
     * @param resource $backup A newly created private file, retained even on failure.
     * @return int Number of verified changes.
     */
    public function apply(Connection $db, $input, $backup, int $expectedChanges): int
    {
        if ($expectedChanges < 1) {
            throw new RuntimeException('The expected change count must be positive.');
        }

        $updated = 0;
        // The legacy users table may be MyISAM, so a transaction cannot protect this transfer.
        $db->execute('LOCK TABLES users WRITE');
        try {
            $plan = (new SchoolClassificationPreview())->plan($db, $input);
            if (count($plan['changes']) !== $expectedChanges) {
                throw new RuntimeException('Expected ' . $expectedChanges . ' proposed changes, found '
                    . count($plan['changes']) . '. Run the preview again and review the differences.');
            }
            $content = json_encode([
                'created_at' => date(DATE_ATOM),
                'purpose' => 'School/HSSP classification transfer',
                'counts' => $plan['counts'],
                'changes' => $plan['changes'],
            ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
            if (fwrite($backup, $content) !== strlen($content) || !fflush($backup) || !fsync($backup)) {
                throw new RuntimeException('Could not persist the classification backup. No changes were started.');
            }

            foreach ($plan['changes'] as $change) {
                $statement = $db->execute(
                    "UPDATE users SET school_kind = ? WHERE id = ? AND user_type = 'School'"
                    . ' AND BINARY customer_code = BINARY ? AND BINARY first_name = BINARY ?'
                    . ' AND school_kind <=> ?',
                    [$change['new_kind'], $change['id'], $change['customer_code'],
                        $change['first_name'], $change['previous_kind']]
                );
                if ($statement->rowCount() !== 1) {
                    throw new RuntimeException('An account no longer matches the backed-up classification.');
                }
                $updated++;
            }

            $remaining = [];
            foreach ($plan['changes'] as $change) {
                $remaining[$change['id']] = $change['new_kind'];
            }
            $rows = $db->execute("SELECT id, school_kind FROM users WHERE user_type = 'School'");
            while ($row = $rows->fetch('assoc')) {
                if (isset($remaining[$row['id']]) && $remaining[$row['id']] === $row['school_kind']) {
                    unset($remaining[$row['id']]);
                }
            }
            if ($remaining) {
                throw new RuntimeException('Post-update verification failed.');
            }

            return $updated;
        } catch (Throwable $error) {
            throw new RuntimeException(
                "Transfer stopped after $updated updates; changes may already be saved. "
                . 'Keep the backup and review the database before retrying. ' . $error->getMessage(),
                0,
                $error,
            );
        } finally {
            $db->execute('UNLOCK TABLES');
        }
    }
}
