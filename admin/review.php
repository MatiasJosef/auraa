<?php
declare(strict_types=1);
require_once __DIR__ . '/partials.php';
require_admin();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$editing = $id > 0;
$r = $editing ? find_review($id) : null;
if ($editing && !$r) { flash('Отзыв не найден.', 'err'); redirect('/admin/reviews.php'); }

$val = [
    'author'      => $r['author'] ?? '',
    'text'        => $r['text'] ?? '',
    'rating'      => $r['rating'] ?? 5,
    'link'        => $r['link'] ?? '',
    'review_date' => $r['review_date'] ?? date('Y-m-d'),
    'sort'        => $r['sort'] ?? 0,
    'is_active'   => $r['is_active'] ?? 1,
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $val['author']      = trim((string)($_POST['author'] ?? ''));
    $val['text']        = trim((string)($_POST['text'] ?? ''));
    $val['rating']      = max(1, min(5, (int)($_POST['rating'] ?? 5)));
    $val['link']        = trim((string)($_POST['link'] ?? ''));
    $val['review_date'] = trim((string)($_POST['review_date'] ?? ''));
    $val['sort']        = (int)($_POST['sort'] ?? 0);
    $val['is_active']   = isset($_POST['is_active']) ? 1 : 0;

    if ($val['author'] === '' || mb_strlen($val['author']) > 120) $errors[] = 'Имя автора обязательно (до 120 символов).';
    if ($val['text'] === '' || mb_strlen($val['text']) > 2000)    $errors[] = 'Текст отзыва обязателен (до 2000 символов).';
    if ($val['link'] !== '' && !preg_match('#^https?://#i', $val['link'])) $errors[] = 'Ссылка на отзыв должна начинаться с https://';
    if ($val['review_date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $val['review_date'])) $errors[] = 'Дата — в формате ГГГГ-ММ-ДД.';

    if (!$errors) {
        $fields = [$val['author'], $val['text'], $val['rating'], $val['link'], $val['review_date'], $val['is_active'], $val['sort']];
        if ($editing) {
            $fields[] = $id;
            db()->prepare('UPDATE reviews SET author=?, text=?, rating=?, link=?, review_date=?, is_active=?, sort=? WHERE id=?')->execute($fields);
            flash('Отзыв обновлён ✦');
        } else {
            $fields[] = date('Y-m-d H:i:s');
            db()->prepare('INSERT INTO reviews (author, text, rating, link, review_date, is_active, sort, created_at) VALUES (?,?,?,?,?,?,?,?)')->execute($fields);
            flash('Отзыв добавлен ✦');
        }
        redirect('/admin/reviews.php');
    }
}

admin_header($editing ? 'Редактировать отзыв' : 'Новый отзыв', 'reviews');
?>

<?php if ($errors): ?>
<div class="flash err"><b>Проверьте поля:</b><br><?= implode('<br>', array_map('e', $errors)) ?></div>
<?php endif; ?>

<div class="panel">
    <div class="panel-head"><h3><?= $editing ? 'Редактирование отзыва' : 'Новый отзыв' ?></h3><span class="muted">скопируйте отзыв из группы ВКонтакте</span></div>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <div class="fld-row">
            <label class="fld"><span>Автор (имя или ник)</span><input type="text" name="author" maxlength="120" required value="<?= e($val['author']) ?>" placeholder="Анна К."></label>
            <div class="fld"><span>Оценка</span>
                <select name="rating">
                    <?php for ($i = 5; $i >= 1; $i--): ?><option value="<?= $i ?>" <?= (int)$val['rating'] === $i ? 'selected' : '' ?>><?= str_repeat('★', $i) ?> (<?= $i ?>)</option><?php endfor; ?>
                </select>
            </div>
        </div>
        <label class="fld"><span>Текст отзыва</span><textarea name="text" rows="6" maxlength="2000" required placeholder="Скопируйте текст отзыва из группы…"><?= e($val['text']) ?></textarea></label>
        <div class="fld-row">
            <label class="fld"><span>Ссылка на оригинал (необязательно)</span><input type="text" name="link" value="<?= e($val['link']) ?>" placeholder="https://vk.com/wall-…_…"></label>
            <label class="fld"><span>Дата отзыва</span><input type="date" name="review_date" value="<?= e($val['review_date']) ?>"></label>
        </div>
        <div class="fld-row">
            <label class="fld"><span>Порядок (меньше = выше)</span><input type="number" name="sort" value="<?= (int)$val['sort'] ?>"></label>
            <label class="fld checkbox"><input type="checkbox" name="is_active" <?= $val['is_active'] ? 'checked' : '' ?>><span>Показывать на сайте</span></label>
        </div>
        <p class="hint">Публикуйте отзывы с разрешения автора. Ссылка на оригинальный пост в ВК повышает доверие.</p>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary"><?= $editing ? 'Сохранить' : 'Добавить отзыв' ?></button>
            <a class="btn btn-ghost" href="/admin/reviews.php">Отмена</a>
        </div>
    </form>
</div>

<?php admin_footer(); ?>
