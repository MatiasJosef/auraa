<?php
declare(strict_types=1);
require_once __DIR__ . '/partials.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_sales') {
    csrf_check();
    $nowOpen = sales_open();
    set_setting('sales_open', $nowOpen ? '0' : '1');
    flash($nowOpen
        ? 'Продажи поставлены на паузу — на сайте висит баннер, кнопки покупки заблокированы.'
        : 'Приём заказов возобновлён — кнопки покупки снова работают.', $nowOpen ? 'warn' : 'ok');
    redirect('/admin/');
}

$open = sales_open();
$products = all_products();
$total = count($products);
$activeCount = count(array_filter($products, fn($p) => (int)$p['is_active'] === 1));
$saleCount = count(array_filter($products, fn($p) => discount_pct($p) > 0));
$minPrice = $total ? min(array_map(fn($p) => (int)$p['price'], $products)) : 0;
$recent = array_slice($products, 0, 5);

admin_header('Обзор', 'dash');
?>

<div class="switch-card <?= $open ? 'on' : 'off' ?>">
    <div class="switch-info">
        <h2><?= $open ? 'Заказы принимаются' : 'Продажи на паузе' ?></h2>
        <p><?= $open
            ? 'Витрина работает в обычном режиме: кнопки «Купить» открывают диалог ВКонтакте.'
            : 'На сайте показан баннер «' . e(pause_message()) . '», кнопки покупки заблокированы. Каталог и демо остаются открытыми.' ?></p>
    </div>
    <form method="post" class="switch-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="toggle_sales">
        <button type="submit" class="big-switch <?= $open ? 'on' : 'off' ?>" role="switch" aria-checked="<?= $open ? 'true' : 'false' ?>"
                title="<?= $open ? 'Нажмите, чтобы приостановить продажи' : 'Нажмите, чтобы возобновить продажи' ?>">
            <span class="knob"><?= $open ? '✓' : '⏸' ?></span>
        </button>
        <span class="switch-label"><?= $open ? 'нажмите, чтобы поставить на паузу' : 'нажмите, чтобы возобновить' ?></span>
    </form>
</div>

<div class="stat-grid">
    <div class="stat-card"><b><?= $total ?></b><span>товаров всего</span></div>
    <div class="stat-card"><b><?= $activeCount ?></b><span>видно на витрине</span></div>
    <div class="stat-card"><b><?= $saleCount ?></b><span>со скидкой</span></div>
    <div class="stat-card"><b><?= $minPrice ? money($minPrice) : '—' ?></b><span>минимальная цена</span></div>
</div>

<div class="cols">
    <div class="panel">
        <div class="panel-head">
            <h3>Последние товары</h3>
            <a class="btn btn-primary btn-sm" href="/admin/product.php">+ Добавить сайт</a>
        </div>
        <?php if (!$recent): ?>
            <p class="muted">Пока пусто. Добавьте первый сайт — и витрина оживёт.</p>
        <?php else: ?>
        <div class="mini-list">
            <?php foreach ($recent as $p): ?>
            <a class="mini-row" href="/admin/product.php?id=<?= (int)$p['id'] ?>">
                <img src="<?= e(image_url($p['image'])) ?>" alt="" loading="lazy">
                <span class="mini-title"><?= e($p['title']) ?><small><?= e($p['category']) ?></small></span>
                <span class="mini-price"><?= money((int)$p['price']) ?></span>
                <span class="mini-state <?= (int)$p['is_active'] ? 'on' : 'off' ?>"><?= (int)$p['is_active'] ? 'виден' : 'скрыт' ?></span>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
    <div class="panel">
        <div class="panel-head"><h3>Шпаргалка</h3></div>
        <ul class="tips">
            <li><b>Материалы демо-сайтов:</b> ссылка на материалы в <a href="https://disk.yandex.ru/client/disk/aurasites">Я.Диске</a>.</li>
        </ul>
    </div>
</div>

<?php admin_footer(); ?>
