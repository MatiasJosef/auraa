<?php
declare(strict_types=1);

/**
 * Каталог «Готовые сайты»: отдельные страницы шаблонов (/demos и /shablon-…).
 * Добавляет к товарам поля: slug, gallery (JSON), details, promo.
 * Миграция выполняется автоматически при первом открытии — как в lib/works.php.
 */

function catalog_pages_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    if (setting('catalog_pages_v1', '0') === '1') return;

    foreach ([
        'slug'    => "VARCHAR(190) NOT NULL DEFAULT ''",
        'gallery' => 'TEXT',
        'details' => 'TEXT',
        'promo'   => "VARCHAR(255) NOT NULL DEFAULT ''",
    ] as $col => $def) {
        try {
            db()->query("SELECT $col FROM products LIMIT 1");
        } catch (Throwable $e) {
            db()->exec("ALTER TABLE products ADD COLUMN $col $def");
        }
    }

    // Заполняем адреса для уже существующих товаров
    $rows = db()->query("SELECT id, title FROM products WHERE slug = '' OR slug IS NULL")->fetchAll();
    $st = db()->prepare('UPDATE products SET slug = ? WHERE id = ?');
    foreach ($rows as $r) {
        $st->execute([unique_product_slug(product_slugify((string)$r['title']), (int)$r['id']), (int)$r['id']]);
    }

    set_setting('catalog_pages_v1', '1');
}

/** ЧПУ-адрес из названия: «Мастер ПРО» → «master-pro» */
function product_slugify(string $title): string
{
    $map = [
        'а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'e','ж'=>'zh','з'=>'z','и'=>'i',
        'й'=>'y','к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t',
        'у'=>'u','ф'=>'f','х'=>'h','ц'=>'ts','ч'=>'ch','ш'=>'sh','щ'=>'sch','ъ'=>'','ы'=>'y','ь'=>'',
        'э'=>'e','ю'=>'yu','я'=>'ya',
    ];
    $s = mb_strtolower(trim($title));
    $s = strtr($s, $map);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    $s = trim($s, '-');
    if (strlen($s) > 60) $s = rtrim(substr($s, 0, 60), '-');
    return $s !== '' ? $s : 'site';
}

/** Уникальный slug (при совпадении добавляет -2, -3, …) */
function unique_product_slug(string $base, int $ignoreId = 0): string
{
    $slug = $base; $i = 2;
    $st = db()->prepare('SELECT id FROM products WHERE slug = ? AND id <> ?');
    while (true) {
        $st->execute([$slug, $ignoreId]);
        if (!$st->fetch()) return $slug;
        $slug = $base . '-' . $i++;
    }
}

/** Ссылка на подробную страницу шаблона */
function product_url(array $p): string
{
    $slug = trim((string)($p['slug'] ?? ''));
    if ($slug === '') $slug = 'site-' . (int)$p['id'];
    return '/shablon-' . $slug;
}

function find_product_by_slug(string $slug): ?array
{
    catalog_pages_schema();
    $slug = strtolower(trim($slug));
    if (!preg_match('/^[a-z0-9-]{1,190}$/', $slug)) return null;
    $st = db()->prepare('SELECT * FROM products WHERE slug = ? AND is_active = 1');
    $st->execute([$slug]);
    $r = $st->fetch();
    if ($r) return $r;
    // запасной адрес вида /shablon-site-12
    if (preg_match('/^site-(\d+)$/', $slug, $m)) {
        $p = find_product((int)$m[1]);
        return ($p && (int)$p['is_active'] === 1) ? $p : null;
    }
    return null;
}

/** Все картинки шаблона: обложка + галерея (без дублей) */
function product_gallery(array $p): array
{
    $items = [];
    if (($p['image'] ?? '') !== '') $items[] = $p['image'];
    $g = json_decode((string)($p['gallery'] ?? ''), true);
    if (is_array($g)) foreach ($g as $img) if (is_string($img) && $img !== '') $items[] = $img;
    $out = [];
    foreach ($items as $img) if (!in_array($img, $out, true)) $out[] = $img;
    return $out;
}

/**
 * Загрузка нескольких файлов галереи (поле gallery_files[]).
 * Каждый файл обрабатывается отдельно, поэтому один «тяжёлый» скриншот
 * не роняет весь запрос; ошибки копятся в $errors и показываются в форме.
 */
function handle_gallery_uploads(string $field, array &$errors): array
{
    $out = [];
    if (empty($_FILES[$field]) || !is_array($_FILES[$field]['name'] ?? null)) return $out;

    $maxFiles = 12; // защита от случайно выбранной сотни файлов
    $n = count($_FILES[$field]['name']);
    for ($i = 0; $i < $n; $i++) {
        if (count($out) >= $maxFiles) {
            $errors[] = 'Галерея: за один раз можно добавить не больше ' . $maxFiles . ' фото.';
            break;
        }
        if ((int)($_FILES[$field]['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;

        $_FILES['__aura_gtmp'] = [
            'name'     => $_FILES[$field]['name'][$i],
            'type'     => $_FILES[$field]['type'][$i],
            'tmp_name' => $_FILES[$field]['tmp_name'][$i],
            'error'    => $_FILES[$field]['error'][$i],
            'size'     => $_FILES[$field]['size'][$i],
        ];
        $err  = null;
        $path = null;
        try {
            $path = handle_image_upload('__aura_gtmp', $err);
        } catch (Throwable $e) {
            error_log('[aura-gallery] ' . $e->getMessage());
            $err = 'не удалось обработать файл';
        }
        unset($_FILES['__aura_gtmp']);
        if ($err) $errors[] = 'Галерея: ' . $err;
        elseif ($path) $out[] = $path;
    }
    return $out;
}
