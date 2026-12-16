<?php

namespace App\Domain\Visits\Support;

final readonly class ScanResult
{
    /** @param list<string> $findings */
    public function __construct(
        public string $engine,
        public bool $clean,
        public array $findings = [],
    ) {}

    /** @param list<string> $findings */
    public static function clean(string $engine, array $findings = []): self
    {
        return new self($engine, true, $findings);
    }

    /** @param list<string> $findings */
    public static function flagged(string $engine, array $findings): self
    {
        return new self($engine, false, $findings);
    }
}
