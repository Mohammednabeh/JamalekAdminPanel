<?php
/**
 * KbClient — the panel side of the KB write endpoint (S5 builds the calls).
 *
 * The panel NEVER writes the KB JSON directly and NEVER uses FTP/file-push:
 * it POSTs a JSON delta to the endpoint on the host (kb/api.php),
 * which validates, writes atomically, regenerates KnowledgeSources MD/DOCX
 * and logs the change.
 *
 * Auth (SDD §4.3.2 / §5.4.1 — Bearer, decided by Muhamed; N1 fix
 * 2026-12-06): one standard header, no custom headers (DC-06):
 *   Authorization: Bearer <kb_secret>
 * The secret comes from panel config (kb_secret). No HMAC, no timestamp
 * header, no signature. A 401 from the endpoint is never retried
 * (the secret needs rotation — §5.3.4).
 *
 * S0 scope: the transport only. Payload construction lives in KbMapper.
 */
declare(strict_types=1);

namespace Jamalek\Admin\Sync;

final class KbClient
{
    public function __construct(
        private readonly string $endpointUrl,
        private readonly string $secret,
    ) {
    }

    /**
     * POST a delta to the KB endpoint. Returns the decoded JSON response.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function post(array $payload): array
    {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
        if ($body === false) {
            throw new \RuntimeException('KB payload is not JSON-encodable.');
        }
        $ch = curl_init($this->endpointUrl);
        if ($ch === false) {
            throw new \RuntimeException('cURL is not available.');
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                self::bearerHeader($this->secret),
            ],
            CURLOPT_RETURNTRANSFER => true,
            // SDD §4.1: sync requests get a 60-second timeout.
            CURLOPT_TIMEOUT => 60,
        ]);
        $raw = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            throw new \RuntimeException('KB endpoint unreachable: ' . $curlError);
        }
        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            throw new \RuntimeException("KB endpoint returned non-JSON (HTTP {$httpCode}).");
        }
        if ($httpCode >= 400 || ($decoded['ok'] ?? false) !== true) {
            $code = $decoded['error']['code'] ?? 'UNKNOWN';
            $msg = $decoded['error']['message'] ?? "KB endpoint error (HTTP {$httpCode}).";
            throw new \RuntimeException("KB sync failed [{$code}]: " . $msg);
        }
        return $decoded;
    }

    /** Build the Bearer auth header (exposed for tests). */
    public static function bearerHeader(string $secret): string
    {
        return 'Authorization: Bearer ' . $secret;
    }
}
