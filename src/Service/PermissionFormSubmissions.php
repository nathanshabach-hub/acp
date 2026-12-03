<?php
namespace App\Service;

use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;
use InvalidArgumentException;

class PermissionFormSubmissions
{
    private string $metadataFile;
    private string $uploadDirectory;

    public function __construct(?string $root = null)
    {
        $root ??= TMP . 'permission-form-submissions';
        $this->metadataFile = $root . DS . 'submissions.json';
        $this->uploadDirectory = $root . DS . 'files';
    }

    public function submit(
        UploadedFileInterface $file,
        string $formType,
        int $userId,
        int $registrationId,
        int $conventionSeasonId,
        string $schoolName
    ): array {
        $allowedTypes = [
            'hssp_students' => 'HSSP Students Form',
            'schools' => 'Schools Form',
            'adult_registration' => 'Adult Registration Form',
        ];
        if (!isset($allowedTypes[$formType])) {
            throw new InvalidArgumentException('Please choose a valid permission form type.');
        }
        if ($file->getError() !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('The permission form could not be uploaded.');
        }

        $originalName = trim((string)$file->getClientFilename());
        $extension = strtolower((string)pathinfo($originalName, PATHINFO_EXTENSION));
        $size = (int)$file->getSize();
        if ($extension !== 'pdf' || $size <= 0 || $size > 10 * 1024 * 1024) {
            throw new InvalidArgumentException('Upload a PDF permission form no larger than 10 MB.');
        }

        $temporaryPath = (string)$file->getStream()->getMetadata('uri');
        $mimeType = is_file($temporaryPath) ? (new \finfo(FILEINFO_MIME_TYPE))->file($temporaryPath) : '';
        if ($mimeType !== 'application/pdf') {
            throw new InvalidArgumentException('The uploaded file is not a valid PDF.');
        }

        $this->ensureDirectories();
        $id = bin2hex(random_bytes(16));
        $storedName = $id . '.pdf';
        $file->moveTo($this->uploadDirectory . DS . $storedName);

        $submission = [
            'id' => $id,
            'form_type' => $formType,
            'form_label' => $allowedTypes[$formType],
            'user_id' => $userId,
            'conventionregistration_id' => $registrationId,
            'conventionseason_id' => $conventionSeasonId,
            'school_name' => $schoolName,
            'original_name' => $originalName,
            'stored_name' => $storedName,
            'size' => $size,
            'submitted_at' => date('Y-m-d H:i:s'),
        ];

        try {
            $this->append($submission);
        } catch (\Throwable $exception) {
            @unlink($this->uploadDirectory . DS . $storedName);
            throw $exception;
        }

        return $submission;
    }

    public function submitSchoolsForm(
        array $values,
        int $userId,
        int $registrationId,
        int $conventionSeasonId,
        string $schoolName
    ): array {
        $pdf = (new SchoolPermissionForm())->pdf($values);
        return $this->submitGeneratedPdf($pdf, 'schools', 'schools-permission-form.pdf', $userId, $registrationId, $conventionSeasonId, $schoolName);
    }

    public function submitHsspForm(
        array $values,
        array $roster,
        int $userId,
        int $registrationId,
        int $conventionSeasonId,
        string $schoolName,
        string $conventionName,
        int $year
    ): array {
        $pdf = (new HsspPermissionForm())->pdf($values, $roster, $schoolName, $conventionName, $year);
        return $this->submitGeneratedPdf($pdf, 'hssp_students', 'hssp-students-permission-form.pdf', $userId, $registrationId, $conventionSeasonId, $schoolName);
    }

    public function submitAdultForms(
        array $values,
        array $roster,
        int $userId,
        int $registrationId,
        int $conventionSeasonId,
        string $schoolName,
        string $customerCode
    ): array {
        $pdf = (new AdultPermissionForm())->pdf($values, $roster, $schoolName, $customerCode);
        return $this->submitGeneratedPdf($pdf, 'adult_registration', 'adult-registration-forms.pdf', $userId, $registrationId, $conventionSeasonId, $schoolName);
    }

    private function submitGeneratedPdf(
        string $pdf,
        string $formType,
        string $filename,
        int $userId,
        int $registrationId,
        int $conventionSeasonId,
        string $schoolName
    ): array {
        if ($userId <= 0 || $registrationId <= 0 || $conventionSeasonId <= 0 || trim($schoolName) === '') {
            throw new InvalidArgumentException('A school and convention season are required to submit this form.');
        }
        $stream = tmpfile();
        if ($stream === false) {
            throw new RuntimeException('Unable to prepare the permission form PDF.');
        }
        try {
            if (fwrite($stream, $pdf) !== strlen($pdf) || !rewind($stream)) {
                throw new RuntimeException('Unable to write the permission form PDF.');
            }
            $file = new \Laminas\Diactoros\UploadedFile(
                $stream,
                strlen($pdf),
                UPLOAD_ERR_OK,
                $filename,
                'application/pdf'
            );
            return $this->submit($file, $formType, $userId, $registrationId, $conventionSeasonId, $schoolName);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function all(): array
    {
        if (!is_file($this->metadataFile)) {
            return [];
        }
        $handle = fopen($this->metadataFile, 'r');
        if ($handle === false) {
            throw new RuntimeException('Unable to open permission form submission storage.');
        }
        try {
            if (!flock($handle, LOCK_SH)) {
                throw new RuntimeException('Unable to lock permission form submission storage.');
            }
            $contents = stream_get_contents($handle);
            if ($contents === false) {
                throw new RuntimeException('Unable to read permission form submission storage.');
            }
            $decoded = json_decode($contents, true);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
        if (!is_array($decoded)) {
            throw new RuntimeException('Permission form submission metadata is invalid.');
        }

        return $decoded;
    }

    public function forSeason(int $conventionSeasonId): array
    {
        if ($conventionSeasonId <= 0) {
            return [];
        }

        return array_values(array_filter($this->all(), static function (array $submission) use ($conventionSeasonId): bool {
            return (int)($submission['conventionseason_id'] ?? 0) === $conventionSeasonId;
        }));
    }

    public function forRegistration(int $registrationId): array
    {
        return array_values(array_filter($this->all(), static function (array $submission) use ($registrationId): bool {
            return (int)($submission['conventionregistration_id'] ?? 0) === $registrationId;
        }));
    }

    public function groupedForSeason(int $conventionSeasonId): array
    {
        $schools = [];
        foreach ($this->forSeason($conventionSeasonId) as $submission) {
            $userId = (int)$submission['user_id'];
            if (!isset($schools[$userId])) {
                $schools[$userId] = [
                    'school_name' => $submission['school_name'],
                    'submitted_at' => $submission['submitted_at'],
                    'submissions' => [],
                ];
            }
            if ($submission['submitted_at'] > $schools[$userId]['submitted_at']) {
                $schools[$userId]['submitted_at'] = $submission['submitted_at'];
                $schools[$userId]['school_name'] = $submission['school_name'];
            }
            $schools[$userId]['submissions'][] = $submission;
        }
        usort($schools, static fn(array $a, array $b): int => strcmp($b['submitted_at'], $a['submitted_at']));

        return $schools;
    }

    public function find(string $id): ?array
    {
        foreach ($this->all() as $submission) {
            if (hash_equals((string)($submission['id'] ?? ''), $id)) {
                return $submission;
            }
        }

        return null;
    }

    public function filePath(array $submission): string
    {
        $storedName = basename((string)($submission['stored_name'] ?? ''));
        $path = $this->uploadDirectory . DS . $storedName;
        if ($storedName === '' || !is_file($path)) {
            throw new RuntimeException('The submitted permission form file is missing.');
        }

        return $path;
    }

    public function delete(string $id, int $conventionSeasonId): void
    {
        if ($conventionSeasonId <= 0 || !is_file($this->metadataFile)) {
            throw new InvalidArgumentException('Permission form not found in the selected convention season.');
        }
        $handle = fopen($this->metadataFile, 'r+');
        if ($handle === false) {
            throw new RuntimeException('Unable to open permission form submission storage.');
        }
        try {
            if (!flock($handle, LOCK_EX)) {
                throw new RuntimeException('Unable to lock permission form submission storage.');
            }
            $contents = stream_get_contents($handle);
            if ($contents === false) {
                throw new RuntimeException('Unable to read permission form submission storage.');
            }
            $submissions = json_decode($contents, true);
            if (!is_array($submissions)) {
                throw new RuntimeException('Permission form submission metadata is invalid.');
            }
            $selected = null;
            foreach ($submissions as $index => $submission) {
                if (hash_equals((string)($submission['id'] ?? ''), $id)
                    && (int)($submission['conventionseason_id'] ?? 0) === $conventionSeasonId) {
                    $selected = $index;
                    break;
                }
            }
            if ($selected === null) {
                throw new InvalidArgumentException('Permission form not found in the selected convention season.');
            }
            $path = $this->filePath($submissions[$selected]);
            unset($submissions[$selected]);
            $encoded = json_encode(array_values($submissions), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($encoded === false) {
                throw new RuntimeException('Unable to encode permission form submissions.');
            }
            try {
                $this->writeMetadataContents($handle, $encoded);
                if (!unlink($path)) {
                    throw new RuntimeException('Unable to delete the submitted permission form PDF.');
                }
            } catch (RuntimeException $exception) {
                try {
                    $this->writeMetadataContents($handle, $contents);
                } catch (RuntimeException $restoreException) {
                    throw new RuntimeException('Permission form deletion failed and its metadata could not be restored: '
                        . $restoreException->getMessage(), 0, $exception);
                }
                throw $exception;
            }
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function ensureDirectories(): void
    {
        foreach ([dirname($this->metadataFile), $this->uploadDirectory] as $directory) {
            if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
                throw new RuntimeException('Unable to create permission form storage.');
            }
        }
    }

    private function append(array $submission): void
    {
        $this->ensureDirectories();
        $handle = fopen($this->metadataFile, 'c+');
        if ($handle === false) {
            throw new RuntimeException('Unable to open permission form submission storage.');
        }
        if (!flock($handle, LOCK_EX)) {
            fclose($handle);
            throw new RuntimeException('Unable to lock permission form submission storage.');
        }

        rewind($handle);
        $contents = stream_get_contents($handle);
        $submissions = $contents !== '' ? json_decode($contents, true) : [];
        if (!is_array($submissions)) {
            flock($handle, LOCK_UN);
            fclose($handle);
            throw new RuntimeException('Permission form submission metadata is invalid.');
        }
        array_unshift($submissions, $submission);
        $encoded = json_encode($submissions, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($encoded === false) {
            flock($handle, LOCK_UN);
            fclose($handle);
            throw new RuntimeException('Unable to encode permission form submissions.');
        }

        try {
            $this->writeMetadataContents($handle, $encoded);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function writeMetadataContents($handle, string $contents): void
    {
        if (!rewind($handle) || fwrite($handle, $contents) !== strlen($contents)
            || !ftruncate($handle, strlen($contents)) || !fflush($handle)) {
            throw new RuntimeException('Unable to save permission form submission metadata.');
        }
    }
}
