<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/helpers.php';

header('Content-Type: application/xml; charset=utf-8');

$base = 'https://up.aura-assistant.ru';
try {
    if (is_installed()) $base = rtrim(cfg()['site_url'], '/');
} catch (Throwable $e) {}

$urls = [
    ['/',            'daily',   '1.0', __DIR__ . '/index.php'],
    ['/demo/',       'weekly',  '0.6', __DIR__ . '/demo/index.html'],
    ['/offer.php',   'monthly', '0.3', __DIR__ . '/offer.php'],
    ['/privacy.php', 'monthly', '0.3', __DIR__ . '/privacy.php'],
];
foreach (glob(__DIR__ . '/demo/*', GLOB_ONLYDIR) ?: [] as $d) {
    if (is_file($d . '/index.html')) {
        $urls[] = ['/demo/' . basename($d) . '/', 'monthly', '0.4', $d . '/index.html'];
    }
}

$urls[] = ['/demos/', 'daily', '0.9', __DIR__ . '/demos/index.php'];
try {
    if (is_installed()) {
        require_once __DIR__ . '/lib/catalog.php';
        catalog_pages_schema();
        foreach (active_products() as $p) {
            $urls[] = [product_url($p), 'weekly', '0.8', __DIR__ . '/shablon.php'];
        }
    }
} catch (Throwable $e) {}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as [$path, $freq, $prio, $file]) {
    $mod = is_file($file) ? date('Y-m-d', (int)filemtime($file)) : date('Y-m-d');
    echo "  <url>\n";
    echo '    <loc>' . htmlspecialchars($base . $path, ENT_XML1) . "</loc>\n";
    echo '    <lastmod>' . $mod . "</lastmod>\n";
    echo '    <changefreq>' . $freq . "</changefreq>\n";
    echo '    <priority>' . $prio . "</priority>\n";
    echo "  </url>\n";
}
echo '</urlset>';
