<?php
declare(strict_types=1);

namespace App\Service;

use App\View\AppView;
use InvalidArgumentException;

final class HsspPermissionForm
{
    public function roster(array $students): array
    {
        $roster = [];
        foreach ($students as $student) {
            $roster[(int)$student->id] = [
                'id' => (int)$student->id,
                'name' => trim(implode(' ', array_filter([
                    $student->first_name, $student->middle_name, $student->last_name,
                ], static fn($part): bool => $part !== null && $part !== ''))),
            ];
        }
        ksort($roster);

        return array_values($roster);
    }

    public function revision(array $roster): string
    {
        return hash('sha256', json_encode($roster, JSON_THROW_ON_ERROR));
    }

    public function validate(array $input, array $roster): array
    {
        if (!$roster) {
            throw new InvalidArgumentException('No students are registered for this convention. Register the attending students before submitting.');
        }
        $values = [];
        foreach ([
            'notes' => 'Special Medical Notes',
            'signature' => 'Parent/Guardian Signatures',
            'address' => 'Address',
            'phone' => 'Phone',
            'date' => 'Date',
        ] as $key => $label) {
            $value = $input[$key] ?? '';
            $limit = $key === 'notes' ? 4000 : 255;
            if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $limit) {
                throw new InvalidArgumentException("$label must contain valid text no longer than $limit characters.");
            }
            $values[$key] = trim($value);
            if ($values[$key] === '' && !in_array($key, ['notes', 'address', 'phone'], true)) {
                throw new InvalidArgumentException("Please complete $label.");
            }
        }
        foreach ([
            'ack_permission' => 'Permission and consent',
            'ack_privilege' => 'Participation privilege',
            'ack_risks' => 'Risk acknowledgement',
            'ack_transport' => 'Transportation',
            'ack_activities' => 'Activities',
            'ack_responsibility' => 'Sponsor responsibility',
            'ack_release' => 'Liability release',
        ] as $key => $label) {
            if (($input[$key] ?? null) !== '1') {
                throw new InvalidArgumentException("Please tick $label.");
            }
            $values[$key] = '1';
        }

        return $values;
    }

    public function pdf(array $input, array $roster, string $schoolName, string $conventionName, int $year): string
    {
        $values = $this->validate($input, $roster);
        $view = new AppView();
        $view->set([
            'pdfMode' => true, 'formValues' => $values, 'hsspStudents' => $roster,
            'schoolName' => $schoolName, 'conventionName' => $conventionName, 'seasonYear' => $year,
        ]);
        $html = $view->render('Conventionregistrations/permissionsformhssp', false);
        $pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(12, 12, 12);
        $pdf->SetAutoPageBreak(true, 12);
        $pdf->SetTitle('Permission For Participation Form - HSSP Students');
        $pdf->SetAuthor('Accelerate Educational Ministries');
        $pdf->SetFont('dejavusans', '', 9);
        $pdf->AddPage();
        $pdf->writeHTML($html);

        return $pdf->Output('', 'S');
    }
}
