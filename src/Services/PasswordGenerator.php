<?php

namespace MajidShafik\FilamentPasswordPolicy\Services;

class PasswordGenerator
{
    private const UPPER = 'ABCDEFGHJKLMNPQRSTUVWXYZ';

    private const LOWER = 'abcdefghijkmnopqrstuvwxyz';

    private const DIGITS = '23456789';

    private const SYMBOLS = '!@#$%^&*()-_=+[]{}?';

    /**
     * Generate a cryptographically secure random password.
     * Always includes uppercase, lowercase, digit, and symbol characters.
     */
    public function generate(int $length = 20, int $minLength = 8, int $maxBytes = 72): string
    {
        $safeMin = max(4, $minLength);
        $safeMax = max($safeMin, $maxBytes);
        $targetLength = min($safeMax, max($safeMin, $length));

        $all = self::UPPER.self::LOWER.self::DIGITS.self::SYMBOLS;

        $chars = [
            self::UPPER[random_int(0, strlen(self::UPPER) - 1)],
            self::LOWER[random_int(0, strlen(self::LOWER) - 1)],
            self::DIGITS[random_int(0, strlen(self::DIGITS) - 1)],
            self::SYMBOLS[random_int(0, strlen(self::SYMBOLS) - 1)],
        ];

        $allMaxIndex = strlen($all) - 1;

        while (count($chars) < $targetLength) {
            $chars[] = $all[random_int(0, $allMaxIndex)];
        }

        // Fisher-Yates shuffle via CSPRNG
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }
}
