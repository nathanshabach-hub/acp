<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Datasource\ConnectionInterface;
use DomainException;

final class SchoolSupervisorFeePayments
{
    public function __construct(private ConnectionInterface $db)
    {
    }

    public function paidIds(int $registrationId, int $schoolId): array
    {
        $rows = $this->db->execute(
            'SELECT t.id FROM conventionregistrationteachers t
             JOIN conventionregistrations r ON r.id = t.conventionregistration_id
             JOIN school_supervisor_fee_payments p ON p.conventionregistrationteacher_id = t.id
             WHERE r.id = ? AND r.user_id = ? AND p.paid = 1',
            [$registrationId, $schoolId]
        )->fetchAll('assoc');

        return array_map(static fn($row) => (int)$row['id'], $rows);
    }

    public function billableIds(int $registrationId, int $schoolId): array
    {
        $rows = $this->db->execute(
            'SELECT t.id FROM conventionregistrationteachers t
             JOIN conventionregistrations r ON r.id = t.conventionregistration_id
             JOIN school_supervisor_fee_payments p ON p.conventionregistrationteacher_id = t.id
             WHERE r.id = ? AND r.user_id = ? AND p.paid = 1
             AND NOT EXISTS (
                 SELECT 1 FROM transactionteachers tt
                 WHERE tt.conventionregistration_id = t.conventionregistration_id
                   AND (tt.conventionregistrationteacher_id = t.id OR tt.teacher_id = t.teacher_id)
                   AND (tt.status <> 4 OR tt.status IS NULL)
             )
             ORDER BY t.id',
            [$registrationId, $schoolId]
        )->fetchAll('assoc');

        return array_map(static fn($row) => (int)$row['id'], $rows);
    }

    public function save(int $registrationId, int $schoolId, array $displayed, array $paid, array $originalPaid): void
    {
        $displayed = $this->ids($displayed);
        $paid = $this->ids($paid);
        $originalPaid = $this->ids($originalPaid);
        if (!$displayed || count($displayed) > 30 || array_diff($paid, $displayed)
            || array_diff($originalPaid, $displayed)) {
            throw new DomainException('Invalid supervisor payment selection.');
        }

        $this->db->transactional(function () use ($registrationId, $schoolId, $displayed, $paid, $originalPaid): void {
            $registration = $this->db->execute(
                'SELECT id FROM conventionregistrations WHERE id = ? AND user_id = ? FOR UPDATE',
                [$registrationId, $schoolId]
            )->fetch('assoc');
            if (!$registration) {
                throw new DomainException('Choose a convention registration for your own school.');
            }
            $rows = $this->db->execute(
                'SELECT id FROM conventionregistrationteachers WHERE conventionregistration_id = ? AND id IN (' .
                implode(',', array_fill(0, count($displayed), '?')) . ') FOR UPDATE',
                array_merge([$registrationId], $displayed)
            )->fetchAll('assoc');
            if (count($rows) !== count($displayed)) {
                throw new DomainException('The supervisor list changed. No payment statuses were saved.');
            }

            $changed = array_values(array_merge(array_diff($paid, $originalPaid), array_diff($originalPaid, $paid)));
            if (!$changed) {
                return;
            }
            $rows = $this->db->execute(
                'SELECT conventionregistrationteacher_id, paid FROM school_supervisor_fee_payments
                 WHERE conventionregistrationteacher_id IN (' .
                implode(',', array_fill(0, count($changed), '?')) . ') FOR UPDATE',
                $changed
            )->fetchAll('assoc');
            $currentPaid = [];
            foreach ($rows as $row) {
                if ((int)$row['paid'] === 1) {
                    $currentPaid[] = (int)$row['conventionregistrationteacher_id'];
                }
            }
            foreach ($changed as $id) {
                if (in_array($id, $currentPaid, true) !== in_array($id, $originalPaid, true)) {
                    throw new DomainException('Payment statuses changed elsewhere. Reload the page and try again.');
                }
            }
            foreach ($changed as $id) {
                $this->db->execute(
                    'INSERT INTO school_supervisor_fee_payments
                     (conventionregistrationteacher_id, paid, updated_by, updated_at) VALUES (?, ?, ?, NOW())
                     ON DUPLICATE KEY UPDATE
                     updated_by = IF(paid <> VALUES(paid), VALUES(updated_by), updated_by),
                     updated_at = IF(paid <> VALUES(paid), VALUES(updated_at), updated_at),
                     paid = VALUES(paid)',
                    [$id, in_array($id, $paid, true) ? 1 : 0, $schoolId]
                );
            }
        });
    }

    private function ids(array $values): array
    {
        $ids = [];
        foreach ($values as $value) {
            if ((!is_string($value) && !is_int($value))
                || !preg_match('/\A[1-9][0-9]{0,17}\z/', (string)$value)) {
                throw new DomainException('Invalid supervisor payment selection.');
            }
            $ids[] = (int)$value;
        }
        if (count($ids) !== count(array_unique($ids))) {
            throw new DomainException('Invalid supervisor payment selection.');
        }

        return $ids;
    }
}
