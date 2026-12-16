<?php

namespace App\Domain\Visits\Contracts;

use App\Domain\Visits\Support\ScanResult;

/**
 * Content inspection for uploaded evidence. Implementations must be
 * deterministic for the same bytes and must never trust the client-declared
 * MIME type or extension.
 */
interface AttachmentScanner
{
    public function scan(string $path, string $sniffedMimeType): ScanResult;
}
