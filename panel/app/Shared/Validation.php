<?php
/**
 * Validation — input validation helpers shared by every module.
 *
 * Rule: validate at the edge (controller), never in SQL. Every helper
 * returns a clean value or throws InvalidArgumentException with a
 * human-readable message; the controller turns that into a 422 envelope.
 */
declare(strict_types=1);

namespace Jamalek\Admin\Shared;

final class Validation
{
    public static function requiredString(mixed $value, string $field, int $maxLen = 255): string
    {
        if (!is_string($value)) {
            throw new \InvalidArgumentException("{$field} must be a string.");
        }
        $value = trim($value);
        if ($value === '') {
            throw new \InvalidArgumentException("{$field} is required.");
        }
        if (mb_strlen($value) > $maxLen) {
            throw new \InvalidArgumentException("{$field} is too long (max {$maxLen}).");
        }
        return $value;
    }

    public static function optionalString(mixed $value, string $field, int $maxLen = 255): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        return self::requiredString($value, $field, $maxLen);
    }

    public static function int(mixed $value, string $field, ?int $min = null, ?int $max = null): int
    {
        if (!is_numeric($value) || (int) $value != $value) {
            throw new \InvalidArgumentException("{$field} must be an integer.");
        }
        $value = (int) $value;
        if ($min !== null && $value < $min) {
            throw new \InvalidArgumentException("{$field} must be >= {$min}.");
        }
        if ($max !== null && $value > $max) {
            throw new \InvalidArgumentException("{$field} must be <= {$max}.");
        }
        return $value;
    }

    /** Money: decimal with at most 2 fraction digits, >= 0 unless $allowNegative. */
    public static function money(mixed $value, string $field, bool $allowNegative = false): float
    {
        if (!is_numeric($value)) {
            throw new \InvalidArgumentException("{$field} must be a number.");
        }
        $value = round((float) $value, 2);
        if (!$allowNegative && $value < 0) {
            throw new \InvalidArgumentException("{$field} must not be negative.");
        }
        return $value;
    }

    /** Egyptian mobile: 11 digits starting with 01. Kept permissive on purpose. */
    public static function phone(mixed $value, string $field): string
    {
        $value = self::requiredString($value, $field, 32);
        $digits = preg_replace('/[^0-9]/', '', $value) ?? '';
        if (!preg_match('/^01[0-9]{9}$/', $digits)) {
            throw new \InvalidArgumentException("{$field} must be an 11-digit mobile starting with 01.");
        }
        return $digits;
    }

    /** Strict YYYY-MM-DD date. */
    public static function date(mixed $value, string $field): string
    {
        $value = self::requiredString($value, $field, 10);
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $value);
        if ($dt === false || $dt->format('Y-m-d') !== $value) {
            throw new \InvalidArgumentException("{$field} must be a date like 2026-12-06.");
        }
        return $value;
    }

    /** Enum guard: value must be one of $allowed. */
    public static function oneOf(mixed $value, string $field, array $allowed): string
    {
        if (!is_string($value) || !in_array($value, $allowed, true)) {
            throw new \InvalidArgumentException(
                "{$field} must be one of: " . implode(', ', $allowed) . '.');
        }
        return $value;
    }
}
