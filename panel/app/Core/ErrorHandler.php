<?php
/**
 * ErrorHandler — one JSON error envelope for the whole API.
 *
 * Shape (see docs/API-CONTRACT-DRAFT.md):
 *   {"ok": false, "error": {"code": "VALIDATION", "message": "...", "details": {...}}}
 * Production never leaks stack traces or SQL; the full message goes to the
 * server error log only.
 */
declare(strict_types=1);

namespace Jamalek\Admin\Core;

final class ErrorHandler
{
    public static function register(): void
    {
        set_exception_handler(static function (\Throwable $e): void {
            error_log('[JAP] ' . $e->getMessage());
            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode([
                'ok' => false,
                'error' => ['code' => 'INTERNAL', 'message' => 'Internal error.'],
            ], JSON_UNESCAPED_UNICODE);
        });
    }

    /** Emit a 4xx/5xx JSON error envelope and stop. */
    public static function fail(int $httpStatus, string $code, string $message, array $details = []): never
    {
        http_response_code($httpStatus);
        header('Content-Type: application/json; charset=utf-8');
        $error = ['code' => $code, 'message' => $message];
        if ($details !== []) {
            $error['details'] = $details;
        }
        echo json_encode(['ok' => false, 'error' => $error], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** Emit a success envelope: {"ok": true, "data": ...}. */
    public static function ok(mixed $data, int $httpStatus = 200): never
    {
        http_response_code($httpStatus);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
