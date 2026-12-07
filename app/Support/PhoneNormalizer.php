<?php

namespace App\Support;

use InvalidArgumentException;

final class PhoneNormalizer
{
    /** Return a canonical E.164-style number or throw when the input is invalid. */
    public static function normalize(string $mobile): string
    {
        $cleaned = preg_replace('/[\s().-]+/u', '', trim($mobile));
        if (!is_string($cleaned)) {
            throw new InvalidArgumentException('The mobile number is invalid.');
        }

        if (preg_match('/^01[0-9]{9}$/', $cleaned)) {
            $cleaned = '+88' . $cleaned;
        } elseif (preg_match('/^8801[0-9]{9}$/', $cleaned)) {
            $cleaned = '+' . $cleaned;
        }

        if (!preg_match('/^\+[0-9]{8,15}$/', $cleaned)) {
            throw new InvalidArgumentException('Enter a valid mobile number with 8 to 15 digits.');
        }

        return $cleaned;
    }
}
