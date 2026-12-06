<?php
/**
 * Installer wizard — browser setup, no shell.
 *
 * Steps (SDD §7.1 — 7 steps): 1 environment check · 2 database + host
 * settings (real connection test incl. CREATE probe) · 3 connection test
 * result · 4 first admin · 5 organization, currency, branches · 6 summary
 * before execution (REQ-INST-11) · 7 execute + success report
 * (migrations + admin + organization + config.php + initial KB JSON +
 * lock — REQ-INST-13, SDD §7.6).
 *
 * Rules:
 * - Refuses to run when installed.lock exists (panel/config/) or
 *   config.php already exists.
 * - Steps 2–5 only COLLECT and validate; nothing is written to the
 *   database before step 7. Any failure in step 7 rolls back fully
 *   (SDD §7.5): the tables this run created are dropped and config.php
 *   is deleted — never a half-installed system.
 * - A GET request never jumps ahead: it is redirected to the highest
 *   completed step (R12). POST actions are guarded by the session state
 *   of the previous steps.
 * - DB credentials live only in the server-side install session, never in
 *   a cookie value or a URL, and are cleared when the wizard finishes.
 * - The wizard NEVER writes DDL itself: step 7 calls MigrationRunner,
 *   which executes the files in panel/tools/migration/sql/.
 * - No test accounts, no demo data. The product installs empty.
 */
declare(strict_types=1);

use Jamalek\Admin\Core\Currencies;
use Jamalek\Admin\Core\Database;
use Jamalek\Admin\Core\EnvironmentCheck;
use Jamalek\Admin\Core\Installer;
use Jamalek\Admin\Core\MigrationRunner;

$panelRoot = dirname(__DIR__, 2);
require $panelRoot . '/app/autoload.php';

session_name('jap_install');
session_start();

$installer = new Installer($panelRoot);
$step = 1;
$error = '';
$notice = '';
$kbWarning = '';
$kbPath = '';
$appliedMigrations = [];
$generatedSecret = '';
$createdTables = [];

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function csrfToken(): string
{
    if (empty($_SESSION['jap_install_csrf'])) {
        $_SESSION['jap_install_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['jap_install_csrf'];
}

function checkCsrf(): void
{
    $sent = $_POST['csrf'] ?? '';
    if (!hash_equals($_SESSION['jap_install_csrf'] ?? '', (string) $sent)) {
        throw new RuntimeException('Invalid form token — please reload the page.');
    }
}

function pdoFromSession(): PDO
{
    $db = $_SESSION['jap_install']['db'] ?? null;
    if (!is_array($db)) {
        throw new RuntimeException('Database settings are missing — go back to step 2.');
    }
    return new PDO(
        "mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4",
        $db['user'],
        $db['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
}

function redirectStep(int $n): never
{
    $_SESSION['jap_install']['step'] = $n;
    header('Location: index.php?step=' . $n);
    exit;
}

/** Highest step the session has completed (1 = nothing yet). */
function completedStep(): int
{
    return (int) ($_SESSION['jap_install']['step'] ?? 1);
}

$locked = $installer->isLocked();
$configExists = $installer->configExists();

/**
 * Roll back a failed step-7 execution: drop the tables this run created
 * and delete config.php when it was written (SDD §7.5). Best effort —
 * a rollback failure is reported, never hidden.
 */
function rollbackInstall(Installer $installer, ?PDO $pdo, array $tables): string
{
    if ($pdo === null && $tables === []) {
        return '';
    }
    try {
        if ($pdo !== null) {
            $installer->rollback($pdo, $tables);
        } elseif (is_file($installer->configPath())) {
            @unlink($installer->configPath());
        }
        return ' (تم التراجع: حُذفت الجداول التي أُنشئت في هذا التشغيل وحُذف config.php إن كُتب.)';
    } catch (Throwable $e) {
        return ' (تحذير: فشل التراجع التلقائي — ' . $e->getMessage()
            . ' — احذف الجداول المنشأة وconfig.php يدويًا قبل إعادة المحاولة.)';
    }
}

try {
    if (!$locked && !$configExists && $_SERVER['REQUEST_METHOD'] === 'POST') {
        checkCsrf();
        $action = $_POST['action'] ?? '';
        if ($action === 'env_continue') {
            $checks = EnvironmentCheck::run($panelRoot);
            if (!EnvironmentCheck::allOk($checks)) {
                throw new RuntimeException('The environment check has failures — fix them and retry.');
            }
            redirectStep(2);
        }
        if ($action === 'db_save') {
            $db = [
                'host' => trim($_POST['db_host'] ?? 'localhost'),
                'port' => trim($_POST['db_port'] ?? '3306'),
                'name' => trim($_POST['db_name'] ?? ''),
                'user' => trim($_POST['db_user'] ?? ''),
                'pass' => (string) ($_POST['db_pass'] ?? ''),
            ];
            $prefix = trim($_POST['db_prefix'] ?? '');
            if (!Database::validPrefix($prefix)) {
                throw new RuntimeException('Table prefix must be empty or 1-20 letters, digits and underscores.');
            }
            if ($db['name'] === '' || $db['user'] === '') {
                throw new RuntimeException('Database name and user are required.');
            }
            if (!Database::testConnection($db['host'], $db['port'], $db['name'], $db['user'], $db['pass'], $prefix)) {
                throw new RuntimeException('Could not connect with these database settings (or the user cannot create tables) — check host, database, user, password and privileges.');
            }
            $_SESSION['jap_install']['db'] = $db;
            $_SESSION['jap_install']['db_prefix'] = $prefix;
            $_SESSION['jap_install']['kb_url'] = trim($_POST['kb_url'] ?? '');
            $_SESSION['jap_install']['app_url'] = trim($_POST['app_url'] ?? '');
            $_SESSION['jap_install']['kb_root'] = trim($_POST['kb_root'] ?? '');
            $_SESSION['jap_install']['storage_path'] = trim($_POST['storage_path'] ?? '');
            $secret = trim($_POST['kb_secret'] ?? '');
            $_SESSION['jap_install']['kb_secret'] = $secret !== '' ? $secret : Installer::generateKbSecret();
            $_SESSION['jap_install']['kb_secret_generated'] = $secret === '';
            redirectStep(3);
        }
        if ($action === 'test_continue') {
            if (empty($_SESSION['jap_install']['db'])) {
                throw new RuntimeException('Database settings are missing — go back to step 2.');
            }
            redirectStep(4);
        }
        if ($action === 'admin_save') {
            if (empty($_SESSION['jap_install']['db'])) {
                throw new RuntimeException('Save the database settings (step 2) before the admin.');
            }
            $username = trim($_POST['username'] ?? '');
            $display = trim($_POST['display_name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $password = (string) ($_POST['password'] ?? '');
            $confirm = (string) ($_POST['password_confirm'] ?? '');
            if ($password !== $confirm) {
                throw new RuntimeException('The two passwords do not match.');
            }
            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw new RuntimeException('A valid admin e-mail address is required.');
            }
            $problems = Installer::passwordProblems($password);
            if ($problems !== []) {
                throw new RuntimeException('Weak password: ' . implode('; ', $problems));
            }
            if ($username === '' || !preg_match('/^[A-Za-z0-9_.-]{3,64}$/', $username)) {
                throw new RuntimeException('Username must be 3-64 letters, digits, _ . -');
            }
            $_SESSION['jap_install']['admin'] = [
                'username' => $username,
                'display_name' => $display,
                'email' => $email,
                'password' => $password,
            ];
            redirectStep(5);
        }
        if ($action === 'org_save') {
            if (empty($_SESSION['jap_install']['admin'])) {
                throw new RuntimeException('Enter the first admin (step 4) before saving the organization.');
            }
            $org = [
                'name_ar' => trim($_POST['name_ar'] ?? ''),
                'name_en' => trim($_POST['name_en'] ?? ''),
                'currency_code' => trim($_POST['currency_code'] ?? ''),
                'phone' => trim($_POST['phone'] ?? ''),
                'whatsapp' => trim($_POST['whatsapp'] ?? ''),
                'address' => trim($_POST['address'] ?? ''),
                'language_style' => in_array($_POST['language_style'] ?? '', ['feminine', 'masculine', 'neutral'], true)
                    ? $_POST['language_style'] : 'feminine',
                'client_word' => trim($_POST['client_word'] ?? 'عميلة'),
            ];
            if ($org['name_ar'] === '' || $org['currency_code'] === '') {
                throw new RuntimeException('Organization name (Arabic) and currency are required.');
            }
            if (Currencies::find($org['currency_code']) === null) {
                throw new RuntimeException('Unknown currency code: ' . $org['currency_code']);
            }
            $branches = [];
            foreach (($_POST['branches'] ?? []) as $b) {
                if (trim($b['name'] ?? '') === '') {
                    continue;
                }
                $branches[] = [
                    'key' => trim($b['key'] ?? ''),
                    'name' => trim($b['name']),
                    'city' => trim($b['city'] ?? ''),
                    'address' => trim($b['address'] ?? ''),
                    'open_time' => trim($b['open_time'] ?? '09:00'),
                    'close_time' => trim($b['close_time'] ?? '22:00'),
                    'slot_interval_min' => (int) ($b['slot_interval_min'] ?? 30),
                ];
            }
            if ($branches === []) {
                throw new RuntimeException('At least one branch is required.');
            }
            foreach ($branches as $b) {
                if ($b['key'] === '' || !preg_match('/^[a-z0-9-]{1,64}$/', $b['key'])) {
                    throw new RuntimeException('Branch key must be 1-64 lowercase letters, digits or -');
                }
                if ($b['city'] === '') {
                    throw new RuntimeException('Branch city is required for every branch.');
                }
            }
            $_SESSION['jap_install']['org'] = $org;
            $_SESSION['jap_install']['branches'] = $branches;
            redirectStep(6);
        }
        if ($action === 'execute') {
            // Step 7 — the ONLY step that writes. Everything before only
            // collected and validated. Any failure rolls back fully (§7.5).
            $db = $_SESSION['jap_install']['db'] ?? null;
            $admin = $_SESSION['jap_install']['admin'] ?? null;
            $org = $_SESSION['jap_install']['org'] ?? null;
            $branches = $_SESSION['jap_install']['branches'] ?? null;
            if (!is_array($db) || !is_array($admin) || !is_array($org) || !is_array($branches)) {
                throw new RuntimeException('Some steps are incomplete — go back and finish steps 2, 4 and 5 first.');
            }
            $prefix = (string) ($_SESSION['jap_install']['db_prefix'] ?? '');
            $installer->guard();
            $installer->setTablePrefix($prefix);
            $pdo = null;
            try {
                $pdo = pdoFromSession();
                $runner = new MigrationRunner($pdo);
                $runner->setPrefix($prefix);
                $applied = $runner->run($panelRoot . '/tools/migration/sql');
                $createdTables = $runner->createdTables();
                $adminId = $installer->createAdmin(
                    $pdo,
                    $admin['username'],
                    $admin['display_name'],
                    $admin['password'],
                    $admin['email']
                );
                $_SESSION['jap_install']['admin_id'] = $adminId;
                $installer->saveOrganization($pdo, $org, $branches);
                $kbRoot = (string) ($_SESSION['jap_install']['kb_root'] ?? '');
                if ($kbRoot === '') {
                    $kbRoot = dirname($panelRoot) . '/kb';
                }
                $storagePath = (string) ($_SESSION['jap_install']['storage_path'] ?? '');
                $slug = Installer::slugify($org['name_en'] !== '' ? $org['name_en'] : $org['name_ar']);
                $installer->writeConfig(
                    $db,
                    (string) ($_SESSION['jap_install']['kb_secret'] ?? ''),
                    (string) ($_SESSION['jap_install']['kb_url'] ?? ''),
                    (string) ($_SESSION['jap_install']['app_url'] ?? ''),
                    [
                        'prefix' => $prefix,
                        'kb_root' => $kbRoot,
                        'storage_path' => $storagePath,
                        'kb_slug' => $slug,
                    ]
                );
                try {
                    $kbPath = $installer->generateKb($org, $branches, $kbRoot, $slug);
                    $_SESSION['jap_install']['kb_path'] = $kbPath;
                } catch (Throwable $kbError) {
                    // §7.5: a KB failure warns, it never fails the install.
                    $kbWarning = $kbError->getMessage();
                }
                $installer->lock();
            } catch (Throwable $e) {
                // $createdTables is only filled AFTER run() returns; when
                // run() itself throws, ask the runner what it created
                // before failing — otherwise the rollback drops nothing.
                $tables = $createdTables;
                if (isset($runner) && $runner instanceof MigrationRunner) {
                    $tables = array_values(array_unique(array_merge($tables, $runner->createdTables())));
                }
                $note = rollbackInstall($installer, $pdo, $tables);
                unset($_SESSION['jap_install']['migrations'], $_SESSION['jap_install']['admin_id']);
                throw new RuntimeException('Installation failed at the execution step: ' . $e->getMessage() . $note, 0, $e);
            }
            // Keep what the success report needs (the session is cleared next).
            $appliedMigrations = $applied;
            $generatedSecret = !empty($_SESSION['jap_install']['kb_secret_generated'])
                ? (string) ($_SESSION['jap_install']['kb_secret'] ?? '')
                : '';
            unset($_SESSION['jap_install']);
            $notice = 'done';
            $step = 7;
        }
    }
} catch (Throwable $e) {
    $error = $e->getMessage();
}

// R12: a GET request never jumps ahead — redirect to the highest
// completed step. (POST navigation above already moved the session.)
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !$locked && !$configExists && $notice !== 'done') {
    $requested = isset($_GET['step']) ? (int) $_GET['step'] : completedStep();
    $highest = completedStep();
    if ($requested > $highest) {
        header('Location: index.php?step=' . $highest);
        exit;
    }
    $step = max(1, min(7, $requested));
} elseif ($notice === 'done') {
    $step = 7;
} else {
    $step = max(1, min(7, completedStep()));
}

$checks = $step === 1 ? EnvironmentCheck::run($panelRoot) : [];
$envOk = $step === 1 ? EnvironmentCheck::allOk($checks) : true;
$db = $_SESSION['jap_install']['db'] ?? ['host' => 'localhost', 'port' => '3306', 'name' => '', 'user' => '', 'pass' => ''];
$prefix = $_SESSION['jap_install']['db_prefix'] ?? '';
$admin = $_SESSION['jap_install']['admin'] ?? ['username' => '', 'display_name' => '', 'email' => ''];
$org = $_SESSION['jap_install']['org'] ?? null;
$branches = $_SESSION['jap_install']['branches'] ?? null;
$stepLabels = [1 => 'فحص البيئة', 2 => 'قاعدة البيانات', 3 => 'اختبار الاتصال', 4 => 'أول أدمن', 5 => 'المنظمة والفروع', 6 => 'ملخص قبل التنفيذ', 7 => 'التنفيذ والتقرير'];
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>تثبيت لوحة إدارة المركز — Jamalek Admin Panel</title>
<style>
  body{font-family:system-ui,-apple-system,"Segoe UI",Tahoma,sans-serif;max-width:720px;margin:2rem auto;padding:0 1rem;color:#222;line-height:1.6}
  h1{font-size:1.4rem} h2{font-size:1.15rem}
  .steps{color:#666;font-size:.9rem} .steps b{color:#000}
  .ok{color:#0a7a2f} .bad{color:#b00020}
  .warn{color:#8a6d00}
  .error{background:#fdecea;border:1px solid #f5c6cb;padding:.75rem;border-radius:6px;color:#7a0010}
  .done{background:#e6f4ea;border:1px solid #a3d9a5;padding:1rem;border-radius:6px}
  .warning{background:#fff8e1;border:1px solid #ffe082;padding:.75rem;border-radius:6px;color:#5d4037}
  label{display:block;margin:.6rem 0 .2rem;font-weight:600}
  input,select{width:100%;padding:.5rem;border:1px solid #bbb;border-radius:6px;box-sizing:border-box}
  button{margin-top:1rem;padding:.6rem 1.4rem;border:0;border-radius:6px;background:#111;color:#fff;cursor:pointer;font-size:1rem}
  button:disabled{background:#999;cursor:not-allowed}
  table{border-collapse:collapse;width:100%} td,th{border-bottom:1px solid #eee;padding:.35rem;text-align:right}
  .hint{color:#666;font-size:.85rem} code{direction:ltr;unicode-bidi:embed}
  .branch{border:1px solid #ddd;border-radius:6px;padding:.75rem;margin:.6rem 0}
  .summary td:first-child{font-weight:600;width:40%}
</style>
</head>
<body>
<h1>تثبيت لوحة إدارة المركز</h1>
<p class="steps">
  <?php foreach ($stepLabels as $n => $label): ?>
    <?= $n > 1 ? ' ← ' : '' ?><span class="<?= $step === $n ? 'ok' : '' ?>"><?= $step === $n ? '<b>' . $n . '. ' . h($label) . '</b>' : $n . '. ' . h($label) ?></span>
  <?php endforeach; ?>
</p>

<?php if ($error !== ''): ?><p class="error"><?= h($error) ?></p><?php endif; ?>

<?php if ($locked): ?>
  <div class="done"><h2>المثبّت مقفول</h2>
  <p>تم التثبيت من قبل (يوجد ملف <code>config/installed.lock</code>). لإعادة التشغيل احذف الملف يدويًا من السيرفر.</p></div>
<?php elseif ($configExists): ?>
  <div class="done"><h2>يوجد إعداد سابق</h2>
  <p>ملف <code>config/config.php</code> موجود بالفعل. المثبّت لا يكتب فوق إعداد حي أبدًا.</p></div>
<?php elseif ($step === 7 || $notice === 'done'): ?>
  <div class="done"><h2>تم التثبيت بنجاح</h2>
  <p>أُنشئت الجداول (<?= h(implode(', ', $appliedMigrations ?? [])) ?>)، وأول أدمن، وبيانات المنظمة، وكُتب ملف الإعداد، وقُفل المثبّت.</p>
  <?php if (($generatedSecret ?? '') !== ''): ?><p>سِر مزامنة الـ KB المولَّد: <code><?= h($generatedSecret) ?></code> — انسخه الآن إلى إعداد الـ KB (لن يظهر مرة أخرى).</p><?php endif; ?>
  <?php if ($kbPath !== ''): ?><p>ملف الـ KB الأولي: <code><?= h($kbPath) ?></code></p><?php endif; ?>
  <?php if ($kbWarning !== ''): ?><p class="warning">تحذير: فشل توليد ملف الـ KB الأولي — <?= h($kbWarning) ?> — يمكن توليده لاحقًا من الإعدادات؛ اللوحة تعمل بدونه.</p><?php endif; ?>
  <p><a href="../index.php">افتح اللوحة</a> وسجّل الدخول كأول أدمن.</p></div>
<?php elseif ($step === 1): ?>
  <h2>١ — فحص البيئة</h2>
  <table>
  <?php foreach ($checks as $c): ?>
    <tr><td><?= h($c['label']) ?></td><td><?= h($c['detail']) ?></td><td class="<?= $c['ok'] ? 'ok' : (($c['severity'] ?? 'block') === 'warn' ? 'warn' : 'bad') ?>"><?= $c['ok'] ? '✓' : (($c['severity'] ?? 'block') === 'warn' ? '⚠' : '✗') ?></td></tr>
  <?php endforeach; ?>
  </table>
  <form method="post"><input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="action" value="env_continue">
    <button <?= $envOk ? '' : 'disabled' ?>>متابعة ←</button>
    <?php if (!$envOk): ?><p class="hint">أصلح العناصر الفاشلة أولًا (إصدار PHP، الامتدادات، أو صلاحيات الكتابة).</p><?php endif; ?>
  </form>
<?php elseif ($step === 2): ?>
  <h2>٢ — قاعدة البيانات وإعدادات الهوست</h2>
  <form method="post"><input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="action" value="db_save">
    <label>مضيف قاعدة البيانات <input name="db_host" value="<?= h($db['host']) ?>" dir="ltr" required></label>
    <label>المنفذ <input name="db_port" value="<?= h($db['port']) ?>" dir="ltr" required></label>
    <label>اسم قاعدة البيانات <input name="db_name" value="<?= h($db['name']) ?>" dir="ltr" required></label>
    <label>مستخدم قاعدة البيانات <input name="db_user" value="<?= h($db['user']) ?>" dir="ltr" required></label>
    <label>كلمة سر قاعدة البيانات <input type="password" name="db_pass" dir="ltr" autocomplete="off"></label>
    <label>بادئة الجداول (اختياري) <input name="db_prefix" value="<?= h($prefix) ?>" dir="ltr" pattern="[A-Za-z0-9_]{0,20}" placeholder="مثال: jm_ — تُضاف لأسماء كل الجداول"></label>
    <label>رابط الـ KB العام <input name="kb_url" value="<?= h($_SESSION['jap_install']['kb_url'] ?? '') ?>" dir="ltr" placeholder="https://example.com/knowledge/"></label>
    <label>رابط اللوحة العام <input name="app_url" value="<?= h($_SESSION['jap_install']['app_url'] ?? '') ?>" dir="ltr" placeholder="https://example.com/panel/"></label>
    <label>مسار مجلد الـ KB على الهوست (اختياري) <input name="kb_root" value="<?= h($_SESSION['jap_install']['kb_root'] ?? '') ?>" dir="ltr" placeholder="يُكتشف تلقائيًا: ../kb بجانب اللوحة"></label>
    <label>مسار مجلد التخزين على الهوست (اختياري) <input name="storage_path" value="<?= h($_SESSION['jap_install']['storage_path'] ?? '') ?>" dir="ltr" placeholder="يُكتشف تلقائيًا: panel/storage"></label>
    <label>سر مزامنة الـ KB <input name="kb_secret" dir="ltr" autocomplete="off" placeholder="اتركه فارغًا لتوليد سر عشوائي"></label>
    <p class="hint">سيتم اختبار الاتصال فعليًا — بما فيه صلاحية إنشاء الجداول — قبل المتابعة. السر يُولَّد عشوائيًا إن تركته فارغًا، ويجب أن يطابق سر الـ KB.</p>
    <button>اختبار الاتصال ومتابعة ←</button>
  </form>
<?php elseif ($step === 3): ?>
  <h2>٣ — اختبار الاتصال</h2>
  <p class="ok">✓ تم الاتصال بقاعدة البيانات <code><?= h($db['name']) ?></code> على <code><?= h($db['host']) ?>:<?= h($db['port']) ?></code>، ونجح اختبار صلاحية إنشاء الجداول<?= $prefix !== '' ? ' بالبادئة <code>' . h($prefix) . '</code>' : '' ?>.</p>
  <p class="hint">لم يُنشأ أي جدول بعد — الإنشاء يتم في خطوة التنفيذ (٧) بعد مراجعة الملخص.</p>
  <form method="post"><input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="action" value="test_continue">
    <button>متابعة ←</button>
  </form>
<?php elseif ($step === 4): ?>
  <h2>٤ — أول أدمن</h2>
  <p class="hint">كلمة السر ١٢ حرفًا على الأقل، بحروف كبيرة وصغيرة ورقم ورمز. لا توجد حسابات اختبار في الحزمة — هذا هو الحساب الأول والوحيد.</p>
  <form method="post"><input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="action" value="admin_save">
    <label>اسم المستخدم <input name="username" value="<?= h($admin['username']) ?>" dir="ltr" required pattern="[A-Za-z0-9_.-]{3,64}"></label>
    <label>الاسم الظاهر <input name="display_name" value="<?= h($admin['display_name']) ?>"></label>
    <label>البريد الإلكتروني <input type="email" name="email" value="<?= h($admin['email']) ?>" dir="ltr" required></label>
    <label>كلمة السر <input type="password" name="password" dir="ltr" required autocomplete="new-password"></label>
    <label>تأكيد كلمة السر <input type="password" name="password_confirm" dir="ltr" required autocomplete="new-password"></label>
    <button>حفظ الأدمن ومتابعة ←</button>
  </form>
<?php elseif ($step === 5): ?>
  <h2>٥ — المنظمة والعملة والفروع</h2>
  <form method="post"><input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="action" value="org_save">
    <label>اسم المركز (عربي) <input name="name_ar" value="<?= h($org['name_ar'] ?? '') ?>" required></label>
    <label>اسم المركز (إنجليزي) <input name="name_en" value="<?= h($org['name_en'] ?? '') ?>" dir="ltr"></label>
    <label>العملة
      <select name="currency_code" required>
        <?php foreach (Currencies::ALL as $c): ?>
          <option value="<?= h($c['code']) ?>" <?= ($org['currency_code'] ?? 'EGP') === $c['code'] ? 'selected' : '' ?>><?= h($c['name']) ?> (<?= h($c['code']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>الهاتف <input name="phone" value="<?= h($org['phone'] ?? '') ?>" dir="ltr"></label>
    <label>واتساب <input name="whatsapp" value="<?= h($org['whatsapp'] ?? '') ?>" dir="ltr"></label>
    <label>العنوان <input name="address" value="<?= h($org['address'] ?? '') ?>"></label>
    <label>نمط اللغة
      <select name="language_style">
        <option value="feminine" <?= ($org['language_style'] ?? 'feminine') === 'feminine' ? 'selected' : '' ?>>مؤنث (عميلة)</option>
        <option value="masculine" <?= ($org['language_style'] ?? '') === 'masculine' ? 'selected' : '' ?>>مذكر (عميل)</option>
        <option value="neutral" <?= ($org['language_style'] ?? '') === 'neutral' ? 'selected' : '' ?>>محايد</option>
      </select>
    </label>
    <label>كلمة العميل في اللوحة <input name="client_word" value="<?= h($org['client_word'] ?? 'عميلة') ?>"></label>
    <h3>الفروع</h3>
    <div class="branch">
      <label>مفتاح الفرع (إنجليزي صغير، مثال: smouha) <input name="branches[0][key]" value="<?= h($branches[0]['key'] ?? '') ?>" dir="ltr" required pattern="[a-z0-9-]{1,64}"></label>
      <label>اسم الفرع <input name="branches[0][name]" value="<?= h($branches[0]['name'] ?? '') ?>" required></label>
      <label>مدينة الفرع <input name="branches[0][city]" value="<?= h($branches[0]['city'] ?? '') ?>" required></label>
      <label>عنوان الفرع <input name="branches[0][address]" value="<?= h($branches[0]['address'] ?? '') ?>"></label>
      <label>يفتح <input name="branches[0][open_time]" value="<?= h($branches[0]['open_time'] ?? '09:00') ?>" dir="ltr"></label>
      <label>يغلق <input name="branches[0][close_time]" value="<?= h($branches[0]['close_time'] ?? '22:00') ?>" dir="ltr"></label>
      <label>الفاصل بين المواعيد (دقيقة) <input name="branches[0][slot_interval_min]" value="<?= h((string) ($branches[0]['slot_interval_min'] ?? 30)) ?>" dir="ltr"></label>
    </div>
    <div class="branch">
      <label>مفتاح الفرع الثاني (اختياري) <input name="branches[1][key]" value="<?= h($branches[1]['key'] ?? '') ?>" dir="ltr" pattern="[a-z0-9-]{1,64}"></label>
      <label>اسم الفرع الثاني <input name="branches[1][name]" value="<?= h($branches[1]['name'] ?? '') ?>"></label>
      <label>مدينة الفرع الثاني <input name="branches[1][city]" value="<?= h($branches[1]['city'] ?? '') ?>"></label>
      <label>عنوان الفرع الثاني <input name="branches[1][address]" value="<?= h($branches[1]['address'] ?? '') ?>"></label>
    </div>
    <button>حفظ المنظمة والفروع ←</button>
  </form>
<?php elseif ($step === 6): ?>
  <h2>٦ — ملخص قبل التنفيذ</h2>
  <p>راجع كل البيانات المدخلة قبل التنفيذ النهائي. زر «رجوع» يعدّل أي خطوة دون فقد المدخلات.</p>
  <table class="summary">
    <tr><td>قاعدة البيانات</td><td><code><?= h($db['host']) ?>:<?= h($db['port']) ?> / <?= h($db['name']) ?></code> — المستخدم <code><?= h($db['user']) ?></code><?= $prefix !== '' ? ' — البادئة <code>' . h($prefix) . '</code>' : ' — بلا بادئة' ?></td></tr>
    <tr><td>رابط الـ KB</td><td><code><?= h($_SESSION['jap_install']['kb_url'] ?? '') ?></code></td></tr>
    <tr><td>رابط اللوحة</td><td><code><?= h($_SESSION['jap_install']['app_url'] ?? '') ?></code></td></tr>
    <tr><td>مسار الـ KB</td><td><code><?= h((string) ($_SESSION['jap_install']['kb_root'] ?? '') !== '' ? (string) $_SESSION['jap_install']['kb_root'] : dirname($panelRoot) . '/kb (تلقائي)') ?></code></td></tr>
    <tr><td>مسار التخزين</td><td><code><?= h((string) ($_SESSION['jap_install']['storage_path'] ?? '') !== '' ? (string) $_SESSION['jap_install']['storage_path'] : $panelRoot . '/storage (تلقائي)') ?></code></td></tr>
    <tr><td>سر مزامنة الـ KB</td><td><?= !empty($_SESSION['jap_install']['kb_secret_generated']) ? 'سِر مولَّد عشوائيًا (سيُعرض بعد التنفيذ — انسخه إلى إعداد الـ KB)' : 'كما أدخلته (مخفي)' ?></td></tr>
    <tr><td>أول أدمن</td><td><?= h($admin['username']) ?> (<?= h($admin['display_name'] !== '' ? $admin['display_name'] : $admin['username']) ?>) — <?= h($admin['email']) ?></td></tr>
    <tr><td>المنظمة</td><td><?= h($org['name_ar'] ?? '') ?><?= ($org['name_en'] ?? '') !== '' ? ' / ' . h($org['name_en']) : '' ?> — العملة <?= h($org['currency_code'] ?? '') ?> — الهاتف <?= h($org['phone'] ?? '') ?></td></tr>
    <?php foreach (($branches ?? []) as $b): ?>
    <tr><td>فرع: <?= h($b['name']) ?></td><td>المفتاح <code><?= h($b['key']) ?></code> — المدينة <?= h($b['city']) ?> — <?= h($b['address']) ?> — <?= h($b['open_time']) ?>–<?= h($b['close_time']) ?></td></tr>
    <?php endforeach; ?>
  </table>
  <p class="hint">عند التأكيد سيتم: إنشاء الجداول عبر الترحيلات، إنشاء أول أدمن، حفظ المنظمة والفروع، كتابة <code>config/config.php</code>، توليد ملف الـ KB الأولي (خدمات فارغة)، ثم قفل المثبّت.</p>
  <?php if (!empty($_SESSION['jap_install']['kb_secret_generated'])): ?>
    <p class="hint">سِر مزامنة الـ KB المولَّد سيظهر في تقرير النجاح — انسخه إلى إعداد الـ KB (لن يظهر مرة أخرى).</p>
  <?php endif; ?>
  <form method="post" style="display:inline"><input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="action" value="execute">
    <button>تأكيد وتنفيذ التثبيت</button>
  </form>
  <p><a href="index.php?step=2">رجوع لتعديل قاعدة البيانات</a> · <a href="index.php?step=4">رجوع لتعديل الأدمن</a> · <a href="index.php?step=5">رجوع لتعديل المنظمة</a></p>
<?php endif; ?>
</body>
</html>
