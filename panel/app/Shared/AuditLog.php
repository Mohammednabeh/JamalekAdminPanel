<?php
/**
 * AuditLog — the movement log (owner's rule, 2026-11-14).
 *
 * Every create / update / delete / void / print writes one row naming WHO
 * did it and WHEN; management can view the log of any single record from
 * any screen. The log is append-only: no update, no delete, ever.
 *
 * Columns (audit_log, migrated 1:1): actor_user_id, actor_name, action,
 * entity_type, entity_id (INTEGER in the legacy schema — the SDD decides
 * whether v2 keeps the integer id or moves to uuid), detail (JSON),
 * created_at (epoch ms).
 */
declare(strict_types=1);

namespace Jamalek\Admin\Shared;

use PDO;

final class AuditLog
{
    public static function record(
        PDO $pdo,
        ?int $actorUserId,
        string $actorName,
        string $action,
        string $entity,
        string $entityId,
        array $detail = []
    ): void {
        $stmt = $pdo->prepare(
            'INSERT INTO audit_log (actor_user_id, actor_name, action, entity_type, entity_id,'
            . ' detail, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([
            $actorUserId,
            $actorName,
            $action,
            $entity,
            $entityId,
            $detail === [] ? '' : json_encode($detail, JSON_UNESCAPED_UNICODE),
            (int) (microtime(true) * 1000),
        ]);
    }

    /** @return list<array<string, mixed>> newest first. */
    public static function forEntity(PDO $pdo, string $entityType, int $entityId, int $limit = 100): array
    {
        $stmt = $pdo->prepare(
            'SELECT * FROM audit_log WHERE entity_type = ? AND entity_id = ?'
            . ' ORDER BY created_at DESC, id DESC LIMIT ?');
        $stmt->execute([$entityType, $entityId, $limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
