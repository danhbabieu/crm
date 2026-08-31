<?php

namespace App\Services;

use InvalidArgumentException;

class PhoneNormalizer
{
    public function normalize(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($digits, '84')) {
            $digits = '0'.substr($digits, 2);
        }
        if (strlen($digits) === 9 && str_starts_with($digits, '9')) {
            $digits = '0'.$digits;
        }
        if (! preg_match('/^0\d{9,10}$/', $digits)) {
            throw new InvalidArgumentException('Số điện thoại không hợp lệ.');
        }

        return $digits;
    }
}
