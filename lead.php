<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/helpers.php';
require_once __DIR__ . '/lib/business.php';
require_once __DIR__ . '/lib/notify.php';

header('Content-Type: application/json; charset=utf-8');

function lead_json(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!is_installed()) lead_json(503, ['ok' => false, 'error' => 'Сайт на техобслуживании. Попробуйте позже.']);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') lead_json(405, ['ok' => false, 'error' => 'Метод не поддерживается.']);

try {
    admin_session();

    if (!isset($_POST['csrf'], $_SESSION['csrf']) || !hash_equals((string)$_SESSION['csrf'], (string)$_POST['csrf'])) {
        lead_json(403, ['ok' => false, 'error' => 'Страница устарела. Обновите её и отправьте заявку ещё раз.']);
    }

    if (trim((string)($_POST['website'] ?? '')) !== '') lead_json(200, ['ok' => true]);

    $ts = (int)($_POST['ts'] ?? 0);
    if ($ts <= 0 || time() - $ts < 3) lead_json(422, ['ok' => false, 'error' => 'Слишком быстро. Заполните форму и попробуйте ещё раз.']);

    $now = time();
    $times = array_values(array_filter((array)($_SESSION['lead_times'] ?? []), fn($t) => $now - (int)$t < 600));
    if (count($times) >= 3) lead_json(429, ['ok' => false, 'error' => 'Слишком много заявок. Подождите 10 минут или напишите нам в VK/Telegram.']);

    $name    = trim((string)($_POST['name'] ?? ''));
    $contact = trim((string)($_POST['contact'] ?? ''));
    $message = trim((string)($_POST['message'] ?? ''));
    $item    = trim((string)($_POST['item'] ?? ''));

    if (mb_strlen($name) < 2 || mb_strlen($name) > 120)      lead_json(422, ['ok' => false, 'error' => 'Напишите, как к вам обращаться (от 2 символов).']);
    if (mb_strlen($contact) < 3 || mb_strlen($contact) > 255) lead_json(422, ['ok' => false, 'error' => 'Оставьте телефон, @telegram или ссылку VK.']);
    if (mb_strlen($message) > 1000) lead_json(422, ['ok' => false, 'error' => 'Сообщение — до 1000 символов.']);
    if (mb_strlen($item) > 160) $item = mb_substr($item, 0, 160);

    biz_schema();
    $stamp = date('Y-m-d H:i:s');
    db()->prepare('INSERT INTO orders (created_at, updated_at, client_name, contact, item, price, prepay, status, deadline, tz, notes) VALUES (?,?,?,?,?,?,0,\'new\',?,?,?)')
        ->execute([$stamp, $stamp, $name, $contact, $item !== '' ? $item : 'Заявка с сайта', 0, '', $message, 'Источник: форма заявки на главной странице']);
    $orderId = (int)db()->lastInsertId();
    add_order_event($orderId, 'note', 'Заявка отправлена через форму на сайте.');

    $times[] = $now;
    $_SESSION['lead_times'] = $times;

    $site = rtrim((string)(cfg()['site_url'] ?? ''), '/');
    $text = "🔔 <b>Новая заявка с сайта</b> #{$orderId}\n\n"
          . '👤 <b>' . htmlspecialchars($name, ENT_QUOTES) . "</b>\n"
          . '📞 ' . htmlspecialchars($contact, ENT_QUOTES) . "\n"
          . '🧩 ' . htmlspecialchars($item !== '' ? $item : 'Заявка с сайта', ENT_QUOTES) . "\n";
    if ($message !== '') $text .= '💬 ' . htmlspecialchars($message, ENT_QUOTES) . "\n";
    $orderUrl = $site !== '' ? $site . '/admin/order.php?id=' . $orderId : '';
    if ($orderUrl !== '') $text .= "\n<a href=\"" . htmlspecialchars($orderUrl, ENT_QUOTES) . '">Открыть в админке</a>';
    $nr = notify_all($text, $orderUrl, 'lead');
    if (tg_notify_enabled() && !$nr['tg_ok']) add_order_event($orderId, 'note', 'TG-уведомление не доставлено: ' . mb_substr($nr['tg_err'], 0, 300));

    lead_json(200, ['ok' => true]);
} catch (Throwable $ex) {
    lead_json(500, ['ok' => false, 'error' => 'Не получилось отправить заявку. Напишите нам в VK или Telegram.']);
}
