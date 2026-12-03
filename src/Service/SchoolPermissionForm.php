<?php
declare(strict_types=1);

namespace App\Service;

use App\View\AppView;
use InvalidArgumentException;

final class SchoolPermissionForm
{
    public function validate(array $input): array
    {
        $fields = [
            'school_name' => 'School Name',
            'convention_name' => 'Convention',
            'season_year' => 'Year',
            'notes' => 'Special Student Notes',
            'first_aid_officer' => 'First Aid Officer',
            'training_updated' => 'Training Updated',
            'signatories' => 'School Signatories',
            'position' => 'Position',
            'phone' => 'Phone',
            'date' => 'Date',
        ];
        $values = [];
        foreach ($fields as $key => $label) {
            $value = $input[$key] ?? '';
            if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
                throw new InvalidArgumentException("$label must contain valid text.");
            }
            $value = trim($value);
            if ($value === '' && $key !== 'notes') {
                throw new InvalidArgumentException("Please complete $label.");
            }
            $limit = $key === 'notes' ? 4000 : 255;
            if (mb_strlen($value) > $limit) {
                throw new InvalidArgumentException("$label must be no longer than $limit characters.");
            }
            $values[$key] = $value;
        }
        foreach ([
            'ack_permission' => 'Permission and consent',
            'ack_privilege' => 'Participation privilege',
            'ack_risks' => 'Risk acknowledgement',
            'ack_activities' => 'Activities',
            'ack_transport' => 'Transportation',
            'ack_competitions' => 'Competitions',
            'ack_responsibility' => 'Sponsor responsibility',
        ] as $key => $label) {
            if (($input[$key] ?? null) !== '1') {
                throw new InvalidArgumentException("Please tick $label.");
            }
            $values[$key] = '1';
        }
        if (!preg_match('/\A[0-9]{4}\z/', $values['season_year'])) {
            throw new InvalidArgumentException('Year must contain four digits.');
        }

        return $values;
    }

    public function pdf(array $input): string
    {
        $values = $this->validate($input);
        $view = new AppView();
        $view->set(['pdfMode' => true, 'formValues' => $values]);
        $html = $view->render('Conventionregistrations/permissionsformschools', false);
        $pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(12, 12, 12);
        $pdf->SetAutoPageBreak(true, 12);
        $pdf->SetTitle('Permission For Participation Form - Schools');
        $pdf->SetAuthor('Accelerate Educational Ministries');
        $pdf->SetFont('dejavusans', '', 9);
        $pdf->AddPage();
        $pdf->writeHTML($html);

        return $pdf->Output('', 'S');
    }
}
