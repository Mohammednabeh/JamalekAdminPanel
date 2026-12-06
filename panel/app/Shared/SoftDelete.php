<?php
/**
 * SoftDelete — no physical deletion anywhere (owner's rule, 2026-11-14).
 *
 * Non-financial delete only MARKS a row deleted (deleted_at/by/auth/reason),
 * hides it from normal lists, and shows it in a management-only "Deleted"
 * view on every screen, with restore. Financial delete writes a linked
 * REVERSING movement (same amount, opposite sign); the original stays,
 * marked voided, and the pair is hidden from normal statements.
 *
 * These helpers are the only way modules mark rows deleted; nobody writes
 * the deleted_* columns by hand.
 */
declare(strict_types=1);

namespace Jamalek\Admin\Shared;

use PDO;

final class SoftDelete
{
    /**
     * Mark a row deleted. $auth* name the authorizing admin when the actor
     * is not an admin (non-admin delete needs an admin username+password
     * popup — the controller enforces that and passes the admin here).
     */
    public static function markDeleted(
        PDO $pdo,
        string $table,
        int $id,
        string $byUsername,
        string $byRole,
        string $authUsername,
        string $authRole,
        string $reason = ''
    ): void {
        $stmt = $pdo->prepare(
            "UPDATE `{$table}` SET deleted_at = ?, deleted_by_username = ?,"
            . ' deleted_by_role = ?, deleted_auth_username = ?, deleted_auth_role = ?,'
            . ' deleted_reason = ? WHERE id = ? AND deleted_at IS NULL');
        $stmt->execute([
            (int) (microtime(true) * 1000),
            $byUsername, $byRole, $authUsername, $authRole, $reason, $id,
        ]);
        if ($stmt->rowCount() === 0) {
            throw new \RuntimeException("Row {$id} in {$table} not found or already deleted.");
        }
    }

    /** Restore a soft-deleted row (management only; the restore is audited). */
    public static function restore(PDO $pdo, string $table, int $id): void
    {
        $stmt = $pdo->prepare(
            "UPDATE `{$table}` SET deleted_at = NULL, deleted_by = '',"
            . ' deleted_by_username = ?, deleted_by_role = ?, deleted_auth = ?,'
            . ' deleted_auth_username = ?, deleted_auth_role = ?, deleted_reason = ?'
            . ' WHERE id = ? AND deleted_at IS NOT NULL');
        $stmt->execute(['', '', '', '', '', '', $id]);
        if ($stmt->rowCount() === 0) {
            throw new \RuntimeException("Row {$id} in {$table} not found or not deleted.");
        }
    }

    /** The WHERE fragment normal lists use (soft-deleted rows excluded). */
    public static function visibleWhere(string $alias = ''): string
    {
        $prefix = $alias !== '' ? $alias . '.' : '';
        return $prefix . 'deleted_at IS NULL';
    }
}
