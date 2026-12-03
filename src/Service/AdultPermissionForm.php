<?php
declare(strict_types=1);

namespace App\Service;

use App\View\AppView;
use InvalidArgumentException;

final class AdultPermissionForm
{
    public function roster(array $forms, int $year): array
    {
        $roster = [];
        $name = static fn($user): string => trim(implode(' ', array_filter([
            $user->first_name, $user->middle_name, $user->last_name,
        ], static fn($part): bool => $part !== null && $part !== '')));
        foreach ($forms as $form) {
            $supervisor = $form['supervisor'];
            $students = [];
            foreach ($form['assignedStudents'] as $student) {
                $students[] = [
                    'id' => (int)$student->id,
                    'name' => $name($student),
                    'gender' => strtoupper((string)$student->gender),
                    'age' => $student->birth_year && is_numeric($student->birth_year)
                        ? (string)($year - (int)$student->birth_year) : '',
                ];
            }
            usort($students, static fn(array $a, array $b): int => $a['id'] <=> $b['id']);
            $roster[(int)$supervisor->id] = [
                'id' => (int)$supervisor->id,
                'name' => $name($supervisor),
                'gender' => strtoupper((string)$supervisor->gender),
                'phone' => (string)($supervisor->phone ?: $supervisor->phone2),
                'students' => $students,
            ];
        }
        ksort($roster);

        return array_values($roster);
    }

    public function revision(array $roster): string
    {
        return hash('sha256', json_encode($roster, JSON_THROW_ON_ERROR));
    }

    public function defaults(array $roster, string $date): array
    {
        $values = [];
        foreach ($roster as $adult) {
            $values[$adult['id']] = [
                'phone' => $adult['phone'],
                'signature' => $adult['name'],
                'date' => $date,
                'supervisor' => '1',
            ];
        }

        return $values;
    }

    public function validate(array $input, array $roster): array
    {
        if (!$roster) {
            throw new InvalidArgumentException('No supervisors are registered for this convention.');
        }
        $expected = array_map('strval', array_column($roster, 'id'));
        $actual = array_map('strval', array_keys($input));
        sort($expected);
        sort($actual);
        if ($actual !== $expected) {
            throw new InvalidArgumentException('The supervisor list changed. Reopen the form before submitting.');
        }
        $validated = [];
        foreach ($roster as $adult) {
            $id = $adult['id'];
            if (!is_array($input[$id])) {
                throw new InvalidArgumentException('Please complete each adult registration form.');
            }
            $values = [];
            foreach (['phone', 'years', 'months', 'other_position', 'signature', 'date'] as $field) {
                $value = $input[$id][$field] ?? '';
                if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > 255) {
                    throw new InvalidArgumentException("Invalid $field for " . $adult['name'] . '. Use text no longer than 255 characters.');
                }
                $values[$field] = trim($value);
            }
            foreach (['signature', 'date'] as $field) {
                if ($values[$field] === '') {
                    throw new InvalidArgumentException("Please complete $field for " . $adult['name'] . '.');
                }
            }
            if (($values['years'] !== '' && !preg_match('/\A[0-9]{1,3}\z/', $values['years']))
                || ($values['months'] !== '' && !preg_match('/\A(?:[0-9]|1[01])\z/', $values['months']))) {
                throw new InvalidArgumentException('Experience must use whole years and months from 0 to 11 for ' . $adult['name'] . '.');
            }
            foreach (['over_21', 'pastor', 'principal', 'parent', 'monitor', 'coach', 'supervisor',
                'first_aid', 'volunteer', 'scripture'] as $field) {
                $value = $input[$id][$field] ?? '0';
                if (!in_array($value, ['0', '1'], true)) {
                    throw new InvalidArgumentException('Invalid checkbox selection for ' . $adult['name'] . '.');
                }
                $values[$field] = $value;
            }
            $validated[$id] = $values;
        }

        return $validated;
    }

    public function pdf(array $input, array $roster, string $schoolName, string $customerCode): string
    {
        $values = $this->validate($input, $roster);
        $view = new AppView();
        $view->set([
            'pdfMode' => true, 'formValues' => $values, 'adultForms' => $roster,
            'schoolName' => $schoolName, 'customerCode' => $customerCode,
        ]);
        $html = $view->render('Conventionregistrations/permissionsformadult', false);
        $pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(12, 12, 12);
        $pdf->SetAutoPageBreak(true, 12);
        $pdf->SetTitle('Adult Registration Forms');
        $pdf->SetAuthor('Accelerate Educational Ministries');
        $pdf->SetFont('dejavusans', '', 9);
        $pdf->AddPage();
        $pdf->writeHTML($html);

        return $pdf->Output('', 'S');
    }
}
