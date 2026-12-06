<?php
/**
 * Codes — daily-serial document codes, the owner's fixed rule (2026-11-16).
 *
 * Format: PREFIX + DDMMYYYY + '-' + 3-digit daily serial, e.g. P17122026-001
 * for payments. Prefixes per type: P payment, B booking, S session,
 * M membership, K package. The serial counts today's rows of the same type
 * (count + 1); uniqueness is enforced by the UNIQUE code column, and a
 * collision retries once with a fresh count — codes are never reused after
 * a void (the voided original keeps its code; the reversal gets its own).
 *
 * Dates use the Africa/Cairo timezone (the business timezone).
 */
declare(strict_types=1);

namespace Jamalek\Admin\Shared;

use PDO;

final class Codes
{
    public const PREFIXES = [
        'payment' => 'P',
        'booking' => 'B',
        'session' => 'S',
        'membership' => 'M',
        'package' => 'K',
    ];

    public static function today(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('Africa/Cairo')))->format('dmY');
    }

    /**
     * Generate the next code for $type in $table/$column, counting today's rows.
     * The caller inserts immediately; on a unique-key collision it retries once.
     */
    public static function next(PDO $pdo, string $type, string $table, string $column): string
    {
        $prefix = self::PREFIXES[$type] ?? throw new \InvalidArgumentException("Unknown code type: {$type}");
        $day = self::today();
        $like = $prefix . $day . '-%';
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM `{$table}` WHERE `{$column}` LIKE ?");
        $stmt->execute([$like]);
        $count = (int) $stmt->fetchColumn();
        return sprintf('%s%s-%03d', $prefix, $day, $count + 1);
    }

    /** Parse a code back into [prefix, date DDMMYYYY, serial] or null. */
    public static function parse(string $code): ?array
    {
        if (!preg_match('/^([A-Z])(\d{8})-(\d{3})$/', $code, $m)) {
            return null;
        }
        return ['prefix' => $m[1], 'date' => $m[2], 'serial' => (int) $m[3]];
    }
}
