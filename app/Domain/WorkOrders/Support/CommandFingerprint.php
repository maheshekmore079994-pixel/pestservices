<?php

namespace App\Domain\WorkOrders\Support;

final class CommandFingerprint
{
    /** @param array<string, mixed> $data */
    public static function make(array $data): string
    {
        return hash('sha256', json_encode(self::sort($data), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    private static function sort(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(self::sort(...), $value);
        }

        ksort($value);

        return array_map(self::sort(...), $value);
    }
}
