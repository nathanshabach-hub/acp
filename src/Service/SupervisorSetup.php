<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Datasource\ConnectionInterface;
use DomainException;

final class SupervisorSetup
{
    private const INVALID = 'Invalid supervisor ID or setup code. Ask your school for help.';

    public function __construct(private ConnectionInterface $db)
    {
    }

    public static function eligible(int $status, int $verified, bool $hasPassword): bool
    {
        return ($status === 1 && $verified === 1)
            || (in_array($status, [0, 1], true) && $verified === 0 && !$hasPassword);
    }

    public function issue(int $userId, int $schoolId): string
    {
        return $this->db->transactional(function () use ($userId, $schoolId) {
            return $this->issueInTransaction($userId, $schoolId);
        });
    }

    public function bulkSupervisors(int $schoolId): array
    {
        $rows = $this->db->execute(
            "SELECT u.id, u.first_name, u.last_name
             FROM users u JOIN users school ON school.id = u.school_id
             WHERE u.school_id = ? AND u.user_type = 'Teacher_Parent' AND u.status = 1 AND u.activation_status IN (0, 1)
               AND (u.password IS NULL OR BINARY u.password = '' OR BINARY u.password = '0')
               AND school.user_type = 'School' AND school.status = 1 AND school.activation_status = 1
             ORDER BY u.id",
            [$schoolId]
        )->fetchAll('assoc');
        if (!$rows) {
            throw new DomainException('No active supervisors without a password were found.');
        }

        return $rows;
    }

    public function issueBulk(int $schoolId): array
    {
        return $this->db->transactional(function () use ($schoolId) {
            $issued = [];
            foreach ($this->bulkSupervisors($schoolId) as $supervisor) {
                $id = (int)$supervisor['id'];
                $code = $this->issueInTransaction($id, $schoolId, true);
                $expires = $this->db->execute(
                    'SELECT expires FROM supervisor_setup_codes WHERE user_id = ?',
                    [$id]
                )->fetchColumn(0);
                $issued[] = [
                    'name' => trim($supervisor['first_name'] . ' ' . $supervisor['last_name']),
                    'login_id' => 'SUP-' . $id,
                    'code' => $code,
                    'expires' => $expires,
                ];
            }

            return $issued;
        });
    }

    private function issueInTransaction(int $userId, int $schoolId, bool $withoutPassword = false): string
    {
        $account = $this->account($userId);
        if (!$account || (int)$account['school_id'] !== $schoolId) {
            throw new DomainException('Select an eligible supervisor from your school.');
        }

        $code = strtoupper(bin2hex(random_bytes(8)));
        $hash = hash('sha256', $code);
        $this->db->execute(
            'INSERT INTO supervisor_setup_codes (user_id, school_id, code_hash, credential_hash, issued, expires, consumed)
             VALUES (?, ?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 7 DAY), NULL)
             ON DUPLICATE KEY UPDATE user_id = user_id',
            [$userId, $schoolId, $hash, $this->credentialHash($account)]
        );

        $stored = $this->db->execute(
            'SELECT code_hash, issued > DATE_SUB(NOW(), INTERVAL 1 MINUTE) AS recent
             FROM supervisor_setup_codes WHERE user_id = ? FOR UPDATE',
            [$userId]
        )->fetch('assoc');
        if ($stored['recent'] && !hash_equals($stored['code_hash'], $hash)) {
            throw new DomainException('Wait one minute before issuing another setup code.');
        }

        $account = $this->account($userId, true);
        if (!$account || (int)$account['school_id'] !== $schoolId
            || ($withoutPassword && ((int)$account['status'] !== 1 || !empty($account['password'])))) {
            throw new DomainException('No codes were issued. A supervisor is no longer eligible; please review the list again.');
        }
        $this->db->execute(
            'UPDATE supervisor_setup_codes SET school_id = ?, code_hash = ?, credential_hash = ?,
             issued = NOW(), expires = DATE_ADD(NOW(), INTERVAL 7 DAY), consumed = NULL WHERE user_id = ?',
            [$schoolId, $hash, $this->credentialHash($account), $userId]
        );

        return $code;
    }

    public function setup(int $userId, string $code, string $password, string $confirmation): void
    {
        $code = strtoupper(trim($code));
        if ($userId <= 0 || !preg_match('/\A[0-9A-F]{16}\z/', $code)) {
            throw new DomainException(self::INVALID);
        }
        if (!mb_check_encoding($password, 'UTF-8') || str_contains($password, "\0")
            || mb_strlen($password, 'UTF-8') < 6 || strlen($password) > 72 || $password !== $confirmation) {
            throw new DomainException('Enter matching passwords of at least 6 characters and no more than 72 bytes.');
        }

        $this->db->transactional(function () use ($userId, $code, $password) {
            $setup = $this->db->execute(
                'SELECT school_id, code_hash, credential_hash FROM supervisor_setup_codes
                 WHERE user_id = ? AND consumed IS NULL AND expires > NOW() FOR UPDATE',
                [$userId]
            )->fetch('assoc');
            $account = $this->account($userId);
            if (!$account || !$setup || (int)$account['school_id'] !== (int)$setup['school_id']
                || !hash_equals($setup['code_hash'], hash('sha256', $code))
                || !hash_equals($setup['credential_hash'], $this->credentialHash($account))) {
                throw new DomainException(self::INVALID);
            }
            $this->db->execute('UPDATE supervisor_setup_codes SET consumed = NOW() WHERE user_id = ?', [$userId]);
            // The users table can be MyISAM. Guard the password write against concurrent account changes.
            $updated = $this->db->execute(
                "UPDATE users u JOIN users school ON school.id = u.school_id
                 SET u.password = ?, u.status = 1, u.activation_status = 1, u.forgot_password_status = 0
                 WHERE u.id = ? AND u.user_type = 'Teacher_Parent' AND u.school_id = ?
                   AND u.status = ? AND u.activation_status = ?
                   AND BINARY u.email_address <=> BINARY ? AND BINARY u.password <=> BINARY ?
                   AND school.user_type = 'School' AND school.status = 1 AND school.activation_status = 1",
                [password_hash($password, PASSWORD_BCRYPT), $userId, $setup['school_id'], $account['status'],
                    $account['activation_status'], $account['email_address'], $account['password']]
            )->rowCount();
            if ($updated !== 1) {
                throw new DomainException(self::INVALID);
            }
        });
    }

    private function account(int $userId, bool $current = false): ?array
    {
        $account = $this->db->execute(
            "SELECT u.school_id, u.email_address, u.password, u.status, u.activation_status
             FROM users u JOIN users school ON school.id = u.school_id
             WHERE u.id = ? AND u.user_type = 'Teacher_Parent'
               AND school.user_type = 'School' AND school.status = 1 AND school.activation_status = 1" .
             ($current ? ' FOR UPDATE' : ''),
            [$userId]
        )->fetch('assoc');

        if (!$account || !self::eligible((int)$account['status'], (int)$account['activation_status'], !empty($account['password']))) {
            return null;
        }
        return $account;
    }

    private function credentialHash(array $account): string
    {
        return hash('sha256', (string)$account['email_address'] . "\0" . (string)$account['password']);
    }
}
