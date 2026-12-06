<?php
/**
 * KB public viewer — read-only.
 *
 * - Default view is SERVICES (owner's decision): the client sees the
 *   services table immediately on entry. No Overview stats cards.
 * - Reads the JSON store only; there is no database, no session, no login
 *   and no admin surface here at all (admin pages were removed: the panel
 *   is the only writer, via kb/api.php).
 * - All display strings that name the center come from the JSON
 *   (clinic.name / meta) or kb/config.php — never hardcoded.
 * - Service images (new in v2): a service with an `image` field shows it.
 */
declare(strict_types=1);

$configFile = __DIR__ . '/config.php';
$config = is_file($configFile)
    ? require $configFile
    : require __DIR__ . '/config.example.php';

$jsonPath = (string) ($config['json_path'] ?? __DIR__ . '/data/knowledge.json');
$data = null;
if (is_file($jsonPath)) {
    $data = json_decode((string) file_get_contents($jsonPath), true);
}
if (!is_array($data)) {
    http_response_code(503);
    echo 'Knowledge base is not available yet.';
    exit;
}

$orgName = (string) ($data['clinic']['name'] ?? $data['meta']['name'] ?? $config['org_name_fallback']);
$services = $data['services'] ?? [];
$view = $_GET['view'] ?? 'services';
$serviceId = $_GET['service'] ?? null;
$current = null;
if (is_string($serviceId) && $serviceId !== '') {
    foreach ($services as $s) {
        if ((string) ($s['id'] ?? '') === $serviceId) {
            $current = $s;
            break;
        }
    }
}

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function priceLabel(array $service, array $data): string
{
    $price = $service['price'] ?? null;
    if (!is_array($price) || !isset($price['amount'])) {
        return 'سعر متغير';
    }
    $currency = (string) ($price['currency'] ?? $data['meta']['currency'] ?? 'EGP');
    $amount = number_format((float) $price['amount'], 0);
    $prefix = ($price['type'] ?? 'fixed') === 'starting_from' ? 'يبدأ من ' : '';
    return $prefix . $amount . ' ' . $currency;
}

$year = date('Y');
$producer = (string) ($config['producer_name'] ?? 'ComInt Solutions');
$producerEmail = (string) ($config['producer_email'] ?? 'Comintsolutions@gmail.com');
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($orgName) ?> — الخدمات</title>
<style>
  body{font-family:system-ui,-apple-system,"Segoe UI",Tahoma,sans-serif;max-width:900px;margin:0 auto;padding:1rem;color:#222;line-height:1.6}
  header{border-bottom:1px solid #ddd;padding-bottom:.5rem;margin-bottom:1rem}
  nav a{margin-left:1rem}
  table{border-collapse:collapse;width:100%} td,th{border-bottom:1px solid #eee;padding:.5rem;text-align:right;vertical-align:top}
  footer{margin-top:3rem;border-top:1px solid #ddd;padding-top:.75rem;color:#666;font-size:.85rem;text-align:center}
  img.service{max-width:320px;border-radius:8px}
</style>
</head>
<body>
<header>
  <div><?= h($orgName) ?></div>
  <nav>
    <a href="?view=services">الخدمات</a>
    <a href="?view=concerns">الاهتمامات</a>
    <a href="?view=knowledge">المعرفة</a>
    <a href="?view=clinic">المركز</a>
  </nav>
</header>
<main>
<?php if ($current !== null): ?>
  <p><a href="?view=services">← كل الخدمات</a></p>
  <h1><?= h((string) ($current['name'] ?? '')) ?></h1>
  <?php if (!empty($current['image'])): ?>
    <p><img class="service" src="<?= h((string) $current['image']) ?>" alt="<?= h((string) ($current['name'] ?? '')) ?>"></p>
  <?php endif; ?>
  <p><b>السعر:</b> <?= h(priceLabel($current, $data)) ?></p>
  <?php if (!empty($current['description'])): ?><p><?= nl2br(h((string) $current['description'])) ?></p><?php endif; ?>
  <?php foreach (['areas' => 'المناطق', 'goals' => 'الأهداف', 'labels' => 'التصنيفات'] as $key => $label): ?>
    <?php if (!empty($current[$key])): ?><p><b><?= h($label) ?>:</b> <?= h(implode('، ', (array) $current[$key])) ?></p><?php endif; ?>
  <?php endforeach; ?>
<?php elseif ($view === 'concerns'): ?>
  <h1>الاهتمامات</h1>
  <?php foreach (($data['concerns'] ?? []) as $c): ?>
    <h2><?= h((string) ($c['title'] ?? $c['name'] ?? '')) ?></h2>
    <p><?= h(implode('، ', array_map(static fn ($id) => (string) $id, (array) ($c['services'] ?? [])))) ?></p>
  <?php endforeach; ?>
<?php elseif ($view === 'knowledge'): ?>
  <h1>المعرفة</h1>
  <?php foreach (($data['knowledge_items'] ?? []) as $k): ?>
    <h2><?= h((string) ($k['title'] ?? '')) ?></h2>
    <?php if (!empty($k['body'])): ?><p><?= nl2br(h((string) $k['body'])) ?></p><?php endif; ?>
  <?php endforeach; ?>
<?php elseif ($view === 'clinic'): ?>
  <h1>المركز</h1>
  <?php $clinic = $data['clinic'] ?? []; ?>
  <p><?= h((string) ($clinic['name'] ?? $orgName)) ?></p>
  <?php foreach (($clinic['branches'] ?? []) as $b): ?>
    <p><b><?= h((string) ($b['name'] ?? '')) ?></b> — <?= h((string) ($b['address'] ?? '')) ?>
    <?php if (!empty($b['phone'])): ?> · <?= h((string) $b['phone']) ?><?php endif; ?></p>
  <?php endforeach; ?>
<?php else: ?>
  <h1>الخدمات</h1>
  <table>
    <tr><th>الخدمة</th><th>السعر</th><th>الأهداف</th></tr>
    <?php foreach ($services as $s): ?>
      <tr>
        <td><a href="?service=<?= h(urlencode((string) ($s['id'] ?? ''))) ?>"><?= h((string) ($s['name'] ?? '')) ?></a></td>
        <td><?= h(priceLabel($s, $data)) ?></td>
        <td><?= h(implode('، ', (array) ($s['goals'] ?? []))) ?></td>
      </tr>
    <?php endforeach; ?>
  </table>
<?php endif; ?>
</main>
<footer class="site-footer">© <?= h($year) ?> <?= h($orgName) ?> — <span class="producer-credit">Powered by <?= h($producer) ?> · <a href="mailto:<?= h($producerEmail) ?>"><?= h($producerEmail) ?></a></span></footer>
</body>
</html>
