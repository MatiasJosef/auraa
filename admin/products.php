<?php
declare(strict_types=1);
require_once __DIR__ . '/partials.php';
require_once dirname(__DIR__) . '/lib/catalog.php';
require_admin();
catalog_pages_schema();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    $p = $id ? find_product($id) : null;

    if ($action === 'delete' && $p) {
        db()->prepare('DELETE FROM products WHERE id = ?')->execute([$id]);
        flash('Товар «' . $p['title'] . '» удалён.');
    } elseif ($action === 'toggle_active' && $p) {
        $new = (int)$p['is_active'] ? 0 : 1;
        db()->prepare('UPDATE products SET is_active = ? WHERE id = ?')->execute([$new, $id]);
        flash($new ? 'Товар снова виден на витрине.' : 'Товар скрыт с витрины (не удалён).');
    }
    redirect('/admin/products.php');
}

$products = all_products();
admin_header('Товары', 'products');
?>

<div class="panel">
    <div class="panel-head">
        <h3>Все работы <span class="muted">(<?= count($products) ?>)</span></h3>
        <a class="btn btn-primary btn-sm" href="/admin/product.php">+ Добавить сайт</a>
    </div>

    <?php if (!$products): ?>
        <div class="empty-adm">
            <span>✦</span>
            <p>Витрина пуста. Добавьте первый сайт — название, цену, картинку и демо-ссылку.</p>
            <a class="btn btn-primary" href="/admin/product.php">Добавить сайт</a>
        </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="tbl">
            <thead><tr>
                <th></th><th>Название</th><th>Цена</th><th>Демо</th><th>Страница</th><th>Витрина</th><th style="text-align:right">Действия</th>
            </tr></thead>
            <tbody>
            <?php foreach ($products as $p): $pct = discount_pct($p); ?>
                <tr class="<?= (int)$p['is_active'] ? '' : 'row-off' ?>">
                    <td class="td-img"><img src="<?= e(image_url($p['image'])) ?>" alt="" loading="lazy"></td>
                    <td>
                        <a class="td-title" href="/admin/product.php?id=<?= (int)$p['id'] ?>"><?= e($p['title']) ?></a>
                        <div class="td-sub"><?= e($p['category']) ?><?= $p['badge'] !== '' ? ' · <b>' . e($p['badge']) . '</b>' : '' ?></div>
                    </td>
                    <td>
                        <b><?= money((int)$p['price']) ?></b>
                        <?php if ($pct > 0): ?><div class="td-sub"><s><?= money((int)$p['old_price']) ?></s> <span class="pct">−<?= $pct ?>%</span></div><?php endif; ?>
                    </td>
                    <td>
                        <?php if ($p['demo_url'] !== ''): ?>
                            <a class="demo-link" href="<?= e($p['demo_url']) ?>" target="_blank" rel="noopener">открыть ↗</a>
                        <?php else: ?><span class="muted">—</span><?php endif; ?>
                    </td>
                    <td><a class="demo-link" href="<?= e(product_url($p)) ?>" target="_blank" rel="noopener">открыть ↗</a></td>
                    <td>
                        <form method="post" class="inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="toggle_active">
                            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                            <button type="submit" class="mini-switch <?= (int)$p['is_active'] ? 'on' : 'off' ?>" title="<?= (int)$p['is_active'] ? 'Скрыть с витрины' : 'Показать на витрине' ?>">
                                <span></span>
                            </button>
                        </form>
                    </td>
                    <td class="td-actions">
                        <a class="btn btn-ghost btn-sm" href="/admin/product.php?id=<?= (int)$p['id'] ?>">Изменить</a>
                        <form method="post" class="inline" data-confirm="Удалить «<?= e($p['title']) ?>»? Это действие нельзя отменить.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm">Удалить</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php admin_footer(); ?>
