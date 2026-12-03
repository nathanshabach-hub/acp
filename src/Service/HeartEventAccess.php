<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Database\Connection;
use Cake\Http\Exception\ForbiddenException;

final class HeartEventAccess
{
    public function __construct(private Connection $connection)
    {
    }

    public function registration(int $registrationId, int $userId): array
    {
        $user = $this->connection->execute(
            'SELECT id, user_type, school_id FROM users WHERE id=? AND status=1 AND activation_status=1',
            [$userId],
        )->fetch('assoc');
        if (!$user || !in_array($user['user_type'], ['School', 'Teacher_Parent'], true)) {
            throw new ForbiddenException('School or registered supervisor access required.');
        }
        $schoolId = $user['user_type'] === 'School' ? $userId : (int)$user['school_id'];
        $registration = $this->connection->execute(
            'SELECT * FROM conventionregistrations WHERE id=? AND user_id=?',
            [$registrationId, $schoolId],
        )->fetch('assoc');
        if (!$registration || $schoolId <= 0) {
            throw new ForbiddenException('This convention registration does not belong to your school.');
        }
        if ($user['user_type'] === 'Teacher_Parent' && !$this->connection->execute(
            'SELECT id FROM conventionregistrationteachers
             WHERE conventionregistration_id=? AND user_id=? AND teacher_id=? AND status=1 LIMIT 1',
            [$registrationId, $schoolId, $userId],
        )->fetch('assoc')) {
            throw new ForbiddenException('You are not registered as a supervisor for this convention.');
        }

        return $registration;
    }

    public function studentIds(array $registration, int $userId, string $role): array
    {
        $sql = "SELECT DISTINCT s.student_id FROM conventionregistrationstudents s
                JOIN users u ON u.id=s.student_id AND u.school_id=s.user_id AND u.user_type='Student'
                WHERE s.conventionregistration_id=? AND s.user_id=?";
        $params = [(int)$registration['id'], (int)$registration['user_id']];
        if ($role === 'Teacher_Parent') {
            $sql .= ' AND s.teacher_parent_id=?';
            $params[] = $userId;
        } elseif ($role !== 'School') {
            throw new ForbiddenException('School or registered supervisor access required.');
        }

        return array_map('intval', array_column($this->connection->execute($sql, $params)->fetchAll('assoc'), 'student_id'));
    }
}
