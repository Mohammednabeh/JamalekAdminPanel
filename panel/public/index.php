<?php
/**
 * Front controller (S0 shell).
 *
 * - Not installed yet (no panel/config/installed.lock) -> redirect to
 *   the installer wizard.
 * - Installed -> serve the app shell. The React/JS app (panel/src/) is
 *   mounted here from S1 on; this file only owns the shell + the footer.
 * - All data comes from the API (see docs/API-CONTRACT-DRAFT.md); this
 *   file never queries the database directly.
 */
declare(strict_types=1);

$panelRoot = dirname(__DIR__);
require $panelRoot . '/app/autoload.php';

use Jamalek\Admin\Core\Config;

if (!is_file($panelRoot . '/config/installed.lock')) {
    header('Location: install/index.php');
    exit;
}

$config = Config::instance();
$appUrl = (string) ($config->get('app_url') ?? '');
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>لوحة إدارة المركز</title>
<style>
  body{font-family:system-ui,-apple-system,"Segoe UI",Tahoma,sans-serif;max-width:720px;margin:2rem auto;padding:0 1rem;color:#222;line-height:1.6}
  footer{margin-top:3rem;border-top:1px solid #ddd;padding-top:.75rem;color:#666;font-size:.85rem;text-align:center}
</style>
</head>
<body>
<main id="app">
  <h1>لوحة إدارة المركز</h1>
  <p>التثبيت مكتمل. واجهة الإدارة تُبنى في S1 (المصادقة والمستخدمون والإعدادات) — هذا الهيكل هو نقطة الدخول فقط.</p>
  <p><a href="install/index.php">المثبّت</a> مقفول (installed.lock موجود في panel/config/).</p>
</main>
<footer>
  <span class="producer-credit">Powered by ComInt Solutions · <a href="mailto:Comintsolutions@gmail.com">Comintsolutions@gmail.com</a></span>
  <?php if ($appUrl !== ''): ?><br><span><?= htmlspecialchars($appUrl, ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
</footer>
<!-- The frontend bundle is built from panel/src/ at release time (S1) and
     served from public/assets/ — src/ itself is never served. -->
</body>
</html>
