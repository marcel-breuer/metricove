<?php

namespace App\Services\Utilities;

/** Small string arithmetic for tariff totals; avoids binary floating point for money. */
final class UtilityDecimalMath
{
    public static function moneyProduct(string $quantity, string $unitPrice): string
    {
        $left = self::digits($quantity);
        $right = self::digits($unitPrice);
        $product = self::multiply($left['digits'], $right['digits']);
        $scale = $left['scale'] + $right['scale'];
        $moneyDigits = self::roundedDigits($product, $scale, 2);
        $moneyDigits = str_pad($moneyDigits, 3, '0', STR_PAD_LEFT);

        return (ltrim(substr($moneyDigits, 0, -2), '0') ?: '0').'.'.substr($moneyDigits, -2);
    }

    /** @param list<string> $amounts */
    public static function sumMoney(array $amounts): string
    {
        $cents = '0';
        foreach ($amounts as $amount) {
            $digits = str_replace('.', '', $amount);
            $cents = self::add($cents, ltrim($digits, '0') ?: '0');
        }
        $cents = str_pad($cents, 3, '0', STR_PAD_LEFT);

        return (ltrim(substr($cents, 0, -2), '0') ?: '0').'.'.substr($cents, -2);
    }

    public static function differenceMoney(string $left, string $right): string
    {
        $a = ltrim(str_replace('.', '', $left), '0') ?: '0';
        $b = ltrim(str_replace('.', '', $right), '0') ?: '0';
        $comparison = strlen($a) <=> strlen($b);
        if ($comparison === 0) {
            $comparison = strcmp($a, $b) <=> 0;
        }
        $negative = $comparison < 0;
        $larger = strrev($negative ? $b : $a);
        $smaller = strrev($negative ? $a : $b);
        $result = '';
        $borrow = 0;
        for ($i = 0; $i < strlen($larger); $i++) {
            $digit = (int) $larger[$i] - (int) ($smaller[$i] ?? '0') - $borrow;
            $borrow = $digit < 0 ? 1 : 0;
            $result .= (string) ($digit < 0 ? $digit + 10 : $digit);
        }
        $digits = str_pad(ltrim(strrev($result), '0') ?: '0', 3, '0', STR_PAD_LEFT);

        return ($negative && $digits !== '000' ? '-' : '').(ltrim(substr($digits, 0, -2), '0') ?: '0').'.'.substr($digits, -2);
    }

    public static function annualizedMoney(string $amount, int $numerator, int $denominator): string
    {
        $cents = ltrim(str_replace('.', '', $amount), '0') ?: '0';
        $product = self::multiply($cents, (string) $numerator);
        $quotient = self::divide($product, $denominator);
        $remainder = (int) substr($quotient['remainder'], -9);
        if ($remainder * 2 >= $denominator) {
            $quotient['digits'] = self::add($quotient['digits'], '1');
        }
        $digits = str_pad($quotient['digits'], 3, '0', STR_PAD_LEFT);

        return (ltrim(substr($digits, 0, -2), '0') ?: '0').'.'.substr($digits, -2);
    }

    /** @param list<string> $values */
    public static function sumQuantity(array $values): string
    {
        $sum = '0';
        foreach ($values as $value) {
            $parts = self::digits($value);
            $digits = $parts['digits'].str_repeat('0', max(0, 6 - $parts['scale']));
            $sum = self::add($sum, $digits);
        }
        $sum = str_pad($sum, 7, '0', STR_PAD_LEFT);

        return (ltrim(substr($sum, 0, -6), '0') ?: '0').'.'.substr($sum, -6);
    }

    /** @return array{digits: string, scale: int} */
    private static function digits(string $value): array
    {
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');

        return ['digits' => ltrim($whole.$fraction, '0') ?: '0', 'scale' => strlen($fraction)];
    }

    private static function multiply(string $left, string $right): string
    {
        $result = array_fill(0, strlen($left) + strlen($right), 0);
        for ($i = strlen($left) - 1; $i >= 0; $i--) {
            for ($j = strlen($right) - 1; $j >= 0; $j--) {
                $position = $i + $j + 1;
                $value = ((int) $left[$i] * (int) $right[$j]) + $result[$position];
                $result[$position] = $value % 10;
                $result[$position - 1] += intdiv($value, 10);
            }
        }

        return ltrim(implode('', $result), '0') ?: '0';
    }

    private static function roundedDigits(string $digits, int $scale, int $targetScale): string
    {
        $digits = str_pad($digits, $scale + 1, '0', STR_PAD_LEFT);
        $cut = strlen($digits) - $scale + $targetScale;
        $kept = substr($digits, 0, $cut);
        if ($cut < strlen($digits) && (int) $digits[$cut] >= 5) {
            $kept = self::add($kept, '1');
        }

        return $kept;
    }

    private static function add(string $left, string $right): string
    {
        $left = strrev($left);
        $right = strrev($right);
        $sum = '';
        $carry = 0;
        for ($i = 0, $length = max(strlen($left), strlen($right)); $i < $length; $i++) {
            $value = (int) ($left[$i] ?? '0') + (int) ($right[$i] ?? '0') + $carry;
            $sum .= (string) ($value % 10);
            $carry = intdiv($value, 10);
        }
        if ($carry) {
            $sum .= (string) $carry;
        }

        return strrev($sum);
    }

    /** @return array{digits: string, remainder: string} */
    private static function divide(string $digits, int $divisor): array
    {
        $quotient = '';
        $remainder = 0;
        foreach (str_split($digits) as $digit) {
            $value = $remainder * 10 + (int) $digit;
            $quotient .= (string) intdiv($value, $divisor);
            $remainder = $value % $divisor;
        }

        return ['digits' => ltrim($quotient, '0') ?: '0', 'remainder' => (string) $remainder];
    }
}
