<?php
declare(strict_types=1);
require_once __DIR__ . '/partials.php';
require_once dirname(__DIR__) . '/lib/catalog.php';
require_admin();
catalog_pages_schema();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$editing = $id > 0;
$p = $editing ? find_product($id) : null;
if ($editing && !$p) { flash('Товар не найден.', 'err'); redirect('/admin/products.php'); }

$val = [
    'title'      => $p['title'] ?? '',
    'category'   => $p['category'] ?? '',
    'badge'      => $p['badge'] ?? '',
    'short_desc' => $p['short_desc'] ?? '',
    'description'=> $p['description'] ?? '',
    'features'   => $p['features'] ?? '',
    'price'      => $p['price'] ?? '',
    'old_price'  => $p['old_price'] ?? '',
    'demo_url'   => $p['demo_url'] ?? '',
    'image'      => $p['image'] ?? '',
    'is_active'  => $p['is_active'] ?? 1,
    'sort'       => $p['sort'] ?? 0,
    'slug'       => $p['slug'] ?? '',
    'promo'      => $p['promo'] ?? '',
    'details'    => $p['details'] ?? '',
    'gallery'    => $p['gallery'] ?? '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($val as $k => $v) {
        if (in_array($k, ['is_active'], true)) continue;
        $val[$k] = trim((string)($_POST[$k] ?? ''));
    }
    $val['is_active'] = isset($_POST['is_active']) ? 1 : 0;
    if ($val['category'] === '__custom__') $val['category'] = trim((string)($_POST['category_custom'] ?? ''));
    if ($val['badge'] === '__custom__')    $val['badge']    = trim((string)($_POST['badge_custom'] ?? ''));
    if (mb_strlen($val['category']) > 64) $errors[] = 'Категория — до 64 символов.';
    if (mb_strlen($val['badge']) > 40)    $errors[] = 'Бейдж — до 40 символов.';

    if ($val['title'] === '' || mb_strlen($val['title']) > 160) $errors[] = 'Название обязательно (до 160 символов).';
    if ($val['price'] === '' || !ctype_digit($val['price']))    $errors[] = 'Цена должна быть целым числом (например, 1490).';
    if ($val['short_desc'] !== '' && mb_strlen($val['short_desc']) > 255) $errors[] = 'Короткое описание — до 255 символов.';
    if ($val['demo_url'] !== '' && !preg_match('#^(https?://|/)#i', $val['demo_url'])) {
        $errors[] = 'Демо-ссылка: полный адрес https://… или путь от корня сайта, например /demo/moy-sayt/.';
    }
    $oldPrice = null;
    if ($val['old_price'] !== '') {
        if (!ctype_digit($val['old_price'])) $errors[] = 'Старая цена должна быть целым числом.';
        elseif ((int)$val['old_price'] > (int)$val['price']) $oldPrice = (int)$val['old_price'];
        // если старая цена не выше текущей — скидки нет, просто игнорируем
    }
    $sort = (int)($val['sort'] ?: 0);

    // картинка: новый файл → или ссылка/путь → или оставляем текущую
    $uploadErr = null;
    $uploaded = handle_image_upload('image_file', $uploadErr);
    if ($uploadErr) $errors[] = $uploadErr;
    $image = $val['image'];
    if ($uploaded) {
        $image = $uploaded;
    } elseif (!empty($_POST['image_url'])) {
        $iu = trim((string)$_POST['image_url']);
        if (!preg_match('#^(https?://|/|uploads/)#i', $iu)) $errors[] = 'Ссылка на картинку: https://… или путь uploads/…';
        else $image = $iu;
    }
    if ($image === '') $errors[] = 'Добавьте картинку: загрузите файл или укажите ссылку.';

    // --- страница шаблона: адрес, акция, галерея ---
    $slugBase = $val['slug'] !== '' ? product_slugify($val['slug']) : product_slugify($val['title']);
    $val['slug'] = unique_product_slug($slugBase, $id);
    if (mb_strlen($val['promo']) > 255) $errors[] = 'Акция — до 255 символов.';
    $gallery = json_decode((string)$val['gallery'], true);
    if (!is_array($gallery)) $gallery = [];
    $gallery = array_values(array_filter($gallery, 'is_string'));
    $remove = array_map('intval', (array)($_POST['gallery_remove'] ?? []));
    $gallery = array_values(array_filter($gallery, static fn($img, $k) => !in_array($k, $remove, true), ARRAY_FILTER_USE_BOTH));
    foreach (handle_gallery_uploads('gallery_files', $errors) as $up) $gallery[] = $up;
    foreach (preg_split('/\r?\n/', (string)($_POST['gallery_urls'] ?? '')) ?: [] as $u) {
        $u = trim($u);
        if ($u === '') continue;
        if (!preg_match('#^(https?://|/|uploads/)#i', $u)) { $errors[] = 'Галерея: ссылка https://… или путь uploads/…'; continue; }
        $gallery[] = $u;
    }
    $gallery = array_values(array_unique($gallery));
    $val['gallery'] = $gallery ? json_encode($gallery, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';

    if (!$errors) {
        $fields = [
            $val['title'], mb_substr($val['category'], 0, 64), mb_substr($val['short_desc'], 0, 255),
            $val['description'], $val['features'], (int)$val['price'], $oldPrice,
            $val['demo_url'], $image, mb_substr($val['badge'], 0, 40), $val['is_active'], $sort, $val['slug'], $val['promo'], $val['details'], $val['gallery'],
        ];
        if ($editing) {
            $fields[] = $id;
            db()->prepare('UPDATE products SET title=?, category=?, short_desc=?, description=?, features=?, price=?, old_price=?, demo_url=?, image=?, badge=?, is_active=?, sort=?, slug=?, promo=?, details=?, gallery=? WHERE id=?')
                ->execute($fields);
            flash('Изменения сохранены ✦');
        } else {
            $fields[] = date('Y-m-d H:i:s');
            db()->prepare('INSERT INTO products (title, category, short_desc, description, features, price, old_price, demo_url, image, badge, is_active, sort, slug, promo, details, gallery, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute($fields);
            flash('Сайт добавлен на витрину ✦');
        }
        redirect('/admin/products.php');
    }
    $val['image'] = $image;
}

$catOpts = category_options();
$badgeOpts = badge_options();
$catIsCustom = $val['category'] !== '' && !in_array($val['category'], $catOpts, true);
$badgeIsCustom = $val['badge'] !== '' && !in_array($val['badge'], $badgeOpts, true);
admin_header($editing ? 'Редактирование сайта' : 'Новый сайт', 'products');
?>

<?php if ($errors): ?>
<div class="flash err"><b>Проверьте поля:</b><br><?= implode('<br>', array_map('e', $errors)) ?></div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" class="product-form">
    <?= csrf_field() ?>
    <?php if ($editing): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>

    <div class="form-cols">
        <div class="panel">
            <div class="panel-head"><h3>О сайте</h3></div>

            <label class="fld">
                <span>Название *</span>
                <input type="text" name="title" maxlength="160" required value="<?= e($val['title']) ?>" placeholder="COFFEE LAB — кофейня">
            </label>

            <div class="fld-row">
                <label class="fld">
                    <span>Категория</span>
                    <select name="category" class="js-custom-select" data-custom="categoryCustom">
                        <option value="">— Без категории —</option>
                        <?php foreach ($catOpts as $c): ?>
                        <option value="<?= e($c) ?>" <?= $val['category'] === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                        <?php endforeach; ?>
                        <option value="__custom__" <?= $catIsCustom ? 'selected' : '' ?>>✎ Свой вариант…</option>
                    </select>
                    <input type="text" name="category_custom" id="categoryCustom" class="custom-input<?= $catIsCustom ? '' : ' hidden' ?>" maxlength="64" value="<?= $catIsCustom ? e($val['category']) : '' ?>" placeholder="Своя категория">
                </label>
                <label class="fld">
                    <span>Бейдж</span>
                    <select name="badge" class="js-custom-select" data-custom="badgeCustom">
                        <option value="">— Без бейджа —</option>
                        <?php foreach ($badgeOpts as $b): ?>
                        <option value="<?= e($b) ?>" <?= $val['badge'] === $b ? 'selected' : '' ?>><?= e($b) ?></option>
                        <?php endforeach; ?>
                        <option value="__custom__" <?= $badgeIsCustom ? 'selected' : '' ?>>✎ Свой вариант…</option>
                    </select>
                    <input type="text" name="badge_custom" id="badgeCustom" class="custom-input<?= $badgeIsCustom ? '' : ' hidden' ?>" maxlength="40" value="<?= $badgeIsCustom ? e($val['badge']) : '' ?>" placeholder="Свой бейдж">
                </label>
            </div>
            <p class="hint">Списки категорий и бейджей редактируются в <a href="/admin/settings.php#lists">настройках</a>. «Свой вариант» — если нужного нет в списке.</p>

            <label class="fld">
                <span>Короткое описание (для карточки)</span>
                <input type="text" name="short_desc" maxlength="255" value="<?= e($val['short_desc']) ?>" placeholder="Тёплый лендинг для кофейни: меню, атмосфера и контакты.">
            </label>

            <label class="fld">
                <span>Полное описание (в окне товара)</span>
                <textarea name="description" rows="5" placeholder="Абзацы разделяйте пустой строкой"><?= e($val['description']) ?></textarea>
            </label>

            <label class="fld">
                <span>Что входит — каждый пункт с новой строки</span>
                <textarea name="features" rows="5" placeholder="Адаптив под телефон&#10;Меню с ценами&#10;Плавные анимации"><?= e($val['features']) ?></textarea>
            </label>
        </div>

        <div class="form-side">
            <div class="panel">
                <div class="panel-head"><h3>Обложка</h3></div>
                <div class="img-preview" id="imgPreview">
                    <?php if ($val['image'] !== ''): ?>
                        <img src="<?= e(image_url($val['image'])) ?>" alt="" id="imgPreviewImg">
                    <?php else: ?>
                        <span id="imgPreviewEmpty">✦<br>картинка сайта</span>
                    <?php endif; ?>
                </div>
                <?php if ($val['image'] !== '' && !preg_match('#^https?://#i', $val['image'])): ?>
                <button type="button" class="btn btn-ghost btn-sm crop-current" id="cropCoverBtn" data-src="<?= e(image_url($val['image'])) ?>">✂ Кадрировать текущее фото</button>
                <?php endif; ?>
                <label class="fld">
                    <span>Загрузить файл (JPG/PNG/WEBP/GIF, до <?= (int)cfg()['upload_max_mb'] ?> МБ)</span>
                    <input type="file" name="image_file" accept="image/jpeg,image/png,image/webp,image/gif" id="imageFile">
                </label>
                <p class="hint">После выбора файла откроется кадрирование: потяните рамку под нужный размер — фото само встанет на сайте как надо.</p>
                <label class="fld">
                    <span>…или ссылка / путь к картинке</span>
                    <input type="text" name="image_url" placeholder="https://… или uploads/seed/coffee.jpg">
                </label>
                <input type="hidden" name="image" value="<?= e($val['image']) ?>">
            </div>
            <div class="panel">
                <div class="panel-head"><h3>Страница шаблона</h3></div>
                <label class="fld">
                    <span>Адрес страницы (латиница, дефисы)</span>
                    <input type="text" name="slug" maxlength="190" value="<?= e($val['slug']) ?>" placeholder="master-pro">
                </label>
                <p class="hint">Пусто — соберу адрес из названия автоматически. Страница будет доступна по адресу <code>/shablon-<?= e($val['slug'] !== '' ? $val['slug'] : 'адрес') ?></code> и в каталоге <code>/demos/</code>.</p>
                <label class="fld">
                    <span>Акция / спецпредложение (показывается на странице)</span>
                    <input type="text" name="promo" maxlength="255" value="<?= e($val['promo']) ?>" placeholder="Скидка 20% до конца месяца">
                </label>
                <label class="fld">
                    <span>Подробное описание (для страницы шаблона)</span>
                    <textarea name="details" rows="7" placeholder="Абзацы разделяйте пустой строкой. Пусто — возьмётся полное описание из карточки."><?= e($val['details']) ?></textarea>
                </label>
            </div>

            <div class="panel">
                <div class="panel-head"><h3>Галерея (доп. фото)</h3></div>
                <?php $gal = json_decode((string)$val['gallery'], true); if (!is_array($gal)) $gal = []; ?>
                <?php if ($gal): ?>
                <div class="gal-grid">
                    <?php foreach ($gal as $gi => $gimg): ?>
                    <label class="gal-item">
                        <img src="<?= e(image_url($gimg)) ?>" alt="" loading="lazy">
                        <?php if (!preg_match('#^https?://#i', $gimg)): ?>
                        <button type="button" class="crop-gal-btn" data-src="<?= e(image_url($gimg)) ?>" data-index="<?= $gi ?>" title="Кадрировать это фото">✂</button>
                        <?php endif; ?>
                        <span><input type="checkbox" name="gallery_remove[]" value="<?= $gi ?>"> убрать</span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <label class="fld">
                    <span>Добавить фото (можно несколько сразу)</span>
                    <input type="file" name="gallery_files[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple>
                </label>
                <label class="fld">
                    <span>…или ссылки, каждая с новой строки</span>
                    <textarea name="gallery_urls" rows="3" placeholder="uploads/seed/coffee.jpg&#10;https://…"></textarea>
                </label>
                <input type="hidden" name="gallery" value="<?= e($val['gallery']) ?>">
                <p class="hint">Первым на странице показывается обложка, затем эти фото. Отметьте «убрать», чтобы удалить фото при сохранении.</p>
            </div>


            <div class="panel">
                <div class="panel-head"><h3>Цена и скидка</h3></div>
                <div class="fld-row">
                    <label class="fld">
                        <span>Цена, ₽ *</span>
                        <input type="number" name="price" min="0" step="1" required value="<?= e((string)$val['price']) ?>" id="priceInput" placeholder="1490">
                    </label>
                    <label class="fld">
                        <span>Старая цена, ₽</span>
                        <input type="number" name="old_price" min="0" step="1" value="<?= e((string)$val['old_price']) ?>" id="oldPriceInput" placeholder="2490">
                    </label>
                </div>
                <p class="pct-preview" id="pctPreview"></p>
                <p class="hint">Старая цена выше текущей = на витрине зачёркнутая цена и бейдж скидки. Пусто или ниже — скидки нет.</p>
            </div>

            <div class="panel">
                <div class="panel-head"><h3>Демо и показ</h3></div>
                <label class="fld">
                    <span>Демо-ссылка</span>
                    <input type="text" name="demo_url" value="<?= e($val['demo_url']) ?>" placeholder="/demo/moy-sayt/ или https://…">
                </label>
                <p class="hint">Живой сайт кладите в папку <code>/demo/</code> на хостинге — например, <code>/demo/coffee/</code>.</p>
                <div class="fld-row">
                    <label class="fld checkbox">
                        <input type="checkbox" name="is_active" <?= (int)$val['is_active'] ? 'checked' : '' ?>>
                        <span>Показывать на витрине</span>
                    </label>
                    <label class="fld">
                        <span>Порядок (меньше — выше)</span>
                        <input type="number" name="sort" step="1" value="<?= e((string)$val['sort']) ?>">
                    </label>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary btn-lg"><?= $editing ? 'Сохранить изменения' : 'Добавить на витрину' ?></button>
                <a class="btn btn-ghost" href="/admin/products.php">Отмена</a>
                <?php if ($editing): ?>
                    <a class="btn btn-ghost" href="/#site-<?= $id ?>" target="_blank" rel="noopener">Как выглядит ↗</a>
                    <a class="btn btn-ghost" href="<?= e(product_url($p)) ?>" target="_blank" rel="noopener">Страница ↗</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</form>

<style>
.gal-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:14px}
.gal-item{position:relative;border:1px solid rgba(255,255,255,.12);border-radius:10px;overflow:hidden;cursor:pointer}
.gal-item img{display:block;width:100%;aspect-ratio:16/10;object-fit:cover}
.gal-item span{display:flex;align-items:center;gap:6px;padding:6px 8px;font-size:12px}
.crop-current{margin:0 0 12px}
.crop-gal-btn{position:absolute;top:6px;right:6px;z-index:2;width:28px;height:28px;border-radius:8px;background:rgba(8,8,15,.78);border:1px solid rgba(255,255,255,.28);color:#fff;font-size:14px;line-height:1;display:grid;place-items:center;cursor:pointer;transition:background .2s}
.crop-gal-btn:hover{background:rgba(139,92,246,.9)}
.crop-ov{position:fixed;inset:0;z-index:1000;background:rgba(5,5,12,.8);display:flex;align-items:center;justify-content:center;padding:16px}
.crop-ov[hidden]{display:none}
.crop-dlg{background:#14141f;border:1px solid #2c2c44;border-radius:16px;padding:18px;max-width:min(940px,100%);max-height:94vh;overflow:auto;color:#f2f2f8;box-shadow:0 40px 90px -30px rgba(0,0,0,.8)}
.crop-head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:10px;font-size:15px}
.crop-count{color:#8f8fb0;font-size:12.5px;max-width:55%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.crop-ratios{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px}
.crop-ratios button{padding:6px 12px;border-radius:999px;border:1px solid #34345a;background:transparent;color:#c9c9e2;font-size:12.5px;cursor:pointer;transition:border-color .2s,background .2s}
.crop-ratios button.on{border-color:#8b5cf6;background:rgba(139,92,246,.18);color:#fff}
.crop-stage{position:relative;margin:0 auto;overflow:hidden;border-radius:10px;background:#000;touch-action:none;user-select:none;-webkit-user-select:none}
.crop-img{display:block;width:100%;height:100%;pointer-events:none}
.crop-box{position:absolute;border:1.5px solid #fff;box-shadow:0 0 0 9999px rgba(4,4,10,.62);cursor:move}
.crop-grid{position:absolute;inset:0;pointer-events:none;background-image:linear-gradient(rgba(255,255,255,.25) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.25) 1px,transparent 1px);background-size:33.4% 33.4%}
.crop-box i{position:absolute;width:13px;height:13px;background:#fff;border:2px solid #8b5cf6;border-radius:4px}
.crop-box i[data-h="nw"]{left:-8px;top:-8px;cursor:nwse-resize}
.crop-box i[data-h="n"]{left:calc(50% - 6px);top:-8px;cursor:ns-resize}
.crop-box i[data-h="ne"]{right:-8px;top:-8px;cursor:nesw-resize}
.crop-box i[data-h="e"]{right:-8px;top:calc(50% - 6px);cursor:ew-resize}
.crop-box i[data-h="se"]{right:-8px;bottom:-8px;cursor:nwse-resize}
.crop-box i[data-h="s"]{left:calc(50% - 6px);bottom:-8px;cursor:ns-resize}
.crop-box i[data-h="sw"]{left:-8px;bottom:-8px;cursor:nesw-resize}
.crop-box i[data-h="w"]{left:-8px;top:calc(50% - 6px);cursor:ew-resize}
.crop-foot{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-top:14px;flex-wrap:wrap}
.crop-size{color:#8f8fb0;font-size:12.5px}
.crop-btns{display:flex;gap:10px}
.crop-hint{color:#7d7d9c;font-size:12px;margin-top:10px;line-height:1.55}
.crop-toast{position:fixed;left:50%;bottom:26px;transform:translateX(-50%);z-index:1100;background:#14141f;border:1px solid rgba(139,92,246,.55);color:#f2f2f8;padding:12px 18px;border-radius:12px;font-size:13px;box-shadow:0 20px 50px -18px rgba(0,0,0,.8);max-width:90vw}
</style>

<script>
/* Кадрирование фото товара: рамка любого размера + пресеты.
   Обрезка происходит в браузере (canvas), на сервер уходит уже готовый кадр. */
(function () {
  'use strict';
  if (typeof DataTransfer !== 'function' || !HTMLCanvasElement.prototype.toBlob) return;

  var coverInput = document.getElementById('imageFile');
  var galInput = document.querySelector('input[name="gallery_files[]"]');
  if (!coverInput && !galInput) return;

  var RATIOS = [['16:10 · карточка', 16 / 10], ['16:9', 16 / 9], ['4:3', 4 / 3], ['1:1', 1], ['Свободно', 0]];
  var MIN = 24, MAXOUT = 2400;

  var ov = document.createElement('div');
  ov.className = 'crop-ov';
  ov.hidden = true;
  ov.innerHTML =
    '<div class="crop-dlg" role="dialog" aria-modal="true" aria-label="Кадрирование фото">' +
    '<div class="crop-head"><b>✂ Кадрирование фото</b><span class="crop-count"></span></div>' +
    '<div class="crop-ratios"></div>' +
    '<div class="crop-stage"><img class="crop-img" alt="">' +
    '<div class="crop-box"><span class="crop-grid"></span>' +
    '<i data-h="nw"></i><i data-h="n"></i><i data-h="ne"></i><i data-h="e"></i><i data-h="se"></i><i data-h="s"></i><i data-h="sw"></i><i data-h="w"></i>' +
    '</div></div>' +
    '<div class="crop-foot"><span class="crop-size"></span><span class="crop-btns">' +
    '<button type="button" class="btn btn-ghost crop-skip">Без обрезки</button>' +
    '<button type="button" class="btn btn-primary crop-apply">Применить</button></span></div>' +
    '<p class="crop-hint">Тяните рамку или её углы. Пресет «16:10 · карточка» — формат фото на витрине, чтобы в карточках ничего не обрезалось. На странице шаблона кадр показывается целиком при любом соотношении сторон.</p>' +
    '</div>';
  document.body.appendChild(ov);

  var stage = ov.querySelector('.crop-stage');
  var imgEl = ov.querySelector('.crop-img');
  var boxEl = ov.querySelector('.crop-box');
  var sizeEl = ov.querySelector('.crop-size');
  var countEl = ov.querySelector('.crop-count');
  var ratiosEl = ov.querySelector('.crop-ratios');

  var ratio = 16 / 10;
  var natW = 0, natH = 0, dispW = 0, dispH = 0;
  var box = { x: 0, y: 0, w: 0, h: 0 };
  var queue = [], results = [], queueInput = null, cur = null, curUrl = null, drag = null;

  function clamp(v, a, b) { return Math.max(a, Math.min(b, v)); }

  RATIOS.forEach(function (r, i) {
    var b = document.createElement('button');
    b.type = 'button';
    b.textContent = r[0];
    if (i === 0) b.className = 'on';
    b.addEventListener('click', function () {
      ratio = r[1];
      ratiosEl.querySelectorAll('button').forEach(function (x) { x.classList.remove('on'); });
      b.classList.add('on');
      if (!cur || ratio <= 0) return;
      var cx = box.x + box.w / 2, cy = box.y + box.h / 2;
      var w = box.w, h = w / ratio;
      if (h > dispH) { h = dispH; w = h * ratio; }
      if (w > dispW) { w = dispW; h = w / ratio; }
      setBox({ x: clamp(cx - w / 2, 0, dispW - w), y: clamp(cy - h / 2, 0, dispH - h), w: w, h: h });
    });
    ratiosEl.appendChild(b);
  });

  function setBox(b) {
    b.w = clamp(b.w, MIN, dispW);
    b.h = clamp(b.h, MIN, dispH);
    b.x = clamp(b.x, 0, dispW - b.w);
    b.y = clamp(b.y, 0, dispH - b.h);
    box = b;
    boxEl.style.left = b.x + 'px';
    boxEl.style.top = b.y + 'px';
    boxEl.style.width = b.w + 'px';
    boxEl.style.height = b.h + 'px';
    var k = natW / dispW;
    sizeEl.textContent = 'Кадр: ' + Math.round(b.w * k) + '×' + Math.round(b.h * k) + ' px';
  }

  function toast(msg) {
    var t = document.createElement('div');
    t.className = 'crop-toast';
    t.textContent = msg;
    document.body.appendChild(t);
    setTimeout(function () { t.remove(); }, 4200);
  }

  function setInputFiles(input, files, append) {
    try {
      var dt = new DataTransfer();
      if (append) Array.prototype.forEach.call(input.files || [], function (f) { dt.items.add(f); });
      files.forEach(function (f) { dt.items.add(f); });
      input.__cropBusy = true;
      input.files = dt.files;
      input.dispatchEvent(new Event('change'));
      input.__cropBusy = false;
    } catch (e) {
      input.__cropBusy = false;
      toast('Браузер не поддержал замену файла — загрузите фото ещё раз.');
    }
  }

  function close() {
    ov.hidden = true;
    document.body.style.overflow = '';
    if (curUrl) { URL.revokeObjectURL(curUrl); curUrl = null; }
    cur = null;
    drag = null;
  }

  function finishQueue() {
    if (queueInput && results.some(Boolean)) setInputFiles(queueInput, results.filter(Boolean), false);
    queueInput = null;
    results = [];
    close();
  }

  function next() {
    if (queue.length) openJob(queue.shift());
    else finishQueue();
  }

  function skip() {
    if (!cur) return;
    if (cur.mode === 'new') { results[cur.idx] = cur.file; next(); }
    else close();
  }

  function openJob(job) {
    cur = job;
    countEl.textContent = job.mode === 'new'
      ? (job.total > 1 ? 'Фото ' + (job.idx + 1) + ' из ' + job.total + ' · ' : '') + job.file.name
      : 'Текущее фото товара';
    if (curUrl) { URL.revokeObjectURL(curUrl); curUrl = null; }
    var url = job.file ? URL.createObjectURL(job.file) : job.src;
    if (job.file) curUrl = url;
    imgEl.onload = function () {
      natW = imgEl.naturalWidth;
      natH = imgEl.naturalHeight;
      if (!natW || !natH) { skip(); return; }
      var maxW = Math.min(860, window.innerWidth - 72);
      var maxH = Math.max(220, window.innerHeight * 0.56);
      var k = Math.min(maxW / natW, maxH / natH, 1);
      dispW = Math.round(natW * k);
      dispH = Math.round(natH * k);
      stage.style.width = dispW + 'px';
      stage.style.height = dispH + 'px';
      var w, h;
      if (ratio > 0) {
        w = dispW * 0.86; h = w / ratio;
        if (h > dispH * 0.86) { h = dispH * 0.86; w = h * ratio; }
      } else { w = dispW * 0.86; h = dispH * 0.86; }
      setBox({ x: (dispW - w) / 2, y: (dispH - h) / 2, w: w, h: h });
      ov.hidden = false;
      document.body.style.overflow = 'hidden';
    };
    imgEl.onerror = function () { toast('Не удалось открыть фото.'); skip(); };
    imgEl.src = url;
  }

  function resizeBox(h, px, py, b) {
    var W = dispW, H = dispH, r = ratio;
    var x1 = b.x, y1 = b.y, x2 = b.x + b.w, y2 = b.y + b.h;
    var hasW = h.indexOf('w') > -1, hasE = h.indexOf('e') > -1;
    var hasN = h.indexOf('n') > -1, hasS = h.indexOf('s') > -1;
    if (hasW) x1 = Math.min(px, x2 - MIN);
    if (hasE) x2 = Math.max(px, x1 + MIN);
    if (hasN) y1 = Math.min(py, y2 - MIN);
    if (hasS) y2 = Math.max(py, y1 + MIN);
    var w = x2 - x1, hh = y2 - y1;
    if (r > 0) {
      if ((hasW || hasE) && (hasN || hasS)) {
        var availW = hasW ? x2 : W - x1;
        var availH = hasN ? y2 : H - y1;
        w = Math.max(MIN, Math.min(w, availW, availH * r));
        hh = w / r;
        if (hh < MIN) { hh = MIN; w = hh * r; }
        if (hasW) x1 = x2 - w;
        if (hasN) y1 = y2 - hh;
      } else if (hasW || hasE) {
        hh = w / r;
        if (hh > H) { hh = H; w = hh * r; if (hasW) x1 = x2 - w; }
        y1 = clamp(b.y + b.h / 2 - hh / 2, 0, H - hh);
      } else {
        w = hh * r;
        if (w > W) { w = W; hh = w / r; if (hasN) y1 = y2 - hh; }
        x1 = clamp(b.x + b.w / 2 - w / 2, 0, W - w);
      }
    }
    return { x: x1, y: y1, w: w, h: hh };
  }

  stage.addEventListener('pointerdown', function (e) {
    if (!cur) return;
    var h = e.target.getAttribute ? e.target.getAttribute('data-h') : null;
    var inBox = e.target === boxEl || boxEl.contains(e.target);
    if (!h && !inBox) return;
    e.preventDefault();
    var r = stage.getBoundingClientRect();
    drag = { mode: h || 'move', sx: e.clientX - r.left, sy: e.clientY - r.top, b: { x: box.x, y: box.y, w: box.w, h: box.h } };
    try { stage.setPointerCapture(e.pointerId); } catch (err) {}
  });
  stage.addEventListener('pointermove', function (e) {
    if (!drag) return;
    var r = stage.getBoundingClientRect();
    var px = clamp(e.clientX - r.left, 0, dispW);
    var py = clamp(e.clientY - r.top, 0, dispH);
    var b = drag.b;
    if (drag.mode === 'move') {
      setBox({ x: clamp(b.x + px - drag.sx, 0, dispW - b.w), y: clamp(b.y + py - drag.sy, 0, dispH - b.h), w: b.w, h: b.h });
    } else {
      setBox(resizeBox(drag.mode, px, py, b));
    }
  });
  ['pointerup', 'pointercancel'].forEach(function (ev) { stage.addEventListener(ev, function () { drag = null; }); });

  ov.querySelector('.crop-skip').addEventListener('click', skip);
  ov.addEventListener('click', function (e) { if (e.target === ov) skip(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !ov.hidden) skip(); });

  ov.querySelector('.crop-apply').addEventListener('click', function () {
    if (!cur) return;
    var k = natW / dispW;
    var sx = Math.round(box.x * k), sy = Math.round(box.y * k);
    var sw = Math.min(natW - sx, Math.round(box.w * k));
    var sh = Math.min(natH - sy, Math.round(box.h * k));
    if (sw < 2 || sh < 2) { skip(); return; }
    var outK = Math.min(1, MAXOUT / Math.max(sw, sh));
    var cw = Math.max(1, Math.round(sw * outK)), ch = Math.max(1, Math.round(sh * outK));
    var c = document.createElement('canvas');
    c.width = cw; c.height = ch;
    try {
      c.getContext('2d').drawImage(imgEl, sx, sy, sw, sh, 0, 0, cw, ch);
      var isPng = cur.file ? cur.file.type === 'image/png' : /\.png(\?|$)/i.test(cur.src || '');
      c.toBlob(function (blob) {
        if (!blob) { toast('Не удалось обрезать это фото — оставляю оригинал.'); skip(); return; }
        var ext = blob.type === 'image/png' ? 'png' : (blob.type === 'image/webp' ? 'webp' : 'jpg');
        var base = cur.file ? cur.file.name.replace(/\.[a-z0-9]+$/i, '') : 'photo';
        var file = new File([blob], base + '-crop.' + ext, { type: blob.type, lastModified: Date.now() });
        if (cur.mode === 'new') { results[cur.idx] = file; next(); return; }
        if (cur.mode === 'cover') {
          setInputFiles(coverInput, [file], false);
          toast('Кадр готов — он станет обложкой после сохранения товара.');
          close();
          return;
        }
        setInputFiles(galInput, [file], true);
        var cb = document.querySelector('input[name="gallery_remove[]"][value="' + cur.galIndex + '"]');
        if (cb) cb.checked = true;
        toast('Кадр добавлен в галерею, оригинал помечен «убрать» — сохраните товар.');
        close();
      }, isPng ? 'image/png' : 'image/jpeg', 0.9);
    } catch (err) {
      toast('Браузер не смог обрезать это фото — оставляю оригинал.');
      skip();
    }
  });

  function watch(input) {
    if (!input) return;
    input.addEventListener('change', function () {
      if (input.__cropBusy) return;
      var files = Array.prototype.slice.call(input.files || []);
      if (!files.length) return;
      var jobs = files.map(function (f, i) {
        var can = /^image\//.test(f.type) && f.type !== 'image/gif';
        return { mode: 'new', file: f, idx: i, total: files.length, passthrough: !can };
      });
      if (!jobs.some(function (j) { return !j.passthrough; })) return;
      queueInput = input;
      results = jobs.map(function (j) { return j.passthrough ? j.file : null; });
      queue = jobs.filter(function (j) { return !j.passthrough; });
      next();
    });
  }
  watch(coverInput);
  watch(galInput);

  var coverBtn = document.getElementById('cropCoverBtn');
  if (coverBtn && coverInput) coverBtn.addEventListener('click', function () {
    queue = []; results = []; queueInput = null;
    openJob({ mode: 'cover', src: coverBtn.getAttribute('data-src') });
  });
  document.querySelectorAll('.crop-gal-btn').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      if (!galInput) return;
      queue = []; results = []; queueInput = null;
      openJob({ mode: 'gallery', src: btn.getAttribute('data-src'), galIndex: btn.getAttribute('data-index') });
    });
  });
})();
</script>
<?php admin_footer(); ?>
