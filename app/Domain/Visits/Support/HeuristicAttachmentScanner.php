<?php

namespace App\Domain\Visits\Support;

use App\Domain\Visits\Contracts\AttachmentScanner;

/**
 * Built-in content controls that run on every upload, before and independent
 * of any external antivirus engine:
 *
 * - the sniffed MIME type must be on the allowlist and the file's magic bytes
 *   must agree with it (no polyglots and no renamed executables);
 * - images must decode and stay within sane pixel dimensions (decompression
 *   bombs are rejected);
 * - PDFs may not carry JavaScript, launch actions, embedded files, or forms;
 * - active content markers (script tags, PHP tags, HTML documents, Office
 *   macros, archives) are rejected wherever they appear.
 */
class HeuristicAttachmentScanner implements AttachmentScanner
{
    public const ENGINE = 'naturepest-heuristic/1';

    /** @var array<string, list<string>> */
    private const MAGIC = [
        'image/jpeg' => ["\xFF\xD8\xFF"],
        'image/png' => ["\x89PNG\r\n\x1A\n"],
        'image/webp' => ['RIFF'],
        'application/pdf' => ['%PDF-'],
    ];

    /** @var list<string> */
    private const ACTIVE_CONTENT = ['<script', '<?php', '<!doctype html', '<html', 'vbaproject.bin', "MZ\x90", "PK\x03\x04"];

    /** @var list<string> */
    private const PDF_FORBIDDEN = ['/JavaScript', '/JS ', '/JS(', '/Launch', '/EmbeddedFile', '/OpenAction', '/AA ', '/AcroForm', '/RichMedia', '/XFA'];

    public function scan(string $path, string $sniffedMimeType): ScanResult
    {
        $findings = [];
        $allowed = config('naturepest.attachments.allowed_mime_types', array_keys(self::MAGIC));

        if (! in_array($sniffedMimeType, $allowed, true)) {
            return ScanResult::flagged(self::ENGINE, ["MIME type {$sniffedMimeType} is not accepted as visit evidence."]);
        }

        $head = (string) file_get_contents($path, false, null, 0, 64);
        $magic = self::MAGIC[$sniffedMimeType] ?? [];
        $matches = $magic === [] || array_any($magic, fn (string $prefix) => str_starts_with($head, $prefix));

        if (! $matches || ($sniffedMimeType === 'image/webp' && substr($head, 8, 4) !== 'WEBP')) {
            $findings[] = 'File signature does not match its detected type.';
        }

        $content = (string) file_get_contents($path);
        $lower = strtolower($content);

        foreach (self::ACTIVE_CONTENT as $marker) {
            $present = $marker === "MZ\x90" ? str_starts_with($content, $marker) : str_contains($lower, strtolower($marker));

            if ($present) {
                $findings[] = 'Active or executable content marker detected.';

                break;
            }
        }

        if ($sniffedMimeType === 'application/pdf') {
            foreach (self::PDF_FORBIDDEN as $token) {
                if (str_contains($content, $token)) {
                    $findings[] = "PDF contains forbidden feature {$token}.";
                }
            }
        }

        if (str_starts_with($sniffedMimeType, 'image/')) {
            $info = @getimagesize($path);

            if ($info === false) {
                $findings[] = 'Image could not be decoded.';
            } else {
                $maxPixels = (int) config('naturepest.attachments.max_image_pixels', 50_000_000);

                if ($maxPixels < $info[0] * $info[1] || $info[0] > 12_000 || $info[1] > 12_000) {
                    $findings[] = 'Image dimensions exceed the evidence limit.';
                }
            }
        }

        return $findings === []
            ? ScanResult::clean(self::ENGINE)
            : ScanResult::flagged(self::ENGINE, array_values(array_unique($findings)));
    }
}
