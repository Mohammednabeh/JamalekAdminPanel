<?php
/**
 * SyncLogger — every KB sync attempt is recorded (kb_sync_log).
 *
 * Direction is 'out' (panel -> KB) or 'in' (KB -> panel, absorption).
 * The log is the audit trail the periodic diff job (S5) reconciles against;
 * it is append-only like the audit log.
 */
declare(strict_types=1);

namespace Jamalek\Admin\Sync;

use PDO;

final class SyncLogger
{
    public static function log(
        PDO $pdo,
        string $direction,
        string $entity,
        string $entityId,
        string $action,
        string $status = 'ok',
        string $detail = '',
        string $createdBy = ''
    ): void {
        $stmt = $pdo->prepare(
            'INSERT INTO kb_sync_log (direction, entity, entity_id, action, status,'
            . ' detail, created_at, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([
            $direction, $entity, $entityId, $action, $status, $detail,
            (int) (microtime(true) * 1000), $createdBy,
        ]);
    }
}
