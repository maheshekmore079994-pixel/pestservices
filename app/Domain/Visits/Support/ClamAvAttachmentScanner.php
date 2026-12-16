<?php

namespace App\Domain\Visits\Support;

use App\Domain\Visits\Contracts\AttachmentScanner;
use Symfony\Component\Process\Process;

/**
 * Runs the built-in heuristics and then hands the file to a local ClamAV
 * daemon (`clamdscan`). Enable with NATUREPEST_ATTACHMENT_SCANNER=clamav.
 * If the daemon cannot be reached the upload is refused: an unscanned file is
 * never silently accepted as evidence.
 */
class ClamAvAttachmentScanner implements AttachmentScanner
{
    public const ENGINE = 'clamav';

    public function __construct(private readonly HeuristicAttachmentScanner $heuristics) {}

    public function scan(string $path, string $sniffedMimeType): ScanResult
    {
        $first = $this->heuristics->scan($path, $sniffedMimeType);

        if (! $first->clean) {
            return $first;
        }

        $binary = (string) config('naturepest.attachments.clamav_binary', 'clamdscan');
        $process = new Process([$binary, '--no-summary', '--stdout', '--fdpass', $path]);
        $process->setTimeout((float) config('naturepest.attachments.scan_timeout_seconds', 30));
        $process->run();
        $output = trim($process->getOutput().PHP_EOL.$process->getErrorOutput());

        return match ($process->getExitCode()) {
            0 => ScanResult::clean(self::ENGINE.'+'.HeuristicAttachmentScanner::ENGINE),
            1 => ScanResult::flagged(self::ENGINE, ['Malware signature detected: '.mb_substr($output, 0, 500)]),
            default => ScanResult::flagged(self::ENGINE, ['Antivirus engine unavailable; upload refused: '.mb_substr($output, 0, 500)]),
        };
    }
}
