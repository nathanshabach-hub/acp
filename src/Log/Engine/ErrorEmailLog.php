<?php
declare(strict_types=1);

namespace App\Log\Engine;

use Cake\Log\Engine\BaseLog;
use Cake\Mailer\Mailer;
use App\Utility\PortalErrorLogs;
use Stringable;
use Throwable;

final class ErrorEmailLog extends BaseLog
{
    private const MIN_EMAIL_INTERVAL = 300;

    protected array $_defaultConfig = [
        'enabled' => false,
        'to' => null,
        'from' => null,
        'levels' => ['error', 'critical', 'alert', 'emergency'],
        'scopes' => [],
    ];

    public function log($level, Stringable|string $message, array $context = []): void
    {
        static $busy = false;
        if ($busy || $this->getConfig('enabled') !== true) {
            return;
        }
        $to = $this->getConfig('to');
        if (!is_string($to) || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }
        $from = $this->getConfig('from');
        if (!is_string($from) || filter_var($from, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }
        $busy = true;
        try {
            if (!$this->reserveDelivery()) {
                return;
            }

            $environment = (string)$this->getConfig('environment', 'local');
            $url = (string)$this->getConfig('baseUrl', ($_SERVER['HTTP_HOST'] ?? 'unknown-host'));
            $text = $this->interpolate($message, $context);
            $header = date('Y-m-d H:i:s') . ' ' . strtolower((string)$level) . ': ' . $text;
            $parser = new PortalErrorLogs();
            $priority = $parser->priority($header);
            $classification = $parser->classify($header);
            $contextJson = $context ? json_encode($context, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : '{}';
            $mailer = new Mailer('default');
            $mailer->setFrom([$from => 'ACP Error Log'])
                ->setTo($to)
                ->setSubject(sprintf('[ACP %s] %s log', strtoupper($environment), strtoupper((string)$level)))
                ->setEmailFormat('html')
                ->deliver(
                    $this->buildHtmlBody($environment, $url, (string)$level, $header, $priority, $classification, $contextJson)
                );
        } catch (Throwable $error) {
            error_log('Error email log delivery failed: ' . $error->getMessage());
        } finally {
            $busy = false;
        }
    }

    private function reserveDelivery(): bool
    {
        $handle = @fopen(LOGS . 'error-email-throttle.lock', 'c+');
        if ($handle === false) {
            throw new \RuntimeException('Could not open the error email throttle file.');
        }

        try {
            if (!flock($handle, LOCK_EX | LOCK_NB, $wouldBlock)) {
                if ($wouldBlock) {
                    return false;
                }

                throw new \RuntimeException('Could not lock the error email throttle file.');
            }

            $lastDelivery = stream_get_contents($handle);
            if ($lastDelivery === false) {
                throw new \RuntimeException('Could not read the error email throttle file.');
            }
            $now = time();
            if ($now - (int)$lastDelivery < self::MIN_EMAIL_INTERVAL) {
                return false;
            }

            // Record the attempt before sending so SMTP failures are throttled too.
            $timestamp = (string)$now;
            if (!rewind($handle) || !ftruncate($handle, 0)
                || fwrite($handle, $timestamp) !== strlen($timestamp) || !fflush($handle)
            ) {
                throw new \RuntimeException('Could not update the error email throttle file.');
            }

            return true;
        } finally {
            fclose($handle);
        }
    }

    private function buildHtmlBody(
        string $environment,
        string $url,
        string $level,
        string $header,
        string $priority,
        array $classification,
        string $contextJson,
    ): string {
        $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $columns = ['minor' => ['title' => 'Minor', 'accent' => '#8bc34a'],
            'major' => ['title' => 'Major', 'accent' => '#ff9800'],
            'extreme' => ['title' => 'Extreme', 'accent' => '#c62828']];
        $badgeColor = match ($classification['style'] ?? 'warning') {
            'info' => '#8bc34a',
            'default' => '#90a4ae',
            default => '#ff9800',
        };
        $html = '<!doctype html><html><body style="font-family:Arial,sans-serif;background:#f5f7fb;padding:16px;">';
        $html .= '<h2 style="margin:0 0 12px 0;">ACP ' . $escape(strtoupper($environment)) . ' error notification</h2>';
        $html .= '<p style="margin:0 0 16px 0;color:#455a64;">URL: ' . $escape($url) . ' &nbsp;|&nbsp; Level: ' . $escape($level) . '</p>';
        $html .= '<table width="100%" cellpadding="0" cellspacing="10" style="table-layout:fixed;"><tr>';
        foreach ($columns as $key => $column) {
            $html .= '<td valign="top" style="background:#fff;border-top:4px solid ' . $column['accent'] . ';padding:12px;border-radius:4px;">';
            $html .= '<h3 style="margin:0 0 10px 0;">' . $column['title'] . ' ' . ($priority === $key ? '1' : '0') . '</h3>';
            if ($priority === $key) {
                $html .= '<div style="display:inline-block;background:' . $badgeColor . ';color:#fff;font-size:12px;padding:4px 8px;border-radius:3px;">'
                    . $escape((string)($classification['label'] ?? 'Manual investigation required')) . '</div>';
                $html .= '<pre style="white-space:pre-wrap;background:#f7f9fc;border:1px solid #dfe5ec;padding:10px;border-radius:4px;margin:10px 0 8px 0;">'
                    . $escape($header) . '</pre>';
                $html .= '<p style="margin:0 0 8px 0;color:#37474f;">' . $escape((string)($classification['guidance'] ?? 'Review required.')) . '</p>';
                $html .= '<details><summary style="cursor:pointer;">Show matching log lines / stack trace</summary><pre style="white-space:pre-wrap;background:#f7f9fc;border:1px solid #dfe5ec;padding:10px;border-radius:4px;margin-top:8px;">'
                    . $escape($contextJson) . '</pre></details>';
            } else {
                $html .= '<p style="margin:8px 0 0 0;color:#546e7a;">No matching ' . $escape(strtolower($column['title'])) . ' events in this email.</p>';
            }
            $html .= '</td>';
        }
        $html .= '</tr></table></body></html>';

        return $html;
    }
}

