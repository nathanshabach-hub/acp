<?php
declare(strict_types=1);

namespace App\Deployment;

use Cake\Http\Exception\ServiceUnavailableException;
use Cake\Log\Log;

final class StageProgramDemo
{
    public static function url(string $basePath, string $webroot): string
    {
        $directory = rtrim($webroot, '/\\') . '/stage-program/';
        $marker = $directory . 'demo-build.txt';
        if (!is_file($directory . 'index.html') || !is_file($marker)
            || trim((string)file_get_contents($marker)) !== 'ACP_STAGE_PROGRAM_DEMO_V1') {
            Log::warning('The isolated Stage Program demo build is missing or invalid.');
            throw new ServiceUnavailableException('The Stage Program demo is not installed.');
        }

        return rtrim($basePath, '/') . '/stage-program/index.html';
    }
}
