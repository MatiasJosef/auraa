<?php
declare(strict_types=1);

/**
 * ============================================================
 *  aura•sites — одноразовая миграция up.aura-assistant.ru → aurasites.ru
 * ============================================================
 *  Что делает (по кнопке, только для администратора):
 *   1. Ключи защиты демо, выпущенные на up.aura-assistant.ru,
 *      переводит на aurasites.ru и переподписывает токены.
 *   2. Заново защищает все демо-сайты новыми ключами
 *      (исходники берутся из файлов /demo/<папка>/index.html).
 *   3. В настройках (settings) заменяет старый домен на новый.
 *   4. В каталоге (products.demo_url) заменяет старый домен.
 *
 *  ЗАПУСК: откройте https://aurasites.ru/admin/migrate-domain.php
 *  под администратором и нажмите кнопку.
 *  ПОСЛЕ УСПЕШНОГО ЗАПУСКА УДАЛИТЕ ЭТОТ ФАЙЛ С ХОСТИНГА.
 * ============================================================
 */

require_once __DIR__ . '/partials.php';
require_admin();

const MIGRATE_OLD_HOST = 'up.aura-assistant.ru';
const MIGRATE_NEW_HOST = 'aurasites.ru';

$report = [];
$done = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // 1. Ключи защиты демо: меняем домен, токен переподписывается.
    $keys = 0;
    foreach (guard_keys_all() as $k) {
        if (strtolower((string)$k['domain']) !== MIGRATE_OLD_HOST) continue;
        $exp  = (int)$k['exp'];
        $days = $exp > time() ? (int)ceil(($exp - time()) / 86400) : 0;
        $r = guard_key_update_fields(
            (int)$k['id'],
            (string)$k['title'],
            MIGRATE_NEW_HOST,
            (string)$k['folder'],
            (string)$k['category'],
            $days
        );
        if ($r) $keys++;
    }
    $report[] = 'Ключей переведено на ' . MIGRATE_NEW_HOST . ': ' . $keys;

    // 2. Перезащита демо новыми ключами.
    $res = guard_protect_all();
    $msg = 'Демо защищено: ' . $res['ok'];
    if ($res['fail']) {
        $msg .= '. Не удалось: ' . implode('; ', array_map(static fn($f) => $f[0] . ' — ' . $f[1], $res['fail']));
    }
    $report[] = $msg;
    set_setting('guard_boot_done', '1');

    // 3. Настройки с упоминанием старого домена.
    try {
        $rows = db()->query("SELECT k, v FROM settings WHERE v LIKE '%" . MIGRATE_OLD_HOST . "%'")->fetchAll();
        $n = 0;
        foreach ($rows as $row) {
            set_setting((string)$row['k'], str_replace(MIGRATE_OLD_HOST, MIGRATE_NEW_HOST, (string)$row['v']));
            $n++;
        }
        $report[] = 'Настроек обновлено: ' . $n;
    } catch (Throwable $e) {
        $report[] = 'Настройки — ошибка: ' . $e->getMessage();
    }

    // 4. Ссылки на демо в каталоге.
    try {
        $st = db()->prepare('UPDATE products SET demo_url = REPLACE(demo_url, ?, ?) WHERE demo_url LIKE ?');
        $st->execute([MIGRATE_OLD_HOST, MIGRATE_NEW_HOST, '%' . MIGRATE_OLD_HOST . '%']);
        $report[] = 'Ссылок на демо в каталоге обновлено: ' . $st->rowCount();
    } catch (Throwable $e) {
        $report[] = 'Каталог — ошибка: ' . $e->getMessage();
    }

    $done = true;
}

// Сводка до запуска.
$oldKeys = 0;
foreach (guard_keys_all() as $k) {
    if (strtolower((string)$k['domain']) === MIGRATE_OLD_HOST) $oldKeys++;
}
$shellDemo = 0;
foreach (guard_demo_folders() as $d) {
    $raw = (string)@file_get_contents($d['file']);
    if (guard_is_shell($raw)) $shellDemo++;
}
?><!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Миграция домена — aura•sites</title>
<style>
body{margin:0;padding:32px 18px;background:#07070e;color:#f2f2f8;font:16px/1.6 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif}
.card{max-width:640px;margin:0 auto;padding:32px 28px;border-radius:20px;background:rgba(18,18,30,.9);border:1px solid rgba(255,255,255,.1);border-top:3px solid #8b5cf6}
h1{margin:0 0 10px;font-size:24px}
p{margin:8px 0;color:#a6a6bd}
b{color:#e8e8f7}
ul{margin:10px 0;padding-left:20px;color:#a6a6bd}
button{margin-top:16px;padding:12px 26px;border:0;border-radius:999px;font-size:15px;font-weight:700;color:#fff;cursor:pointer;background:linear-gradient(92deg,#8b5cf6,#22d3ee)}
.ok{color:#4ade80}.warn{color:#fbbf24}
.foot{margin-top:18px;font-size:13px;color:#7d7d95}
a{color:#a78bfa}
</style>
</head>
<body>
<div class="card">
<h1>Миграция домена</h1>
<p>Перенос сайта с <b><?= e(MIGRATE_OLD_HOST) ?></b> на <b><?= e(MIGRATE_NEW_HOST) ?></b>.</p>
<?php if ($done): ?>
    <p class="ok"><b>Готово.</b> Результаты:</p>
    <ul>
    <?php foreach ($report as $line): ?>
        <li><?= e($line) ?></li>
    <?php endforeach; ?>
    </ul>
    <p class="warn"><b>Удалите файл <code>admin/migrate-domain.php</code> с хостинга</b> — он больше не нужен.</p>
    <p>Проверьте: <a href="/demos/">каталог демо</a> и любую демо-страницу — она должна открываться без заглушки «Сайт заблокирован».</p>
<?php else: ?>
    <p>Сейчас в базе:</p>
    <ul>
        <li>ключей защиты на старом домене: <b><?= $oldKeys ?></b>;</li>
        <li>демо в защищённой оболочке: <b><?= $shellDemo ?></b>.</li>
    </ul>
    <p>Будет выполнено:</p>
    <ul>
        <li>ключи защиты демо переведены на <b><?= e(MIGRATE_NEW_HOST) ?></b> и переподписаны;</li>
        <li>все демо заново защищены новыми ключами;</li>
        <li>старый домен заменён в настройках и ссылках каталога.</li>
    </ul>
    <form method="post">
        <?= csrf_field() ?>
        <button type="submit">Запустить миграцию</button>
    </form>
<?php endif; ?>
<p class="foot">Доступ — только для администратора. Повторный запуск безопасен.</p>
</div>
</body>
</html>