<?php
/**
 * kb/config.example.php — the KB viewer's own config (one file, central).
 *
 * Copy to kb/config.php and edit. The JSON store is per-instance data:
 * it is GENERATED from the owning center's catalog (S5 sync), never shipped
 * with the product. No brand, path or session name is hardcoded anywhere
 * else in kb/ — everything reads this file.
 */
declare(strict_types=1);

return [
    // Absolute path of the KB JSON store on this host.
    'json_path' => __DIR__ . '/data/knowledge.json',

    // Fallback org name when the JSON has no clinic.name yet.
    'org_name_fallback' => 'Beauty Center',

    // Producer credit (footer). Read from here, never hardcoded in HTML.
    'producer_name' => 'ComInt Solutions',
    'producer_email' => 'Comintsolutions@gmail.com',

    // Shared secret with the panel (must match panel config kb_secret).
    // The installer writes the real value; this file ships with a placeholder.
    'kb_secret' => 'CHANGEME-generate-with-installer-or-random-bytes',

    // Max accepted write body (same 2 MB bar as the legacy api.php).
    'max_write_bytes' => 2 * 1024 * 1024,

    // How many pre-write backups of the JSON to keep.
    'backups_to_keep' => 10,
];
