<?php

namespace App\Services;

use Illuminate\Support\Str;

class SearchNormalizer
{
    public function normalize(string $value): string
    {
        $value = Str::ascii(Str::lower($value));
        $value = preg_replace('/[^a-z0-9]+/', ' ', $value) ?? '';

        return trim(preg_replace('/\s+/', ' ', $value) ?? '');
    }

    /** @param array<string, mixed> $fields */
    public function document(array $fields): string
    {
        $values = [];
        array_walk_recursive($fields, function (mixed $value) use (&$values): void {
            if (is_scalar($value)) {
                $values[] = (string) $value;
            }
        });

        return $this->normalize(implode(' ', $values));
    }
}
