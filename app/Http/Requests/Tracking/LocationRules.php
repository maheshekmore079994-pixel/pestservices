<?php

namespace App\Http\Requests\Tracking;

/** Validation rules shared by every request that may carry a device position. */
final class LocationRules
{
    /** @return array<string, array<int, string>> */
    public static function optional(string $prefix = 'location'): array
    {
        return [
            $prefix => ['nullable', 'array'],
            "{$prefix}.latitude" => ['required_with:'.$prefix, 'numeric', 'between:-90,90'],
            "{$prefix}.longitude" => ['required_with:'.$prefix, 'numeric', 'between:-180,180'],
            "{$prefix}.accuracy_m" => ['nullable', 'numeric', 'min:0'],
            "{$prefix}.speed_mps" => ['nullable', 'numeric', 'min:0'],
            "{$prefix}.captured_at" => ['nullable', 'date'],
        ];
    }
}
