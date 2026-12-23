<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/account.php';
require_once __DIR__ . '/lib/account_ui.php';
require_once __DIR__ . '/lib/contracts.php';
require_once __DIR__ . '/lib/chat.php';
require_once __DIR__ . '/lib/materials.php';

acc_boot();
ctr_schema();
mat_schema();

$user     = acc_require_user();
$isDev    = acc_is_dev($user);
$role     = acc_user_role($user);
$hasAdmin = acc_has_admin_access($user);

$purchases = acc_purchases_of((int)$user['id']);
$stats     = acc_purchase_stats((int)$user['id']);
chat_schema();
chat_sync_purchases((int)$user['id']);
$chatThreads  = chat_threads_of_user((int)$user['id']);
$chatActive   = array_values(array_filter($chatThreads, static fn(array $t): bool => (int)$t['archived'] === 0));
$chatArchived = array_values(array_filter($chatThreads, static fn(array $t): bool => (int)$t['archived'] === 1));
$chatUnread   = chat_unread_client_total((int)$user['id']);
$chatByPurchase = [];
foreach ($chatThreads as $ct) {
    $chatByPurchase[(int)$ct['purchase_id']] = (int)$ct['id'];
}
$notice    = trim(acc_setting('accounts_notice', ''));
$myMaterials = mat_issue_by_user((int)$user['id']);

acc_page_start([
    'title'  => 'Личный кабинет',
    'active' => 'account',
    'desc'   => 'Покупки и материалы в личном кабинете aura•sites.',
]);
?>
<div class="acc-wrap">
    <?php acc_alerts(); ?>

    <section class="acc-profile">
        <div class="acc-avatar" aria-hidden="true"><?= acc_avatar_inner($user) ?></div>
        <div class="acc-profile-main">
            <h1 class="acc-profile-name"><?= acc_h($user['name'] !== '' ? (string)$user['name'] : 'Мой аккаунт') ?></h1>
            <div class="acc-profile-mail"><?= acc_h((string)$user['email']) ?></div>
            <div class="acc-profile-meta">
                <span class="acc-chip acc-id-chip">
                    ID <?= (int)$user['id'] ?>
                    <button type="button" class="acc-copy" data-copy="<?= (int)$user['id'] ?>" title="Скопировать ID" aria-label="Скопировать ID"><?= acc_icon('copy', 13) ?></button>
                </span>
                <span class="acc-chip"><?= acc_icon('calendar', 14) ?> с <?= acc_h(acc_date((string)$user['created_at'])) ?></span>
                <?php if ($isDev): ?>
                    <span class="acc-chip acc-chip--admin"><?= acc_icon('shield', 14) ?> профиль разработчика</span>
                <?php elseif ($role): ?>
                    <span class="acc-chip acc-chip--role" title="Роль в команде aura•sites"><?= acc_icon('shield', 14) ?> <?= acc_h((string)$role['name']) ?></span>
                <?php endif; ?>
                <?= acc_biz_chips($user) ?>
            </div>
        </div>
        <div class="acc-profile-actions">
            <?php if ($hasAdmin): ?>
                <a class="btn btn-primary btn-sm" href="/login?next=/admin/"><?= acc_icon('settings', 15) ?> Админ-панель</a>
            <?php endif; ?>
            <?php if (chat_enabled()): ?><a class="btn btn-ghost btn-sm" href="/account#chats"><?= acc_icon('chat', 15) ?> Чаты<?php if ($chatUnread): ?> <b class="acc-chat-badge"><?= (int)$chatUnread ?></b><?php endif; ?></a><?php endif; ?>
            <a class="btn btn-ghost btn-sm" href="/settings_lk"><?= acc_icon('settings', 15) ?> Настройки</a>
            <a class="btn btn-ghost btn-sm" href="/demos/">Каталог</a>
        </div>
    </section>

    <?php if ($notice !== ''): ?>
        <div class="acc-notice">
            <span class="acc-alert-ico"><?= acc_icon('spark', 18) ?></span>
            <div><?= nl2br(acc_h($notice)) ?></div>
        </div>
    <?php endif; ?>

    <section class="acc-stats" aria-label="Сводка по покупкам">
        <div class="acc-stat">
            <span class="acc-stat-ico"><?= acc_icon('bag', 19) ?></span>
            <div>
                <b><?= (int)$stats['count'] ?></b>
                <span><?= (int)$stats['count'] === 1 ? 'покупка' : ((int)$stats['count'] >= 2 && (int)$stats['count'] <= 4 ? 'покупки' : 'покупок') ?></span>
            </div>
        </div>
        <div class="acc-stat">
            <span class="acc-stat-ico"><?= acc_icon('spark', 19) ?></span>
            <div>
                <b><?= acc_h(acc_money($stats['total'])) ?></b>
                <span>общая сумма</span>
            </div>
        </div>
        <div class="acc-stat">
            <span class="acc-stat-ico"><?= acc_icon('calendar', 19) ?></span>
            <div>
                <b><?= $stats['last'] !== '' ? acc_h(acc_date($stats['last'])) : '—' ?></b>
                <span>последняя покупка</span>
            </div>
        </div>
    </section>


    <?php if ($myMaterials): ?>
    <section class="acc-chat-sec" id="materials" aria-label="Мои материалы">
        <div class="acc-sec-head">
            <h2>Мои материалы</h2>
            <span class="acc-count"><?= count($myMaterials) ?> шт.</span>
        </div>
        <div class="acc-list">
            <?php foreach ($myMaterials as $mi):
                $miUsed = (string)$mi['status'] === 'used';
            ?>
                <article class="acc-purchase" style="cursor:default">
                    <div class="acc-p-ico"><?= acc_icon('download', 19) ?></div>
                    <div class="acc-p-main">
                        <p class="acc-p-title"><?= acc_h((string)$mi['mat_title']) ?></p>
                        <div class="acc-p-meta">
                            <span><?= acc_icon('calendar', 13) ?> <?= acc_h(acc_date((string)$mi['created_at'])) ?></span>
                            <span><?= acc_h(mat_size((int)$mi['mat_size'])) ?></span>
                            <span class="acc-badge"><?= $miUsed ? 'скачано' : 'готов к скачиванию' ?></span>
                        </div>
                    </div>
                    <div class="acc-p-actions">
                        <a class="btn btn-primary btn-sm" href="<?= acc_h(mat_issue_url($mi)) ?>">Открыть</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <p class="acc-small acc-muted" style="margin-top:12px">На странице материала нужно ввести одноразовый код — его пришлёт менеджер в чате.</p>
    </section>
    <?php endif; ?>

    <?php if (chat_enabled()): ?>
    <section class="acc-chat-sec" id="chats" aria-label="Чаты по заказам">
        <div class="acc-sec-head">
            <h2>Чаты по заказам</h2>
            <span class="acc-count"><?= count($chatActive) ?> активных · <?= count($chatArchived) ?> в архиве</span>
        </div>

        <?php if (!$chatThreads): ?>
            <div class="acc-empty">
                <div class="acc-empty-ico"><?= acc_icon('chat', 24) ?></div>
                <h3>Здесь появятся чаты по вашим заказам</h3>
                <p>Как только у вас появится покупка, мы откроем чат по заказу: там будут статусы, материалы, договор и ход работы в реальном времени.</p>
                <div class="acc-actions">
                    <a class="btn btn-primary" href="/demos/">Выбрать сайт</a>
                </div>
            </div>
        <?php else: ?>
            <div class="ch-list">
                <?php foreach ($chatActive as $ct):
                    $cu = chat_unread_client((int)$ct['id']);
                    $clate = chat_is_late($ct);
                    ?>
                    <a class="ch-row" href="/chat?id=<?= (int)$ct['id'] ?>">
                        <span class="ch-row-ava"><?= acc_icon('chat', 18) ?></span>
                        <span class="ch-row-main">
                            <span class="ch-row-title"><?= acc_h((string)$ct['title']) ?></span>
                            <span class="ch-row-meta">
                                <span class="ch-pill st-<?= acc_h((string)$ct['status']) ?>"><?= acc_h(order_status_label((string)$ct['status'])) ?></span>
                                <span><?= acc_h(chat_preview((int)$ct['id'], 'client')) ?></span>
                                <?php if ($clate): ?><span class="ch-meta is-late">дедлайн просрочен</span><?php endif; ?>
                            </span>
                        </span>
                        <?php if ($cu > 0): ?><span class="ch-unread"><?= (int)$cu ?></span><?php endif; ?>
                        <span class="ch-row-go" aria-hidden="true">›</span>
                    </a>
                <?php endforeach; ?>
                <?php if (!$chatActive): ?>
                    <div class="acc-empty" style="padding:26px">
                        <p>Активных чатов нет — все заказы завершены. Прошлые переписки сохранены ниже.</p>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($chatArchived): ?>
                <details class="ch-archive" id="chats-archive">
                    <summary>Прошлые чаты · <?= count($chatArchived) ?></summary>
                    <div class="ch-list">
                        <?php foreach ($chatArchived as $ct): ?>
                            <a class="ch-row" href="/chat?id=<?= (int)$ct['id'] ?>">
                                <span class="ch-row-ava"><?= acc_icon('check', 17) ?></span>
                                <span class="ch-row-main">
                                    <span class="ch-row-title"><?= acc_h((string)$ct['title']) ?></span>
                                    <span class="ch-row-meta">
                                        <span class="ch-pill st-done">архив</span>
                                        <span>чат закрыт · <?= acc_h(ru_date((string)$ct['updated_at'])) ?></span>
                                    </span>
                                </span>
                                <span class="ch-row-go" aria-hidden="true">›</span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php endif; ?>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <section class="acc-purchases-wide" aria-label="Мои покупки">
        <div class="acc-sec-head">
            <h2>Мои покупки</h2>
            <span class="acc-count"><?= count($purchases) ?> <?= count($purchases) === 1 ? 'запись' : (count($purchases) >= 2 && count($purchases) <= 4 ? 'записи' : 'записей') ?></span>
        </div>

        <?php if (!$purchases): ?>
            <div class="acc-empty">
                <div class="acc-empty-ico"><?= acc_icon('gift', 24) ?></div>
                <h3>Пока пусто — но это поправимо</h3>
                <p>Выберите готовый сайт в каталоге или напишите мне про свой. После оплаты я добавлю покупку в кабинет по вашему ID — она появится здесь автоматически.</p>
                <div class="acc-actions">
                    <a class="btn btn-primary" href="/demos/">Выбрать сайт</a>
                    <?php if (vk_url() !== ''): ?>
                        <a class="btn btn-ghost" href="<?= acc_h(vk_url()) ?>" target="_blank" rel="noopener">Написать мне</a>
                    <?php endif; ?>
                </div>
                <p class="acc-small acc-muted" style="margin-top:16px">Ваш ID для добавления покупки: <b>#<?= (int)$user['id'] ?></b></p>
            </div>
        <?php else: ?>
            <div class="acc-list">
                <?php foreach ($purchases as $purchase):
                    $access   = acc_safe_link((string)$purchase['access_url']);
                    $install  = trim((string)($purchase['install_note'] ?? ''));
                    $ctrId    = (int)($purchase['contract_id'] ?? 0);
                    $contract = $ctrId > 0 ? ctr_find($ctrId) : null;
                    $hasMat   = $access !== '' || $install !== '' || $contract !== null;
                    ?>
                    <article class="acc-purchase" data-mat-open="accMatTpl-<?= (int)$purchase['id'] ?>" data-mat-title="<?= acc_h((string)$purchase['title']) ?>" role="button" tabindex="0" aria-haspopup="dialog" title="Нажмите, чтобы открыть информацию о покупке">
                        <div class="acc-p-ico"><?= acc_icon('bag', 19) ?></div>
                        <div class="acc-p-main">
                            <p class="acc-p-title"><?= acc_h((string)$purchase['title']) ?></p>
                            <div class="acc-p-meta">
                                <span><?= acc_icon('calendar', 13) ?> <?= acc_h(acc_date((string)$purchase['purchased_at'])) ?></span>
                                <?php if (trim((string)$purchase['order_no']) !== ''): ?>
                                    <span class="acc-p-order">№ <?= acc_h((string)$purchase['order_no']) ?></span>
                                <?php endif; ?>
                                <?php if (isset($chatByPurchase[(int)$purchase['id']])): ?>
                                    <a class="acc-chat-inline" href="/chat?id=<?= (int)$chatByPurchase[(int)$purchase['id']] ?>"><?= acc_icon('chat', 12) ?> Чат</a>
                                <?php endif; ?>
                                <span class="acc-badge <?= acc_h(acc_status_class((string)$purchase['status'])) ?>"><?= acc_h(acc_status_label((string)$purchase['status'])) ?></span>
                            </div>
                            <?php if (trim((string)$purchase['details']) !== ''): ?>
                                <div class="acc-p-details"><?= nl2br(acc_h((string)$purchase['details'])) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="acc-p-actions">
                            <span class="acc-p-amount"><?= acc_h(acc_money((float)$purchase['amount'])) ?></span>
                            <span class="acc-p-more" aria-hidden="true">›</span>
                        </div>
                        <template id="accMatTpl-<?= (int)$purchase['id'] ?>">
                                    <div class="acc-mat">
                                        <?php if ($access !== ''): ?>
                                            <div class="acc-mat-block">
                                                <div class="acc-mat-label"><?= acc_icon('download', 15) ?> Файлы сайта</div>
                                                <a class="btn btn-primary acc-mat-link" href="<?= acc_h($access) ?>" target="_blank" rel="noopener">
                                                    <?= acc_icon('external', 15) ?> Скачать материалы
                                                </a>
                                                <div class="acc-mat-url"><?= acc_h($access) ?></div>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ($install !== ''): ?>
                                            <div class="acc-mat-block">
                                                <div class="acc-mat-label"><?= acc_icon('spark', 15) ?> Инструкция по установке</div>
                                                <div class="acc-mat-text"><?= nl2br(acc_h($install)) ?></div>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ($contract): ?>
                                            <div class="acc-mat-block">
                                                <div class="acc-mat-label"><?= acc_icon('shield', 15) ?> Договор № <?= acc_h((string)$contract['num']) ?> от <?= acc_h(acc_date((string)$contract['doc_date'])) ?></div>
                                                <div class="acc-mat-docs">
                                                    <a class="btn btn-ghost btn-sm" href="/contract?id=<?= $ctrId ?>&amp;fmt=pdf" target="_blank" rel="noopener"><?= acc_icon('download', 14) ?> PDF</a>
                                                    <a class="btn btn-ghost btn-sm" href="/contract?id=<?= $ctrId ?>&amp;fmt=docx" target="_blank" rel="noopener"><?= acc_icon('download', 14) ?> Word</a>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!$hasMat): ?>
                                            <div class="acc-mat-block">
                                                <div class="acc-mat-label"><?= acc_icon('gift', 15) ?> Материалы пока в работе</div>
                                                <div class="acc-mat-text">Ссылка на файлы, инструкция по установке и договор появятся здесь, как только будут готовы. Если ждёте их дольше обычного — напишите мне.</div>
                                            </div>
                                        <?php endif; ?>
                                        <p class="acc-mat-note">Если что-то не открывается или остались вопросы — напишите мне, помогу.</p>
                                    </div>
                        </template>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php if ($purchases): ?>
<div class="acc-modal" id="accMatModal" hidden>
    <div class="acc-modal-backdrop" data-mat-close></div>
    <div class="acc-modal-card" role="dialog" aria-modal="true" aria-labelledby="accMatTitle">
        <div class="acc-modal-head">
            <h3 id="accMatTitle">Материалы</h3>
            <button type="button" class="acc-modal-x" data-mat-close aria-label="Закрыть">×</button>
        </div>
        <div class="acc-modal-body" id="accMatBody"></div>
    </div>
</div>
<?php endif; ?>
<?php acc_page_end(); ?>
