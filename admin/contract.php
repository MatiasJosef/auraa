<?php
declare(strict_types=1);
require_once __DIR__ . '/partials.php';
require_once dirname(__DIR__) . '/lib/contracts.php';
require_admin();
ctr_schema();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$row = $id > 0 ? ctr_find($id) : null;
if ($id > 0 && !$row) { flash('Договор не найден.', 'warn'); redirect('/admin/contracts'); }

/** Значения формы: из БД либо дефолты. */
function ctr_form_data(?array $row): array
{
    $d = array_merge([
        'num' => ctr_next_num(), 'doc_date' => date('Y-m-d'), 'city' => '',
        'service_type' => 'sale', 'service_name' => '', 'service_desc' => '', 'site_url' => '',
        'client_type' => 'fiz', 'client_name' => '', 'client_inn' => '', 'client_kpp' => '',
        'client_ogrn' => '', 'client_address' => '', 'client_signer' => '', 'client_basis' => 'Устава',
        'client_passport' => '', 'client_email' => '', 'client_phone' => '',
        'price' => '', 'prepay_pct' => 100, 'pay_days' => 3,
        'deadline_type' => 'days', 'deadline_days' => 3, 'deadline_date' => '',
        'accept_days' => 3, 'warranty_days' => 14, 'edits_rounds' => 2, 'extra' => '',
    ], ctr_exec_defaults());
    if ($row) {
        foreach ($d as $k => $v) if (array_key_exists($k, $row)) $d[$k] = $row[$k];
        $d['price'] = rtrim(rtrim(number_format((int)$row['price_kop'] / 100, 2, '.', ''), '0'), '.');
    }
    return $d;
}

/** Сбор и нормализация POST. */
function ctr_collect(): array
{
    $str = function (string $k, int $max = 400): string {
        return mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max);
    };
    $int = function (string $k, int $min, int $max, int $def): int {
        $v = (int)($_POST[$k] ?? $def);
        return max($min, min($max, $v));
    };
    $d = [
        'num' => $str('num', 40), 'doc_date' => $str('doc_date', 10), 'city' => $str('city', 120),
        'service_type' => $str('service_type', 16), 'service_name' => $str('service_name', 255),
        'service_desc' => $str('service_desc', 4000), 'site_url' => $str('site_url', 255),
        'client_type' => $str('client_type', 16), 'client_name' => $str('client_name', 255),
        'client_inn' => preg_replace('/\D/', '', $str('client_inn', 20)),
        'client_kpp' => preg_replace('/\D/', '', $str('client_kpp', 20)),
        'client_ogrn' => preg_replace('/\D/', '', $str('client_ogrn', 20)),
        'client_address' => $str('client_address', 400), 'client_signer' => $str('client_signer', 160),
        'client_basis' => $str('client_basis', 160) ?: 'Устава', 'client_passport' => $str('client_passport', 255),
        'client_email' => $str('client_email', 160), 'client_phone' => $str('client_phone', 40),
        'exec_name' => $str('exec_name', 160),
        'exec_inn' => preg_replace('/\D/', '', $str('exec_inn', 20)),
        'exec_address' => $str('exec_address', 400), 'exec_phone' => $str('exec_phone', 40),
        'exec_email' => $str('exec_email', 160), 'exec_bank' => $str('exec_bank', 200),
        'exec_bik' => preg_replace('/\D/', '', $str('exec_bik', 20)),
        'exec_account' => preg_replace('/\D/', '', $str('exec_account', 30)),
        'exec_corr' => preg_replace('/\D/', '', $str('exec_corr', 30)),
        'prepay_pct' => $int('prepay_pct', 0, 100, 100),
        'pay_days' => $int('pay_days', 1, 90, 3),
        'deadline_type' => ($_POST['deadline_type'] ?? 'days') === 'date' ? 'date' : 'days',
        'deadline_days' => $int('deadline_days', 1, 365, 3),
        'deadline_date' => $str('deadline_date', 10),
        'accept_days' => $int('accept_days', 1, 60, 3),
        'warranty_days' => $int('warranty_days', 0, 365, 14),
        'edits_rounds' => $int('edits_rounds', 0, 20, 2),
        'extra' => $str('extra', 2000),
    ];
    if (!in_array($d['prepay_pct'], [0, 30, 50, 100], true)) $d['prepay_pct'] = 100;
    $price = str_replace([' ', ','], ['', '.'], $str('price', 30));
    $d['price'] = $price;
    $d['price_kop'] = (int)round(((float)$price) * 100);
    return $d;
}

function ctr_validate(array $d): array
{
    $err = [];
    if ($d['num'] === '') $err[] = 'Укажите номер договора.';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d['doc_date']) || strtotime($d['doc_date']) === false) $err[] = 'Некорректная дата договора.';
    if ($d['city'] === '') $err[] = 'Укажите город заключения договора.';
    if (!isset(ctr_service_types()[$d['service_type']])) $err[] = 'Выберите тип услуги.';
    if ($d['service_name'] === '') $err[] = 'Укажите название услуги / сайта.';
    if ($d['price_kop'] <= 0) $err[] = 'Укажите стоимость услуги больше нуля.';
    if (!isset(ctr_client_types()[$d['client_type']])) $err[] = 'Выберите статус заказчика.';
    if ($d['client_name'] === '') $err[] = $d['client_type'] === 'ooo' ? 'Укажите название компании.' : 'Укажите ФИО заказчика.';
    $ct = $d['client_type'];
    if ($ct === 'ooo') {
        if (!ctr_inn_valid($d['client_inn']) || strlen($d['client_inn']) !== 10) $err[] = 'ИНН ООО — 10 цифр, проверьте контрольную сумму.';
        if (!ctr_ogrn_valid($d['client_ogrn'], false)) $err[] = 'ОГРН — 13 цифр, проверьте номер.';
        if ($d['client_kpp'] !== '' && !preg_match('/^\d{9}$/', $d['client_kpp'])) $err[] = 'КПП — 9 цифр.';
        if ($d['client_signer'] === '') $err[] = 'Укажите, кто подписывает со стороны ООО (ФИО директора).';
    } elseif ($ct === 'ip') {
        if (!ctr_inn_valid($d['client_inn']) || strlen($d['client_inn']) !== 12) $err[] = 'ИНН ИП — 12 цифр, проверьте контрольную сумму.';
        if (!ctr_ogrn_valid($d['client_ogrn'], true)) $err[] = 'ОГРНИП — 15 цифр, проверьте номер.';
    } elseif ($ct === 'npd') {
        if (!ctr_inn_valid($d['client_inn']) || strlen($d['client_inn']) !== 12) $err[] = 'ИНН самозанятого — 12 цифр, проверьте контрольную сумму.';
    } elseif ($d['client_inn'] !== '' && (!ctr_inn_valid($d['client_inn']) || strlen($d['client_inn']) !== 12)) {
        $err[] = 'ИНН физлица — 12 цифр (или оставьте поле пустым).';
    }
    if ($d['exec_name'] === '') $err[] = 'Укажите ваше ФИО (исполнитель).';
    if (!ctr_inn_valid($d['exec_inn']) || strlen($d['exec_inn']) !== 12) $err[] = 'Ваш ИНН — 12 цифр, проверьте контрольную сумму.';
    if ($d['exec_bik'] !== '' && !preg_match('/^\d{9}$/', $d['exec_bik'])) $err[] = 'БИК — 9 цифр.';
    if ($d['exec_account'] !== '' && !preg_match('/^\d{20}$/', $d['exec_account'])) $err[] = 'Номер счёта — 20 цифр.';
    if ($d['exec_corr'] !== '' && !preg_match('/^\d{20}$/', $d['exec_corr'])) $err[] = 'Корр. счёт — 20 цифр.';
    if ($d['deadline_type'] === 'date' && (strtotime($d['deadline_date']) === false || $d['deadline_date'] === '')) $err[] = 'Укажите дату срока исполнения.';
    if ($d['client_email'] !== '' && !filter_var($d['client_email'], FILTER_VALIDATE_EMAIL)) $err[] = 'Email заказчика указан с ошибкой.';
    if ($d['exec_email'] !== '' && !filter_var($d['exec_email'], FILTER_VALIDATE_EMAIL)) $err[] = 'Ваш email указан с ошибкой.';
    return $err;
}

$errors = [];
$data = ctr_form_data($row);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    csrf_check();
    if ($id > 0 && ctr_signature_row($id)) {
        flash('Договор уже подписан клиентом — менять его текст нельзя: подпись и протокол относятся к подписанной версии. Создайте новый договор, если нужны другие условия.', 'err');
        redirect('/admin/contract?id=' . $id . '&view=1');
    }
    $data = ctr_collect();
    $errors = ctr_validate($data);
    if (!$errors) {
        $now = date('Y-m-d H:i:s');
        $cols = ['num','doc_date','city','service_type','service_name','service_desc','site_url',
            'client_type','client_name','client_inn','client_kpp','client_ogrn','client_address','client_signer','client_basis',
            'client_passport','client_email','client_phone','exec_name','exec_inn','exec_address','exec_phone','exec_email',
            'exec_bank','exec_bik','exec_account','exec_corr','price_kop','prepay_pct','pay_days','deadline_type',
            'deadline_days','deadline_date','accept_days','warranty_days','edits_rounds','extra'];
        $vals = [];
        foreach ($cols as $col) $vals[$col] = $data[$col];
        $vals['updated_at'] = $now;
        // подпись исполнителя (необязательная замена)
        if (!empty($_FILES['signature']['name'])) {
            $upErr = null;
            $path = handle_image_upload('signature', $upErr);
            if ($path) set_setting('ctr_signature', $path);
            elseif ($upErr) $errors[] = 'Подпись: ' . $upErr;
        }
        if (!$errors) {
            if ($row) {
                $set = implode(', ', array_map(fn($c) => "$c = ?", array_keys($vals)));
                $st = db()->prepare("UPDATE contracts SET $set WHERE id = ?");
                $st->execute([...array_values($vals), $id]);
            } else {
                $vals['created_at'] = $now;
                $ph = implode(', ', array_fill(0, count($vals), '?'));
                $st = db()->prepare('INSERT INTO contracts (' . implode(', ', array_keys($vals)) . ") VALUES ($ph)");
                $st->execute(array_values($vals));
                $id = (int)db()->lastInsertId();
            }
            if (!empty($_POST['remember_exec'])) ctr_remember_exec($data);
            $c = ctr_find($id);
            try {
                [$pdf, $docx] = ctr_generate_files($c);
                db()->prepare('UPDATE contracts SET file_pdf = ?, file_docx = ? WHERE id = ?')->execute([$pdf, $docx, $id]);
                flash($row ? 'Договор обновлён, файлы PDF и Word пересозданы.' : 'Договор сформирован и сохранён в папку /dogovora/.');
                redirect('/admin/contract?id=' . $id . '&view=1');
            } catch (Throwable $e) {
                $errors[] = 'Договор сохранён, но файлы не создались: ' . $e->getMessage() . '. Проверьте права на папку /dogovora/ и наличие шрифтов в /assets/fonts/.';
            }
        }
    }
}

/* ---------- просмотр договора ---------- */
if ($row && isset($_GET['view']) && !$errors) {
    $blocks = ctr_blocks($row);
    $sigUrl = '';
    $sp = ctr_signature_path();
    if ($sp) $sigUrl = '/' . ltrim(str_replace(dirname(__DIR__), '', $sp), '/');
    admin_header('Договор № ' . $row['num'], 'contracts');
    ?>
    <div class="panel">
        <div class="panel-head">
            <h3>Договор № <?= e($row['num']) ?> <span class="muted">от <?= e(ctr_ru_date($row['doc_date'])) ?></span></h3>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <?php if (!ctr_signature_row((int)$row['id'])): ?>
                    <a class="btn btn-ghost btn-sm" href="/admin/contract?id=<?= (int)$row['id'] ?>">✎ Редактировать</a>
                <?php endif; ?>
                <a class="btn btn-ghost btn-sm" href="/sign?id=<?= (int)$row['id'] ?>" target="_blank" rel="noopener">Страница подписания</a>
                <a class="btn btn-ghost btn-sm" href="/admin/contract-file.php?id=<?= (int)$row['id'] ?>&fmt=pdf" target="_blank" rel="noopener">Открыть PDF</a>
                <a class="btn btn-primary btn-sm" href="/admin/contract-file.php?id=<?= (int)$row['id'] ?>&fmt=pdf&dl=1">⬇ PDF</a>
                <a class="btn btn-primary btn-sm" href="/admin/contract-file.php?id=<?= (int)$row['id'] ?>&fmt=docx&dl=1">⬇ Word</a>
            </div>
        </div>
        <p class="hint">Файлы на сервере: <code>/dogovora/<?= e($row['file_pdf']) ?></code> и <code>/dogovora/<?= e($row['file_docx']) ?></code>. Ниже — предпросмотр содержимого; скачанные файлы выглядят как документ А4.</p>
        <?php $sg = ctr_signature_row((int)$row['id']); ?>
        <?php if ($sg): ?>
            <div class="flash ok" style="margin-bottom:14px;display:flex;gap:12px;align-items:center;flex-wrap:wrap">
                <span><b>Подписан клиентом.</b> <?= e((string)$sg['method'] === 'pes' ? 'Простая электронная подпись' : 'Скан с собственноручной подписью') ?> · <?= e(ctr_sign_dt((string)$sg['signed_at'])) ?> · <?= e((string)$sg['signer_name']) ?></span>
                <?php if ((string)$sg['signer_email'] !== ''): ?><span style="opacity:.75"><?= e((string)$sg['signer_email']) ?></span><?php endif; ?>
                <?php if ((string)$sg['method'] === 'scan' && (string)$sg['scan_file'] !== ''): ?>
                    <a class="btn btn-ghost btn-sm" href="/admin/contract-file.php?id=<?= (int)$row['id'] ?>&type=scan&dl=1">Скачать скан</a>
                <?php endif; ?>
                <span style="font-family:monospace;font-size:10px;opacity:.6;word-break:break-all">SHA-256: <?= e((string)$sg['doc_hash']) ?></span>
            </div>
        <?php else: ?>
            <div class="flash warn" style="margin-bottom:14px">
                <b>Клиент ещё не подписал.</b> Отправьте договор в чат по заказу — клиент подпишет на странице
                <a href="/sign?id=<?= (int)$row['id'] ?>" target="_blank" rel="noopener">/sign?id=<?= (int)$row['id'] ?></a>:
                кодом из письма (ПЭП) или сканом с бумаги. После подписания PDF обновится автоматически.
            </div>
        <?php endif; ?>
        <div class="ctr-paper">
            <?php foreach ($blocks as $b): ?>
                <?php if ($b['t'] === 'row'): ?>
                    <div class="ctr-row"><span><?= e($b['l']) ?></span><span><?= e($b['r']) ?></span></div>
                <?php elseif ($b['t'] === 'title'): ?>
                    <h2 class="ctr-title"><?= e($b['text']) ?></h2>
                <?php elseif ($b['t'] === 'sub'): ?>
                    <div class="ctr-sub"><?= e($b['text']) ?></div>
                <?php elseif ($b['t'] === 'h'): ?>
                    <h3 class="ctr-h"><?= e($b['text']) ?></h3>
                <?php elseif ($b['t'] === 'p'): ?>
                    <p class="ctr-p <?= !empty($b['indent']) ? 'ind' : '' ?>"><?= e($b['text']) ?></p>
                <?php elseif ($b['t'] === 'cols'): ?>
                    <div class="ctr-cols">
                        <div><?php foreach ($b['l'] as $ln): ?><div class="ctr-cl"><?= e($ln) ?: '&nbsp;' ?></div><?php endforeach; ?></div>
                        <div>
                            <?php $last = count($b['r']) - 1; foreach ($b['r'] as $i => $ln): ?>
                                <?php if ($i === $last && $sigUrl !== ''): ?><img class="ctr-sig" src="<?= e($sigUrl) ?>" alt="Подпись исполнителя"><?php endif; ?>
                                <div class="ctr-cl"><?= e($ln) ?: '&nbsp;' ?></div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php elseif ($b['t'] === 'pagebreak'): ?>
                    <hr class="ctr-pb">
                <?php elseif ($b['t'] === 'img'): ?>
                    <?php if (!empty($b['path']) && is_file((string)$b['path'])): ?>
                        <div class="ctr-imgwrap"><img class="ctr-img" src="/admin/contract-file.php?id=<?= (int)$row['id'] ?>&type=scan" alt="Скан подписанного листа"></div>
                    <?php endif; ?>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </div>
    <style>
    .ctr-paper{background:#fff;color:#16161c;border-radius:10px;padding:48px 52px;font-family:'PT Serif',Georgia,'Times New Roman',serif;font-size:14.5px;line-height:1.5;max-width:860px;margin:0 auto;box-shadow:0 20px 60px -30px rgba(0,0,0,.7)}
    .ctr-row{display:flex;justify-content:space-between;margin-bottom:18px}
    .ctr-title{text-align:center;font-size:17px;font-weight:700;margin:0 0 2px;font-family:inherit}
    .ctr-sub{text-align:center;margin-bottom:20px}
    .ctr-h{text-align:center;font-size:14.5px;font-weight:700;margin:18px 0 8px;font-family:inherit}
    .ctr-p{margin:0 0 7px;text-align:justify}
    .ctr-p.ind{text-indent:1.25cm}
    .ctr-cols{display:grid;grid-template-columns:1fr 1fr;gap:24px;margin-top:10px;font-size:13px}
    .ctr-cl{margin-bottom:3px;overflow-wrap:anywhere}
    .ctr-cols>div>.ctr-cl:first-child{font-weight:700}
    .ctr-sig{display:block;width:120px;max-width:60%;margin:4px 0 2px}
    .ctr-pb{border:0;border-top:1px dashed #c9c9d4;margin:26px 0}
    .ctr-imgwrap{text-align:center;margin:10px 0}
    .ctr-img{max-width:100%;max-height:760px;border:1px solid #e3e3ea;border-radius:4px}
    @media(max-width:720px){.ctr-paper{padding:26px 20px}.ctr-cols{grid-template-columns:1fr}}
    </style>
    <?php
    admin_footer();
    exit;
}

/* ---------- форма конструктора ---------- */
$products = all_products();
admin_header($row ? 'Договор № ' . $row['num'] . ' — редактирование' : 'Новый договор', 'contracts');
$v = fn(string $k): string => e((string)($data[$k] ?? ''));
$sel = fn(string $k, string $val): string => (string)($data[$k] ?? '') === $val ? ' selected' : '';
?>
<?php if ($errors): ?>
<div class="flash warn" style="margin-bottom:16px">
    <b>Проверьте поля:</b>
    <ul style="margin:6px 0 0 18px"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
</div>
<?php endif; ?>

<?php $signedCtr = $row ? ctr_signature_row((int)$row['id']) : null; ?>
<?php if ($signedCtr): ?>
<div class="flash warn" style="margin-bottom:16px">
    <b>Договор подписан клиентом — редактирование заблокировано.</b>
    Подпись и протокол относятся к подписанной версии документа, поэтому менять текст нельзя.
    Если нужны другие условия — создайте новый договор. <a href="/admin/contract?id=<?= (int)$row['id'] ?>&view=1">Открыть подписанный документ</a>.
</div>
<?php endif; ?>
<form method="post" enctype="multipart/form-data" id="ctrForm">
<?= csrf_field() ?>
<input type="hidden" name="action" value="save">
<input type="hidden" name="id" value="<?= $id ?>">

<div class="panel">
    <div class="panel-head"><h3>1. Услуга и договор</h3><span class="muted">что продаём</span></div>
    <div class="fld">
        <span>Тип договора</span>
        <select name="service_type" id="svcType">
            <?php foreach (ctr_service_types() as $k => $label): ?>
            <option value="<?= $k ?>"<?= $sel('service_type', $k) ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <p class="hint" id="svcHint"></p>
    <?php if ($products): ?>
    <div class="fld">
        <span>Подставить из каталога (необязательно)</span>
        <select id="prodPick">
            <option value="">— заполнить вручную —</option>
            <?php foreach ($products as $p): ?>
            <option value="<?= (int)$p['id'] ?>" data-name="<?= e($p['title']) ?>" data-price="<?= (int)$p['price'] ?>"><?= e($p['title']) ?> · <?= money((int)$p['price']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php endif; ?>
    <div class="fld-row">
        <div class="fld"><span>Номер договора</span><input type="text" name="num" maxlength="40" value="<?= $v('num') ?>" required></div>
        <div class="fld"><span>Дата договора</span><input type="date" name="doc_date" value="<?= $v('doc_date') ?>" required></div>
        <div class="fld"><span>Город заключения</span><input type="text" name="city" maxlength="120" value="<?= $v('city') ?>" placeholder="Москва" required></div>
    </div>
    <div class="fld"><span>Название услуги / сайта</span><input type="text" name="service_name" maxlength="255" value="<?= $v('service_name') ?>" placeholder="COFFEE LAB — сайт кофейни" required></div>
    <div class="fld"><span>Состав и характеристики (п. 1.2 договора)</span><textarea name="service_desc" maxlength="4000" placeholder="Одностраничный сайт: 5 секций, адаптивная вёрстка, форма заявки, подключение домена и хостинга…"><?= $v('service_desc') ?></textarea></div>
    <div class="fld"><span>Ссылка на демо / материалы (необязательно)</span><input type="text" name="site_url" maxlength="255" value="<?= $v('site_url') ?>" placeholder="https://up.aura-assistant.ru/demo/coffee/"></div>
</div>

<div class="panel">
    <div class="panel-head"><h3>2. Заказчик</h3><span class="muted">с кем заключаем договор</span></div>
    <div class="fld">
        <span>Статус заказчика</span>
        <select name="client_type" id="clientType">
            <?php foreach (ctr_client_types() as $k => $label): ?>
            <option value="<?= $k ?>"<?= $sel('client_type', $k) ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div data-ct="ooo ip npd fiz" class="fld"><span data-ct-label>ФИО заказчика</span><input type="text" name="client_name" maxlength="255" value="<?= $v('client_name') ?>" placeholder="Иванов Иван Иванович" required></div>
    <div data-ct="ooo" class="fld-row">
        <div class="fld"><span>Кто подписывает (ФИО директора)</span><input type="text" name="client_signer" maxlength="160" value="<?= $v('client_signer') ?>" placeholder="Иванов Иван Иванович"></div>
        <div class="fld"><span>Действует на основании</span><input type="text" name="client_basis" maxlength="160" value="<?= $v('client_basis') ?>" placeholder="Устава"></div>
    </div>
    <div class="fld-row">
        <div data-ct="ooo ip npd fiz" class="fld"><span>ИНН <i data-ct-innhint></i></span><input type="text" name="client_inn" maxlength="12" inputmode="numeric" value="<?= $v('client_inn') ?>" placeholder="123456789012"></div>
        <div data-ct="ooo" class="fld"><span>КПП (необязательно)</span><input type="text" name="client_kpp" maxlength="9" inputmode="numeric" value="<?= $v('client_kpp') ?>"></div>
        <div data-ct="ooo ip" class="fld"><span data-ct-ogrn>ОГРН / ОГРНИП</span><input type="text" name="client_ogrn" maxlength="15" inputmode="numeric" value="<?= $v('client_ogrn') ?>"></div>
    </div>
    <div data-ct="fiz" class="fld"><span>Паспорт (необязательно)</span><input type="text" name="client_passport" maxlength="255" value="<?= $v('client_passport') ?>" placeholder="серия 0000 № 000000, выдан …"></div>
    <div data-ct="ooo ip npd fiz" class="fld"><span data-ct-addr>Адрес регистрации / юридический адрес (необязательно)</span><input type="text" name="client_address" maxlength="400" value="<?= $v('client_address') ?>"></div>
    <div class="fld-row">
        <div class="fld"><span>Email заказчика (необязательно)</span><input type="email" name="client_email" maxlength="160" value="<?= $v('client_email') ?>"></div>
        <div class="fld"><span>Телефон заказчика (необязательно)</span><input type="text" name="client_phone" maxlength="40" value="<?= $v('client_phone') ?>"></div>
    </div>
    <p class="hint">Контакты заказчика используются в договоре для юридически значимой переписки (п. 9.2) и передачи чека НПД.</p>
</div>

<div class="panel">
    <div class="panel-head"><h3>3. Исполнитель — вы (самозанятый)</h3><span class="muted">подставляется автоматически</span></div>
    <div class="fld-row">
        <div class="fld"><span>Ваше ФИО</span><input type="text" name="exec_name" maxlength="160" value="<?= $v('exec_name') ?>" placeholder="Плотников Никита …" required></div>
        <div class="fld"><span>Ваш ИНН (12 цифр)</span><input type="text" name="exec_inn" maxlength="12" inputmode="numeric" value="<?= $v('exec_inn') ?>" required></div>
    </div>
    <div class="fld-row">
        <div class="fld"><span>Адрес (необязательно)</span><input type="text" name="exec_address" maxlength="400" value="<?= $v('exec_address') ?>"></div>
        <div class="fld"><span>Телефон (необязательно)</span><input type="text" name="exec_phone" maxlength="40" value="<?= $v('exec_phone') ?>"></div>
        <div class="fld"><span>Email</span><input type="email" name="exec_email" maxlength="160" value="<?= $v('exec_email') ?>"></div>
    </div>
    <div class="fld-row">
        <div class="fld"><span>Банк (необязательно)</span><input type="text" name="exec_bank" maxlength="200" value="<?= $v('exec_bank') ?>" placeholder="АО «ТБанк»"></div>
        <div class="fld"><span>БИК</span><input type="text" name="exec_bik" maxlength="9" inputmode="numeric" value="<?= $v('exec_bik') ?>"></div>
    </div>
    <div class="fld-row">
        <div class="fld"><span>Счёт получателя (20 цифр)</span><input type="text" name="exec_account" maxlength="20" inputmode="numeric" value="<?= $v('exec_account') ?>"></div>
        <div class="fld"><span>Корр. счёт</span><input type="text" name="exec_corr" maxlength="20" inputmode="numeric" value="<?= $v('exec_corr') ?>"></div>
    </div>
    <div class="fld-row" style="align-items:center">
        <div class="fld">
            <span>Ваша подпись для договоров (PNG/JPG, необязательно — заменить текущую)</span>
            <input type="file" name="signature" accept="image/png,image/jpeg,image/webp">
        </div>
        <?php $sp = ctr_signature_path(); if ($sp): ?>
        <div class="fld"><span>Текущая подпись</span><img src="/<?= e(ltrim(str_replace(dirname(__DIR__), '', $sp), '/')) ?>" alt="Подпись" style="max-width:150px;max-height:70px;background:#fff;border-radius:8px;padding:6px"></div>
        <?php endif; ?>
    </div>
    <label style="display:flex;gap:10px;align-items:center;font-size:13.5px;color:var(--mut);cursor:pointer">
        <input type="checkbox" name="remember_exec" value="1" checked style="width:auto"> Запомнить мои реквизиты и город — подставлять в следующие договоры
    </label>
</div>

<div class="panel">
    <div class="panel-head"><h3>4. Цена, оплата и сроки</h3><span class="muted">существенные условия</span></div>
    <div class="fld-row">
        <div class="fld"><span>Стоимость, ₽</span><input type="text" name="price" inputmode="decimal" value="<?= $v('price') ?>" placeholder="15000" required></div>
        <div class="fld"><span>Предоплата</span>
            <select name="prepay_pct">
                <option value="100"<?= $sel('prepay_pct', '100') ?>>100% — полная предоплата</option>
                <option value="50"<?= $sel('prepay_pct', '50') ?>>50% — аванс + остаток после приёмки</option>
                <option value="30"<?= $sel('prepay_pct', '30') ?>>30% — аванс + остаток после приёмки</option>
                <option value="0"<?= $sel('prepay_pct', '0') ?>>0% — постоплата после приёмки</option>
            </select>
        </div>
        <div class="fld"><span>Срок оплаты, раб. дней</span><input type="number" name="pay_days" min="1" max="90" value="<?= $v('pay_days') ?>"></div>
    </div>
    <div class="fld-row">
        <div class="fld"><span>Срок исполнения</span>
            <select name="deadline_type" id="dlType">
                <option value="days"<?= $sel('deadline_type', 'days') ?>>В днях от оплаты/подписания</option>
                <option value="date"<?= $sel('deadline_type', 'date') ?>>Конкретная дата</option>
            </select>
        </div>
        <div class="fld" id="dlDays"><span>Календарных дней</span><input type="number" name="deadline_days" min="1" max="365" value="<?= $v('deadline_days') ?>"></div>
        <div class="fld" id="dlDate"><span>Дата сдачи</span><input type="date" name="deadline_date" value="<?= $v('deadline_date') ?>"></div>
    </div>
    <div class="fld-row">
        <div class="fld"><span>Приёмка, раб. дней</span><input type="number" name="accept_days" min="1" max="60" value="<?= $v('accept_days') ?>"></div>
        <div class="fld"><span>Гарантия, кал. дней (0 — без гарантии)</span><input type="number" name="warranty_days" min="0" max="365" value="<?= $v('warranty_days') ?>"></div>
        <div class="fld" id="roundsFld"><span>Раундов правок в цене</span><input type="number" name="edits_rounds" min="0" max="20" value="<?= $v('edits_rounds') ?>"></div>
    </div>
    <div class="fld"><span>Особые условия (необязательно, п. 9.6)</span><textarea name="extra" maxlength="2000" placeholder="Например: перенос на хостинг заказчика входит в цену; исходники передаются через Яндекс.Диск…"><?= $v('extra') ?></textarea></div>
    <p class="hint">Сумма прописью, НДС-оговорка НПД, неустойки, приёмка, переход исключительных прав и факсимиле вашей подписи проставляются в документе автоматически.</p>
    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:6px">
        <button type="submit" class="btn btn-primary"<?= $signedCtr ? ' disabled' : '' ?>><?= $row ? 'Сохранить и пересоздать файлы' : 'Сформировать договор' ?></button>
        <a class="btn btn-ghost" href="/admin/contracts">Отмена</a>
    </div>
</div>
</form>

<script>
(function () {
    var ct = document.getElementById('clientType');
    var st = document.getElementById('svcType');
    var dl = document.getElementById('dlType');
    var pick = document.getElementById('prodPick');
    var hints = {
        sale: 'Договор отчуждения исключительного права: передача готового сайта «как есть» + полные права заказчику (ст. 1234, 1285 ГК РФ).',
        adapt: 'Договор возмездного оказания услуг: адаптация готового сайта под заказчика + права на результат (ст. 779, 1296 ГК РФ).',
        custom: 'Договор авторского заказа: разработка сайта с нуля по заданию заказчика + отчуждение исключительного права (ст. 1288, 1234 ГК РФ).'
    };
    function syncClient() {
        var v = ct.value;
        document.querySelectorAll('[data-ct]').forEach(function (el) {
            el.style.display = el.getAttribute('data-ct').split(' ').indexOf(v) >= 0 ? '' : 'none';
        });
        var lbl = document.querySelector('[data-ct-label]');
        if (lbl) lbl.textContent = v === 'ooo' ? 'Название компании (ООО)' : 'ФИО заказчика';
        var inp = document.querySelector('input[name=client_name]');
        if (inp) inp.placeholder = v === 'ooo' ? 'Ромашка' : 'Иванов Иван Иванович';
        var og = document.querySelector('[data-ct-ogrn]');
        if (og) og.textContent = v === 'ip' ? 'ОГРНИП (15 цифр)' : 'ОГРН (13 цифр)';
        var ih = document.querySelector('[data-ct-innhint]');
        if (ih) ih.textContent = v === 'ooo' ? '(10 цифр)' : v === 'fiz' ? '(12 цифр, необязательно)' : '(12 цифр)';
        var ad = document.querySelector('[data-ct-addr]');
        if (ad) ad.textContent = v === 'ooo' ? 'Юридический адрес (необязательно)' : 'Адрес регистрации (необязательно)';
    }
    function syncSvc() {
        document.getElementById('svcHint').textContent = hints[st.value] || '';
        document.getElementById('roundsFld').style.display = st.value === 'sale' ? 'none' : '';
    }
    function syncDl() {
        document.getElementById('dlDays').style.display = dl.value === 'days' ? '' : 'none';
        document.getElementById('dlDate').style.display = dl.value === 'date' ? '' : 'none';
    }
    ct.addEventListener('change', syncClient);
    st.addEventListener('change', syncSvc);
    dl.addEventListener('change', syncDl);
    if (pick) pick.addEventListener('change', function () {
        var o = pick.options[pick.selectedIndex];
        if (!o.value) return;
        document.querySelector('input[name=service_name]').value = o.dataset.name;
        document.querySelector('input[name=price]').value = o.dataset.price;
    });
    syncClient(); syncSvc(); syncDl();
})();
</script>
<?php admin_footer(); ?>
