<?php
/**
 * KB write endpoint — the ONLY writer of the KB JSON in v2.
 *
 * Replaces the removed admin dashboard (dashboard.php / admin.php /
 * users.php / logout.php are gone; there is no login surface here).
 *
 * Auth (SDD §4.3.2 / §5.4.1 — Bearer, decided by Muhamed; N1 fix
 * 2026-12-06): a single standard header, no custom headers (DC-06 —
 * custom headers risk Cloudflare 403s):
 *   Authorization: Bearer <kb_secret>
 * Compared with hash_equals. No session, no password, no FTP, no HMAC.
 * Missing or wrong token → 401 KB_UNAUTHORIZED, and the attempt is
 * logged (IP + time + first 8 chars of the presented token, §5.4.1).
 *
 * Accepted payloads (JSON):
 *   {"action": "replace", "data": {<full KB JSON>}}  — whole-file write.
 *   {"action": "upsert_service", "service": {<one KB service>}}
 *     — insert or replace one service by id (the S5 immediate-write path).
 *
 * Response (SDD §5.4.3, literal):
 *   200 {"ok":true,"applied":<n>,"backup":"<name>","generated":{...}}
 *   "applied" = services written (replace) or 1 (upsert_service).
 *   "backup"  = basename of the pre-write backup ("" when no file existed).
 * Errors follow the §4.2 envelope shape:
 *   {"ok":false,"error":{"code":...,"message":...,"request_id":...}}
 * with codes from §4.4 (BAD_REQUEST / KB_UNAUTHORIZED /
 * PAYLOAD_TOO_LARGE / VALIDATION_FAILED / INTERNAL) plus the three
 * endpoint-specific codes METHOD_NOT_ALLOWED (405), NOT_CONFIGURED
 * (500) and IDEMPOTENCY_KEY_REQUIRED (422, S5) — all in §4.4.
 *
 * Guarantees:
 * - Body size limit (config max_write_bytes, 2 MB like the legacy api.php).
 * - JSON must decode and carry the required top-level shape.
 * - The previous JSON is backed up first (data/backups/, uniquely named
 *   per write, last N kept).
 * - The write is atomic: temp file + rename (same pattern as the legacy
 *   save_json_atomically()).
 * - Every accepted write (and every failed auth attempt) is appended to
 *   data/sync_changes.log (SDD §5.1 / §5.4.3 step 6 — the unified log
 *   name; the old kb-write-log.jsonl is gone).
 * - KnowledgeSources MD/DOCX regeneration runs after every write in S5;
 *   this endpoint records the regeneration as a pending step (see
 *   regenerateKnowledgeSources()) so the gap is explicit, not silent.
 *
 * Declared gaps (SDD §5.4.4 / §5.4.5 — S5 work, NOT implemented here):
 * - No Idempotency-Key handling, no sync_keys.json.
 * - No multipart image upload (§5.4.6) — JSON only.
 * - No rate limiting (§5.4.1: 30 req/min/IP → 429).
 * - No public GET read (§5.4.7): any non-POST → 405.
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

$requestId = 'req_' . bin2hex(random_bytes(8));

function kbFail(int $http, string $code, string $message, array $details = []): never
{
    global $requestId;
    http_response_code($http);
    $error = ['code' => $code, 'message' => $message, 'request_id' => $requestId];
    if ($details !== []) {
        $error['details'] = $details;
    }
    echo json_encode(['ok' => false, 'error' => $error], JSON_UNESCAPED_UNICODE);
    exit;
}

$configFile = __DIR__ . '/config.php';
$config = is_file($configFile)
    ? require $configFile
    : require __DIR__ . '/config.example.php';

$jsonPath = (string) ($config['json_path'] ?? __DIR__ . '/data/knowledge.json');
$secret = (string) ($config['kb_secret'] ?? '');
$maxBytes = (int) ($config['max_write_bytes'] ?? 2 * 1024 * 1024);
$keepBackups = (int) ($config['backups_to_keep'] ?? 10);
$logPath = dirname($jsonPath) . '/sync_changes.log';

function kbLog(string $logPath, array $entry): void
{
    $dir = dirname($logPath);
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $entry['at'] = date('c');
    file_put_contents($logPath, json_encode($entry, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    kbFail(405, 'METHOD_NOT_ALLOWED', 'POST only.');
}
if ($secret === '' || str_starts_with($secret, 'CHANGEME')) {
    kbFail(500, 'NOT_CONFIGURED', 'KB secret is not configured.');
}
$raw = (string) file_get_contents('php://input');
if (strlen($raw) > $maxBytes) {
    kbFail(413, 'PAYLOAD_TOO_LARGE', 'Body exceeds the size limit.');
}
// Bearer auth (SDD §4.3.2 / §5.4.1): one standard header only.
// Under Apache + PHP-FPM/CGI the header may not reach $_SERVER, so
// fall back to apache_request_headers() (and see kb/.htaccess, which
// also passes it through as HTTP_AUTHORIZATION).
$authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if ($authHeader === '' && function_exists('apache_request_headers')) {
    foreach (apache_request_headers() as $name => $value) {
        if (strcasecmp((string) $name, 'Authorization') === 0) {
            $authHeader = (string) $value;
            break;
        }
    }
}
$token = '';
if (is_string($authHeader) && str_starts_with($authHeader, 'Bearer ')) {
    $token = substr($authHeader, 7);
}
if ($token === '' || !hash_equals($secret, $token)) {
    kbLog($logPath, [
        'action' => 'auth_failed',
        'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
        'token_prefix' => substr($token, 0, 8),
        'result' => 'unauthorized',
    ]);
    kbFail(401, 'KB_UNAUTHORIZED', 'Missing or invalid KB token.');
}
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    // §4.4 governs: malformed JSON → 400 BAD_REQUEST. (§5.4.3 step 1
    // says 422 for "corrupt" input; that 422 is applied below to
    // content validation — duplicate ids / bad price.amount.)
    kbFail(400, 'BAD_REQUEST', 'Body is not valid JSON.');
}
$action = $payload['action'] ?? 'replace';

$current = [];
if (is_file($jsonPath)) {
    $decoded = json_decode((string) file_get_contents($jsonPath), true);
    if (is_array($decoded)) {
        $current = $decoded;
    }
}

if ($action === 'upsert_service') {
    $service = $payload['service'] ?? null;
    if (!is_array($service) || empty($service['id']) || empty($service['name'])) {
        kbFail(400, 'BAD_REQUEST', 'service.id and service.name are required.');
    }
    $services = $current['services'] ?? [];
    $found = false;
    foreach ($services as $i => $s) {
        if ((string) ($s['id'] ?? '') === (string) $service['id']) {
            $services[$i] = $service;
            $found = true;
            break;
        }
    }
    if (!$found) {
        $services[] = $service;
    }
    $current['services'] = $services;
    $newData = $current;
    $applied = 1;
} elseif ($action === 'replace') {
    $newData = $payload['data'] ?? null;
    if (!is_array($newData) || !isset($newData['services']) || !is_array($newData['services'])) {
        kbFail(400, 'BAD_REQUEST', 'data.services (array) is required for a full replace.');
    }
    $applied = count($newData['services']);
} else {
    kbFail(400, 'BAD_REQUEST', 'Unknown action: ' . (string) $action);
}

// Content validation (§5.4.3 step 1 + §5.3.3 step 6): no duplicate
// service ids; price.amount numeric or absent. Failure → 422
// VALIDATION_FAILED (§4.4) and the live file is untouched.
$problems = validateKbStructure($newData);
if ($problems !== []) {
    kbFail(422, 'VALIDATION_FAILED', 'KB structure is invalid.', $problems);
}

// Backup the previous file first (last N kept).
$backupName = '';
$backupDir = dirname($jsonPath) . '/backups';
if (is_file($jsonPath)) {
    if (!is_dir($backupDir)) {
        mkdir($backupDir, 0755, true);
    }
    // Unique per write: second stamp + microseconds + random suffix, so two
    // writes inside the same second never overwrite each other's backup
    // (R10 — the old Ymd-His name collided within one second).
    // Fixed-width fields keep lexicographic order == chronological order,
    // so the last-N retention below still drops the oldest first.
    $now = microtime(true);
    $stamp = date('Ymd-His', (int) $now)
        . '-' . sprintf('%06d', (int) (($now - floor($now)) * 1000000))
        . '-' . bin2hex(random_bytes(3));
    $backupName = 'knowledge-' . $stamp . '.json';
    copy($jsonPath, $backupDir . '/' . $backupName);
    $backups = glob($backupDir . '/knowledge-*.json') ?: [];
    rsort($backups);
    foreach (array_slice($backups, $keepBackups) as $old) {
        unlink($old);
    }
}

// Atomic write: temp file + rename.
$dir = dirname($jsonPath);
if (!is_dir($dir)) {
    mkdir($dir, 0755, true);
}
$encoded = json_encode($newData, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
if ($encoded === false) {
    kbFail(500, 'INTERNAL', 'Could not encode the KB JSON.');
}
$tmp = $dir . '/.knowledge.json.tmp.' . bin2hex(random_bytes(6));
file_put_contents($tmp, $encoded);
rename($tmp, $jsonPath);
chmod($jsonPath, 0644);

// Log the write (append-only JSONL, SDD §5.4.3 step 6).
kbLog($logPath, [
    'action' => $action,
    'services' => count($newData['services'] ?? []),
    'backup' => $backupName,
    'result' => 'ok',
    'source' => 'panel-endpoint',
]);

regenerateKnowledgeSources($newData, $config, $logPath);

// Success shape, literal per SDD §5.4.3.
echo json_encode(['ok' => true, 'applied' => $applied, 'backup' => $backupName, 'generated' => [
    'warning' => 'pending_s5 — MD/DOCX regeneration is an S5 task (SDD §5.4.4).',
]], JSON_UNESCAPED_UNICODE);

/**
 * Validate the merged KB structure before any write.
 * Returns a field => reason map (empty = valid).
 */
function validateKbStructure(array $data): array
{
    $problems = [];
    $ids = [];
    foreach ($data['services'] ?? [] as $i => $service) {
        if (!is_array($service)) {
            $problems["services[$i]"] = 'service must be an object';
            continue;
        }
        $id = (string) ($service['id'] ?? '');
        if ($id === '') {
            $problems["services[$i].id"] = 'required';
        } elseif (isset($ids[$id])) {
            $problems["services[$i].id"] = "duplicate id '$id'";
        } else {
            $ids[$id] = true;
        }
        if (isset($service['price']) && is_array($service['price'])
            && array_key_exists('amount', $service['price'])
            && $service['price']['amount'] !== null
            && !is_numeric($service['price']['amount'])) {
            $problems["services[$i].price.amount"] = 'must be a number or absent';
        }
    }
    return $problems;
}

/**
 * Regenerate KnowledgeSources MD/DOCX from the JSON after every write
 * (the legacy api.php did this in sync_knowledge_sources()).
 *
 * S0: NOT implemented — the endpoint records the pending regeneration in
 * the write log so S5 cannot miss it. S5 implements the generator.
 */
function regenerateKnowledgeSources(array $data, array $config, string $logPath): void
{
    kbLog($logPath, [
        'action' => 'regenerate_knowledge_sources',
        'status' => 'pending_s5',
        'services' => count($data['services'] ?? []),
    ]);
}
