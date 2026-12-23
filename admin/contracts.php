<?php
declare(strict_types=1);
require_once __DIR__ . '/partials.php';
require_once dirname(__DIR__) . '/lib/contracts.php';
require_admin();
ctr_schema();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    csrf_check();
    $delId = (int)($_POST['id'] ?? 0);
    ctr_delete($delId);
    flash('Договор №' . $delId . ' удалён вместе с файлами PDF и Word.', 'warn');
    redirect('/admin/contracts');
}

$all = ctr_all();
$sum = 0;
foreach ($all as $c) $sum += (int)$c['price_kop'];
$svcLabels = ctr_service_types();
$ctLabels = ctr_client_types();

admin_header('Договора', 'contracts');
?>
<div class="panel">
    <div class="panel-head">
        <h3>Все договора <span class="muted">(<?= count($all) ?>)</span></h3>
        <a class="btn btn-primary btn-sm" href="/admin/contract">+ Новый договор</a>
    </div>
    <p class="hint" style="margin:-8px 0 16px">
        Конструктор юридических договоров: продажа готового сайта, адаптация, разработка с нуля.
        Всего на сумму <b><?= money((int)round($sum / 100)) ?></b>.
        Файлы PDF и Word создаются автоматически и хранятся на сервере в папке <code>/dogovora/</code> (закрыта от прямого доступа).
    </p>

    <?php if (!$all): ?>
        <div class="empty-adm">
            <span>§</span>
            <p>Договоров пока нет. Заполните конструктор — и получите готовый договор по закону РФ с вашей подписью, суммой прописью, переходом прав на сайт и скачиванием в PDF или Word.</p>
            <a class="btn btn-primary" href="/admin/contract">Создать первый договор</a>
        </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="tbl">
            <thead><tr>
                <th>Договор</th><th>Заказчик</th><th>Услуга</th><th>Сумма</th><th>Срок</th><th style="text-align:right">Файлы и действия</th>
            </tr></thead>
            <tbody>
            <?php foreach ($all as $c): ?>
                <tr>
                    <td>
                        <?php $sg = ctr_signature_row((int)$c['id']); ?>
                        <a class="td-title" href="/admin/contract?id=<?= (int)$c['id'] ?>&view=1"><b>№ <?= e($c['num']) ?></b></a>
                        <div class="td-sub"><?= e(ctr_ru_date($c['doc_date'], false)) ?> · <?= e($c['city']) ?></div>
                        <div class="td-sub" style="margin-top:4px">
                            <?php if ($sg): ?>
                                <span style="color:#34d399;font-weight:700">✓ Подписан</span>
                                · <?= (string)$sg['method'] === 'pes' ? 'ЭП' : 'скан' ?>
                                · <?= e(date('d.m.Y', strtotime((string)$sg['signed_at']) ?: time())) ?>
                            <?php else: ?>
                                <span style="opacity:.6">Не подписан</span>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td>
                        <?= e(mb_strimwidth((string)$c['client_name'], 0, 42, '…')) ?>
                        <div class="td-sub"><?= e($ctLabels[$c['client_type']] ?? $c['client_type']) ?><?php if ($c['client_inn'] !== ''): ?> · ИНН <?= e($c['client_inn']) ?><?php endif; ?></div>
                    </td>
                    <td class="td-item">
                        <?= e(mb_strimwidth((string)$c['service_name'], 0, 46, '…')) ?>
                        <div class="td-sub"><?= e($svcLabels[$c['service_type']] ?? $c['service_type']) ?></div>
                    </td>
                    <td><b><?= e(ctr_money_fmt((int)$c['price_kop'])) ?></b><div class="td-sub">аванс <?= (int)$c['prepay_pct'] ?>%</div></td>
                    <td>
                        <?php if ($c['deadline_type'] === 'date' && $c['deadline_date'] !== ''): ?>
                            <?= e(ctr_ru_date($c['deadline_date'], false)) ?>
                        <?php else: ?>
                            <?= (int)$c['deadline_days'] ?> <?= ctr_plural((int)$c['deadline_days'], 'день', 'дня', 'дней') ?>
                        <?php endif; ?>
                    </td>
                    <td class="td-actions">
                        <a class="btn btn-ghost btn-sm" href="/admin/contract-file.php?id=<?= (int)$c['id'] ?>&fmt=pdf&dl=1" title="Скачать PDF">PDF</a>
                        <a class="btn btn-ghost btn-sm" href="/admin/contract-file.php?id=<?= (int)$c['id'] ?>&fmt=docx&dl=1" title="Скачать Word">Word</a>
                        <a class="btn btn-ghost btn-sm" href="/admin/contract?id=<?= (int)$c['id'] ?>">✎</a>
                        <form method="post" data-confirm="Удалить договор № <?= e($c['num']) ?> и его файлы PDF/Word?" style="display:inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                            <button type="submit" class="btn btn-ghost btn-sm" title="Удалить">✕</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<div class="panel">
    <div class="panel-head"><h3>Как это работает</h3></div>
    <ul class="tips">
        <li><b>Юридическая сила.</b> Документ содержит все существенные условия (предмет, цена, сроки, переход исключительных прав) и ссылки на ГК РФ и 422-ФЗ о НПД. Силу он приобретает после подписания обеими сторонами: ваша подпись (факсимиле, п. 9.3 договора) уже проставлена, заказчик подписывает со своей стороны — на бумаге или в ответном письме/сообщении (п. 9.2).</li>
        <li><b>Чек НПД.</b> После получения оплаты сформируйте чек в «Мой налог» и отправьте заказчику — это обязанность самозанятого (ст. 14 422-ФЗ), она зафиксирована в п. 2.5 договора.</li>
        <li><b>Реквизиты.</b> Ваши данные запоминаются и подставляются в каждый следующий договор. ИНН/ОГРН проверяются по контрольным суммам — опечатка не пройдёт.</li>
        <li><b>Файлы.</b> Каждый договор сохраняется в <code>/dogovora/</code> в PDF и DOCX; скачивание — только через админку. При редактировании договора файлы пересоздаются.</li>
    </ul>
</div>
<?php admin_footer(); ?>
