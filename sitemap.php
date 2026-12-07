<?php
/* XML sitemap built from the live product list and the public pages.
   Uses the domain the site is served from, so no URL is hard-coded. */
header('Content-Type: application/xml; charset=utf-8');
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http';
$host = preg_replace('/[^a-zA-Z0-9.:-]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
$dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
$base = $scheme . '://' . $host . $dir . '/';
$root = __DIR__;

$urls = [];
$add = function ($path, $prio, $freq, $mtimeFile = null) use (&$urls, $base, $root) {
    $f = $mtimeFile ?? ($root . '/' . explode('?', $path)[0]);
    $urls[] = ['loc' => $base . ($path === 'index.html' ? '' : $path), 'lastmod' => is_file($f) ? date('Y-m-d', filemtime($f)) : date('Y-m-d'), 'priority' => $prio, 'changefreq' => $freq];
};
$add('index.html', '1.0', 'daily');
foreach (['about.html', 'contact.html', 'shop-by-concern.html'] as $p) $add($p, '0.7', 'monthly');
foreach (['shipping-policy.html', 'return-refund-policy.html', 'privacy-policy.html', 'terms-and-conditions.html'] as $p) $add($p, '0.3', 'yearly');
foreach (glob($root . '/category/*.html') as $f) {
    $n = basename($f);
    if (preg_match('/^category-\d+\.html$/', $n)) continue; // numbered duplicates of the named collection pages
    if ($n === 'skin-care.html') continue; // old URL — redirects to body-care.html
    $add('category/' . $n, '0.8', 'weekly');
}
$products = json_decode((string)@file_get_contents($root . '/backend/storage/products.json'), true) ?: [];
foreach ($products as $p) {
    if (isset($p['active']) && $p['active'] === false) continue;
    $add('product/product-detail.html?id=' . rawurlencode($p['id']), '0.9', 'weekly', $root . '/backend/storage/products.json');
}
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $u) {
    echo '  <url><loc>' . htmlspecialchars($u['loc'], ENT_XML1) . '</loc><lastmod>' . $u['lastmod'] . '</lastmod><changefreq>' . $u['changefreq'] . '</changefreq><priority>' . $u['priority'] . "</priority></url>\n";
}
echo "</urlset>\n";
