<?php
declare(strict_types=1);

namespace App\Service;

use App\Deployment\Environment;
use Cake\Http\Exception\NotFoundException;
use Psr\Http\Message\UploadedFileInterface;

final class HeartEventFiles
{
    public function __construct(private ?string $directory = null, private ?string $legacyDirectory = null)
    {
        $this->directory ??= Environment::isHosted()
            ? Environment::settings()['storageRoot'] . '/private/events-heart'
            : ROOT . '/private/events-heart';
        $this->legacyDirectory ??= UPLOAD_EVENTS_HEART_PATH;
    }

    public function store(UploadedFileInterface $upload): array
    {
        if ($upload->getError() !== UPLOAD_ERR_OK || !$upload->getSize() || $upload->getSize() > 10 * 1024 * 1024) {
            throw new \DomainException('Upload a supported document or image no larger than 10 MB.');
        }
        $originalName = basename(str_replace('\\', '/', (string)$upload->getClientFilename()));
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $allowed = [
            'pdf' => ['application/pdf'],
            'doc' => ['application/msword', 'application/x-ole-storage', 'application/CDFV2'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
            'png' => ['image/png'],
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
        ];
        $stream = $upload->getStream();
        $stream->rewind();
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($stream->read(8192));
        $stream->rewind();
        if (!isset($allowed[$extension]) || !in_array($mime, $allowed[$extension], true)) {
            throw new \DomainException('Only valid PDF, DOC, DOCX, PNG, JPG and JPEG files are allowed.');
        }
        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Could not create private Events of the Heart storage.');
        }
        $name = bin2hex(random_bytes(16)) . '.' . $extension;
        $path = $this->directory . '/' . $name;
        try {
            $upload->moveTo($path);
            if ($extension === 'docx') {
                $zip = new \ZipArchive();
                if ($zip->open($path) !== true) {
                    throw new \DomainException('The uploaded DOCX document is invalid.');
                }
                $valid = $zip->locateName('[Content_Types].xml') !== false
                    && $zip->locateName('word/document.xml') !== false
                    && $zip->locateName('word/vbaProject.bin') === false;
                $zip->close();
                if (!$valid) {
                    throw new \DomainException('The uploaded DOCX document is invalid or contains macros.');
                }
            }
        } catch (\Throwable $error) {
            if (is_file($path) && !unlink($path)) {
                throw new \RuntimeException('Could not remove an invalid Events of the Heart upload.', 0, $error);
            }
            throw $error;
        }

        return ['original_name' => $originalName, 'stored_name' => $name];
    }

    public function path(string $name): string
    {
        if ($name === '' || basename($name) !== $name || str_contains($name, '\\') || str_contains($name, "\0")) {
            throw new NotFoundException('Document not found.');
        }
        foreach ([$this->directory, $this->legacyDirectory] as $directory) {
            $root = realpath($directory);
            $path = realpath($directory . '/' . $name);
            if ($root !== false && $path !== false && str_starts_with($path, $root . DIRECTORY_SEPARATOR) && is_file($path)) {
                return $path;
            }
        }
        throw new NotFoundException('Document not found.');
    }

    public function remove(string $name): void
    {
        if (!unlink($this->path($name))) {
            throw new \RuntimeException('Could not remove the Events of the Heart document.');
        }
    }
}
