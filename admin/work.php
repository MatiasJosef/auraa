<?php
declare(strict_types=1);
require_once __DIR__ . '/partials.php';
require_once dirname(__DIR__) . '/lib/catalog.php'; // handle_gallery_uploads()
require_admin();
works_schema(); // гарантируем наличие таблицы и колонки gallery до любых SELECT/UPDATE

/* AJAX: приём кадрированного фото из кроппера (blob уже обрезан в браузере).
   Отвечаем JSON до вывода любой HTML-разметки. */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'crop_upload') {
    header('Content-Type: application/json; charset=utf-8');
    admin_session();
    $csrfOk = isset($_POST['csrf'], $_SESSION['csrf'])
        && hash_equals((string)$_SESSION['csrf'], (string)$_POST['csrf']);
    if (!$csrfOk) {
        echo json_encode(['ok' => false, 'error' => 'Сессия устарела — обновите страницу и попробуйте снова.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $err = null;
    $path = handle_image_upload('crop_file', $err);
    echo json_encode(
        $path
            ? ['ok' => true, 'path' => $path, 'url' => image_url($path)]
            : ['ok' => false, 'error' => $err ?: 'Не удалось загрузить фото.'],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

/* AJAX: загрузка ОДНОГО фото галереи.
   Каждый файл уходит отдельным запросом, поэтому даже очень большой
   скриншот не «съедает» память и время всего запроса сохранения,
   а ошибка одного файла не роняет страницу с HTTP 500. */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'gallery_upload') {
    header('Content-Type: application/json; charset=utf-8');
    admin_session();
    $csrfOk = isset($_POST['csrf'], $_SESSION['csrf'])
        && hash_equals((string)$_SESSION['csrf'], (string)$_POST['csrf']);
    if (!$csrfOk) {
        echo json_encode(['ok' => false, 'error' => 'Сессия устарела — обновите страницу и попробуйте снова.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $err  = null;
    $path = null;
    try {
        $path = handle_image_upload('gallery_file', $err);
    } catch (Throwable $ex) {
        error_log('[aura-work-gallery] ' . $ex->getMessage());
        $err = 'не удалось обработать файл';
    }
    echo json_encode(
        $path
            ? ['ok' => true, 'path' => $path, 'url' => image_url($path)]
            : ['ok' => false, 'error' => $err ?: 'Не удалось загрузить фото.'],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

/* Страховка: если PHP всё-таки упал с фатальной ошибкой (например, не хватило
   памяти на очень большом фото), пользователь увидит понятное сообщение,
   а не пустую страницу «Internal Server Error» от хостинга. */
register_shutdown_function(static function (): void {
    $err = error_get_last();
    if ($err === null || !in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) return;
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<!DOCTYPE html><html lang="ru"><head><meta charset="utf-8"><title>Ошибка сохранения</title>'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<style>body{font-family:system-ui,sans-serif;background:#0f0f18;color:#e8e8f0;display:grid;place-items:center;min-height:100vh;margin:0;padding:20px}'
        . 'div{max-width:560px;background:#171724;border:1px solid #2c2c40;border-radius:16px;padding:26px}'
        . 'h1{font-size:19px;margin:0 0 10px}p{line-height:1.6;margin:8px 0;color:#b9b9cc}'
        . 'a{color:#a78bfa}</style></head><body><div>'
        . '<h1>Не удалось сохранить работу</h1>'
        . '<p>Сервер не справился с обработкой загруженных фотографий — обычно так бывает, если фото очень большие.</p>'
        . '<p>Вернитесь назад, уменьшите фото (до 3–4 МБ) и добавляйте их по одному. Введённые тексты при этом сохранятся в форме.</p>'
        . '<p><a href="/admin/works">← Вернуться к списку работ</a></p>'
        . '</div></body></html>';
});

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$editing = $id > 0;
$w = $editing ? find_work($id) : null;
if ($editing && !$w) { flash('Работа не найдена.', 'err'); redirect('/admin/works'); }

$val = [
    'title'       => $w['title'] ?? '',
    'description' => $w['description'] ?? '',
    'tag'         => $w['tag'] ?? '',
    'url'         => $w['url'] ?? '',
    'image'       => $w['image'] ?? '',
    'gallery'     => $w['gallery'] ?? '',
    'sort'        => $w['sort'] ?? 0,
    'is_active'   => $w['is_active'] ?? 1,
];
$errors = [];

/* PHP молча обрезает запрос, если его размер больше post_max_size:
   $_POST и $_FILES пустые. Раньше это выглядело как «Сессия устарела».
   Теперь причина объясняется прямо в форме. */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $errors[] = 'Слишком большой запрос: суммарный размер файлов больше лимита сервера. Загружайте фото по одному или уменьшите их.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $val['title']       = trim((string)($_POST['title'] ?? ''));
    $val['description'] = trim((string)($_POST['description'] ?? ''));
    $val['tag']         = trim((string)($_POST['tag'] ?? ''));
    $val['url']         = trim((string)($_POST['url'] ?? ''));
    $val['sort']        = (int)($_POST['sort'] ?? 0);
    $val['is_active']   = isset($_POST['is_active']) ? 1 : 0;

    if ($val['title'] === '' || mb_strlen($val['title']) > 160) $errors[] = 'Название обязательно (до 160 символов).';
    if (mb_strlen($val['description']) > 600) $errors[] = 'Описание — до 600 символов.';
    if (mb_strlen($val['tag']) > 80) $errors[] = 'Тип сайта — до 80 символов.';
    if ($val['url'] !== '' && !preg_match('#^(https?://|/)#i', $val['url'])) $errors[] = 'Ссылка на сайт должна начинаться с https:// (или /demo/… для своих демо).';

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

    /* Галерея попапа: JSON из скрытого поля (управляется JS) + новые файлы + ссылки */
    $gallery = json_decode((string)($_POST['gallery'] ?? ''), true);
    if (!is_array($gallery)) $gallery = [];
    $gallery = array_values(array_filter($gallery, static fn($g) => is_string($g) && trim($g) !== ''));
    foreach ($gallery as $g) {
        if (!preg_match('#^(https?://|/|uploads/)#i', $g)) $errors[] = 'Галерея: ссылка https://… или путь uploads/…';
    }
    foreach (handle_gallery_uploads('gallery_files', $errors) as $up) $gallery[] = $up;
    foreach (preg_split('/\r?\n/', (string)($_POST['gallery_urls'] ?? '')) ?: [] as $u) {
        $u = trim($u);
        if ($u === '') continue;
        if (!preg_match('#^(https?://|/|uploads/)#i', $u)) { $errors[] = 'Галерея: ссылка https://… или путь uploads/…'; continue; }
        $gallery[] = $u;
    }
    $gallery = array_values(array_unique($gallery));
    $galleryJson = $gallery ? json_encode($gallery, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';

    if (!$errors) {
        try {
            $fields = [$val['title'], $val['description'], $val['tag'], $val['url'], $image, $galleryJson, $val['is_active'], $val['sort']];
            if ($editing) {
                $fields[] = $id;
                db()->prepare('UPDATE works SET title=?, description=?, tag=?, url=?, image=?, gallery=?, is_active=?, sort=? WHERE id=?')->execute($fields);
                flash('Работа обновлена ✦');
            } else {
                $fields[] = date('Y-m-d H:i:s');
                db()->prepare('INSERT INTO works (title, description, tag, url, image, gallery, is_active, sort, created_at) VALUES (?,?,?,?,?,?,?,?,?)')->execute($fields);
                flash('Работа добавлена в портфолио ✦');
            }
            redirect('/admin/works');
        } catch (Throwable $ex) {
            // Не отдаём «белый» HTTP 500: показываем понятную ошибку и сохраняем введённые данные.
            error_log('[aura-work-save] ' . $ex->getMessage());
            $errors[] = 'Не удалось сохранить работу: ошибка базы данных.'
                . (!empty(cfg()['debug']) ? ' ' . $ex->getMessage() : ' Попробуйте ещё раз, а если повторится — напишите разработчику.');
        }
    }
    $val['image'] = $image;
    $val['gallery'] = $galleryJson;
}

admin_header($editing ? 'Редактировать работу' : 'Новая работа', 'works');
?>

<?php if ($errors): ?>
<div class="flash err"><b>Проверьте поля:</b><br><?= implode('<br>', array_map('e', $errors)) ?></div>
<?php endif; ?>

<div class="panel">
    <div class="panel-head"><h3><?= $editing ? 'Редактирование работы' : 'Новая работа' ?></h3><span class="muted">сайт, который вы уже сделали</span></div>
    <form method="post" enctype="multipart/form-data" id="workForm">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <div class="fld-row">
            <label class="fld"><span>Название *</span><input type="text" name="title" maxlength="160" required value="<?= e($val['title']) ?>" placeholder="Кофейня «Ауры»"></label>
            <label class="fld"><span>Тип сайта (бейдж, необязательно)</span><input type="text" name="tag" maxlength="80" value="<?= e($val['tag']) ?>" placeholder="Лендинг / Магазин / Под ключ"></label>
        </div>
        <label class="fld"><span>Короткое описание</span><textarea name="description" rows="3" maxlength="600" placeholder="Что сделали: дизайн, меню, анимации, интеграции…"><?= e($val['description']) ?></textarea></label>
        <label class="fld"><span>Ссылка на сайт</span><input type="text" name="url" value="<?= e($val['url']) ?>" placeholder="https://… или /demo/aura-coffee/"></label>

        <div class="fld-row">
            <label class="fld"><span>Скриншот-обложка: загрузить файл (JPG/PNG/WEBP/GIF, до <?= (int)cfg()['upload_max_mb'] ?> МБ)</span><input type="file" name="image_file" accept="image/jpeg,image/png,image/webp,image/gif"></label>
            <label class="fld"><span>…или ссылка / путь к картинке</span><input type="text" name="image_url" id="imageUrlInput" placeholder="https://… или uploads/seed/coffee.jpg"></label>
        </div>
        <div class="hint" id="coverBox" <?= $val['image'] === '' ? 'hidden' : '' ?>>
            Текущий скриншот:
            <img src="<?= e(image_url($val['image'])) ?>" alt="" id="coverImg" style="max-width:220px;border-radius:10px;display:block;margin:6px 0">
            <button type="button" class="btn btn-ghost btn-sm" id="coverCropBtn">✂ Кадрировать обложку</button>
        </div>

        <div class="panel" style="margin-top:18px">
            <div class="panel-head"><h3>Фотографии для попапа</h3><span class="muted">открывается при клике на карточку работы на главной</span></div>
            <p class="hint">Первым в попапе показывается обложка, затем эти фото. Добавьте несколько скриншотов сайта — каждое фото можно кадрировать кнопкой «✂» под превью. Порядок фото = порядок добавления.</p>
            <div class="wg-grid" id="wgGrid"></div>
            <div class="fld-row">
                <label class="fld"><span>Добавить фото (можно несколько сразу)</span><input type="file" name="gallery_files[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple></label>
                <label class="fld"><span>…или ссылки, каждая с новой строки</span><textarea name="gallery_urls" rows="2" placeholder="uploads/seed/coffee.jpg&#10;https://…"></textarea></label>
            </div>
            <p class="hint" id="wgUploadStatus" hidden></p>
            <input type="hidden" name="gallery" id="wgJson" value="<?= e($val['gallery']) ?>">
        </div>

        <div class="fld-row">
            <label class="fld"><span>Порядок (меньше = выше)</span><input type="number" name="sort" value="<?= (int)$val['sort'] ?>"></label>
            <label class="fld checkbox"><input type="checkbox" name="is_active" <?= $val['is_active'] ? 'checked' : '' ?>><span>Показывать на сайте</span></label>
        </div>
        <p class="hint">Пока нет ни одной активной работы, блок «Наши работы» на главной странице не отображается.</p>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary"><?= $editing ? 'Сохранить' : 'Добавить работу' ?></button>
            <a class="btn btn-ghost" href="/admin/works">Отмена</a>
        </div>
    </form>
</div>

<!-- Кроппер: выделение области мышью/пальцем, обрезка в браузере, загрузка AJAX -->
<div class="crop-modal" id="cropModal" hidden>
    <div class="crop-back" data-crop-cancel></div>
    <div class="crop-box">
        <div class="crop-head"><b>✂ Кадрирование фото</b><span class="muted">потяните рамку или её углы; пропорции можно зафиксировать</span></div>
        <div class="crop-stage" id="cropStage">
            <img id="cropImg" src="" alt="">
            <div class="crop-sel" id="cropSel">
                <i data-h="nw"></i><i data-h="n"></i><i data-h="ne"></i><i data-h="e"></i>
                <i data-h="se"></i><i data-h="s"></i><i data-h="sw"></i><i data-h="w"></i>
            </div>
        </div>
        <div class="crop-ratios" id="cropRatios">
            <button type="button" data-ratio="0" class="active">Свободно</button>
            <button type="button" data-ratio="1.6">16:10</button>
            <button type="button" data-ratio="1.3333">4:3</button>
            <button type="button" data-ratio="1">1:1</button>
        </div>
        <div class="crop-actions">
            <button type="button" class="btn btn-primary" id="cropApply">Кадрировать и сохранить</button>
            <button type="button" class="btn btn-ghost" data-crop-cancel>Отмена</button>
            <span class="muted" id="cropStatus"></span>
        </div>
    </div>
</div>

<style>
.wg-grid{display:flex;flex-wrap:wrap;gap:12px;margin:10px 0 14px}
.wg-item{width:150px;border:1px solid var(--line,#2a2a3a);border-radius:12px;overflow:hidden;background:rgba(139,92,246,.05)}
.wg-item img{width:100%;height:94px;object-fit:cover;display:block}
.wg-bar{display:flex;gap:6px;padding:7px}
.wg-bar button{flex:1;padding:5px 6px;border-radius:8px;border:1px solid var(--line,#2a2a3a);background:transparent;color:inherit;font:inherit;font-size:12px;cursor:pointer;transition:background .2s,border-color .2s}
.wg-bar button:hover{background:rgba(139,92,246,.15);border-color:rgba(139,92,246,.5)}
.wg-bar button.wg-del:hover{background:rgba(248,113,113,.15);border-color:rgba(248,113,113,.5)}
.wg-empty{color:#8a8aa0;font-size:13px;margin:4px 0 12px}
.crop-modal{position:fixed;inset:0;z-index:500;display:grid;place-items:center;padding:18px}
.crop-modal[hidden]{display:none}
.crop-back{position:absolute;inset:0;background:rgba(4,4,10,.75);backdrop-filter:blur(5px)}
.crop-box{position:relative;width:100%;max-width:820px;max-height:94vh;overflow:auto;background:#12121e;border:1px solid #2c2c40;border-radius:18px;padding:20px;color:#f2f2f8}
.crop-head{display:flex;justify-content:space-between;align-items:baseline;gap:12px;flex-wrap:wrap;margin-bottom:12px}
.crop-head .muted{font-size:12px;color:#8a8aa0}
.crop-stage{position:relative;overflow:hidden;border-radius:12px;background:#0a0a14;user-select:none;-webkit-user-select:none;touch-action:none;line-height:0}
.crop-stage img{width:100%;display:block;pointer-events:none;-webkit-user-drag:none}
.crop-sel{position:absolute;border:1.5px dashed rgba(255,255,255,.9);box-shadow:0 0 0 9999px rgba(4,4,10,.6);cursor:move;touch-action:none}
.crop-sel i{position:absolute;width:14px;height:14px;background:#8b5cf6;border:2px solid #fff;border-radius:4px;touch-action:none}
.crop-sel i[data-h=nw]{left:-8px;top:-8px;cursor:nwse-resize}
.crop-sel i[data-h=n]{left:calc(50% - 7px);top:-8px;cursor:ns-resize}
.crop-sel i[data-h=ne]{right:-8px;top:-8px;cursor:nesw-resize}
.crop-sel i[data-h=e]{right:-8px;top:calc(50% - 7px);cursor:ew-resize}
.crop-sel i[data-h=se]{right:-8px;bottom:-8px;cursor:nwse-resize}
.crop-sel i[data-h=s]{left:calc(50% - 7px);bottom:-8px;cursor:ns-resize}
.crop-sel i[data-h=sw]{left:-8px;bottom:-8px;cursor:nesw-resize}
.crop-sel i[data-h=w]{left:-8px;top:calc(50% - 7px);cursor:ew-resize}
.crop-ratios{display:flex;gap:8px;margin:14px 0;flex-wrap:wrap}
.crop-ratios button{padding:7px 14px;border-radius:999px;border:1px solid #2c2c40;background:transparent;color:#c9c9dc;font:inherit;font-size:12.5px;font-weight:600;cursor:pointer}
.crop-ratios button.active{background:rgba(139,92,246,.2);border-color:#8b5cf6;color:#fff}
.crop-actions{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
.crop-actions .muted{font-size:12.5px;color:#8a8aa0}
@media (max-width:640px){.crop-box{padding:14px}.crop-sel i{width:18px;height:18px}}
</style>

<script>
(function () {
  'use strict';
  var form = document.getElementById('workForm');
  if (!form) return;
  var csrf = form.querySelector('input[name="csrf"]').value;
  var jsonInput = document.getElementById('wgJson');
  var grid = document.getElementById('wgGrid');
  var coverBox = document.getElementById('coverBox');
  var coverImg = document.getElementById('coverImg');
  var coverBtn = document.getElementById('coverCropBtn');
  var imageUrlInput = document.getElementById('imageUrlInput');

  function gallery() {
    try { var g = JSON.parse(jsonInput.value || '[]'); return Array.isArray(g) ? g : []; }
    catch (e) { return []; }
  }
  function saveGallery(g) { jsonInput.value = JSON.stringify(g); render(); }
  function urlOf(path) { return /^https?:\/\//i.test(path) ? path : '/' + String(path).replace(/^\/+/, ''); }
  /* Кадрировать можно только свои фото (внешние картинки портят canvas) */
  function croppable(path) { return !/^https?:\/\//i.test(path) || path.indexOf(location.origin) === 0; }

  function render() {
    grid.innerHTML = '';
    var g = gallery();
    if (!g.length) {
      var p = document.createElement('p');
      p.className = 'wg-empty';
      p.textContent = 'Пока нет дополнительных фото — в попапе будет только обложка.';
      grid.appendChild(p);
      return;
    }
    g.forEach(function (path, idx) {
      var item = document.createElement('div');
      item.className = 'wg-item';
      var im = document.createElement('img');
      im.src = urlOf(path); im.alt = ''; im.loading = 'lazy';
      item.appendChild(im);
      var bar = document.createElement('div');
      bar.className = 'wg-bar';
      if (croppable(path)) {
        var c = document.createElement('button');
        c.type = 'button'; c.textContent = '✂ Кадрировать';
        c.addEventListener('click', function () {
          openCropper(urlOf(path), function (newPath) {
            var g2 = gallery(); g2[idx] = newPath; saveGallery(g2);
          });
        });
        bar.appendChild(c);
      }
      var d = document.createElement('button');
      d.type = 'button'; d.className = 'wg-del'; d.textContent = '✕ Убрать';
      d.addEventListener('click', function () {
        var g2 = gallery(); g2.splice(idx, 1); saveGallery(g2);
      });
      bar.appendChild(d);
      item.appendChild(bar);
      grid.appendChild(item);
    });
  }
  render();

  /* ---------- фото галереи загружаются по одному (AJAX) ----------
     Раньше все файлы уходили одним POST-запросом: несколько больших
     скриншотов превышали memory_limit / max_execution_time, PHP падал
     с фатальной ошибкой, и хостинг показывал «Internal Server Error». */
  var galleryInput = form.querySelector('input[name="gallery_files[]"]');
  var uploadStatus = document.getElementById('wgUploadStatus');
  var submitBtn = form.querySelector('button[type="submit"]');
  var uploading = 0;

  function setStatus(msg, isError) {
    if (!uploadStatus) return;
    uploadStatus.hidden = !msg;
    uploadStatus.textContent = msg;
    uploadStatus.style.color = isError ? '#f87171' : '';
  }

  function uploadOne(file, idx, total) {
    var fd = new FormData();
    fd.append('csrf', csrf);
    fd.append('action', 'gallery_upload');
    fd.append('gallery_file', file, file.name || 'photo.jpg');
    setStatus('Загружаем фото ' + idx + ' из ' + total + '…');
    return fetch(location.href, { method: 'POST', body: fd })
      .then(function (r) {
        /* ответ должен быть JSON; если сервер вернул HTML (ошибка хостинга),
           показываем понятный текст вместо «Unexpected token <» */
        return r.text().then(function (t) {
          var j = null;
          try { j = JSON.parse(t); } catch (e) {}
          if (!j) throw new Error('сервер ответил ошибкой ' + r.status + ' — уменьшите фото и попробуйте снова');
          return j;
        });
      })
      .then(function (j) {
        if (!j.ok) throw new Error(j.error || 'неизвестная ошибка');
        var g = gallery();
        g.push(j.path);
        saveGallery(g);
      });
  }

  if (galleryInput) {
    galleryInput.addEventListener('change', function () {
      var files = Array.prototype.slice.call(galleryInput.files || []);
      if (!files.length) return;
      /* файлы уже уходят по одному — убираем их из формы, чтобы не отправить дважды */
      galleryInput.value = '';
      var failed = [];
      uploading += files.length;
      if (submitBtn) submitBtn.disabled = true;
      var chain = Promise.resolve();
      files.forEach(function (file, i) {
        chain = chain.then(function () {
          return uploadOne(file, i + 1, files.length).catch(function (err) {
            failed.push((file.name || 'фото') + ' — ' + err.message);
          });
        });
      });
      chain.then(function () {
        uploading = Math.max(0, uploading - files.length);
        if (submitBtn && uploading === 0) submitBtn.disabled = false;
        if (failed.length) setStatus('Не загрузилось: ' + failed.join('; '), true);
        else setStatus('Фото добавлены ✦ Теперь нажмите «Сохранить».', false);
      });
    });
  }

  /* ---------- кроппер ---------- */
  var modal = document.getElementById('cropModal');
  var stage = document.getElementById('cropStage');
  var img = document.getElementById('cropImg');
  var sel = document.getElementById('cropSel');
  var status = document.getElementById('cropStatus');
  var applyBtn = document.getElementById('cropApply');
  var ratios = document.getElementById('cropRatios');
  var ratio = 0;                 // 0 = свободно
  var rect = { x: 0, y: 0, w: 0, h: 0 };  // в пикселях отображаемой картинки
  var doneCb = null;
  var drag = null;

  function iw() { return img.clientWidth; }
  function ih() { return img.clientHeight; }
  function clamp(v, a, b) { return Math.max(a, Math.min(b, v)); }

  function paint() {
    sel.style.left = rect.x + 'px';
    sel.style.top = rect.y + 'px';
    sel.style.width = rect.w + 'px';
    sel.style.height = rect.h + 'px';
  }

  function fitRatio() {
    if (!ratio) return;
    var w = rect.w, h = w / ratio;
    if (h > ih()) { h = ih(); w = h * ratio; }
    if (w > iw()) { w = iw(); h = w / ratio; }
    rect.w = w; rect.h = h;
    rect.x = clamp(rect.x, 0, iw() - w);
    rect.y = clamp(rect.y, 0, ih() - h);
  }

  function openCropper(src, cb) {
    doneCb = cb;
    status.textContent = 'Загружаем фото…';
    applyBtn.disabled = true;
    modal.hidden = false;
    document.body.style.overflow = 'hidden';
    img.onload = function () {
      var w = iw(), h = ih();
      rect = { x: w * 0.1, y: h * 0.1, w: w * 0.8, h: h * 0.8 };
      fitRatio(); paint();
      status.textContent = '';
      applyBtn.disabled = false;
    };
    img.onerror = function () { status.textContent = 'Не удалось загрузить фото.'; };
    img.src = src;
  }

  function closeCropper() {
    modal.hidden = true;
    document.body.style.overflow = '';
    img.src = '';
    drag = null;
  }

  modal.querySelectorAll('[data-crop-cancel]').forEach(function (el) {
    el.addEventListener('click', closeCropper);
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !modal.hidden) closeCropper();
  });

  ratios.querySelectorAll('button').forEach(function (b) {
    b.addEventListener('click', function () {
      ratios.querySelectorAll('button').forEach(function (x) { x.classList.remove('active'); });
      b.classList.add('active');
      ratio = parseFloat(b.dataset.ratio) || 0;
      if (ratio) {
        rect.w = Math.min(rect.w, iw());
        rect.h = rect.w / ratio;
        if (rect.h > ih()) { rect.h = ih(); rect.w = rect.h * ratio; }
        rect.x = clamp(rect.x, 0, iw() - rect.w);
        rect.y = clamp(rect.y, 0, ih() - rect.h);
      }
      paint();
    });
  });

  /* перетаскивание рамки и углов */
  sel.addEventListener('pointerdown', function (e) {
    e.preventDefault();
    var h = e.target.dataset ? e.target.dataset.h : null;
    drag = {
      mode: h || 'move',
      sx: e.clientX, sy: e.clientY,
      start: { x: rect.x, y: rect.y, w: rect.w, h: rect.h }
    };
    try { sel.setPointerCapture(e.pointerId); } catch (err) {}
  });
  sel.addEventListener('pointermove', function (e) {
    if (!drag) return;
    var dx = e.clientX - drag.sx, dy = e.clientY - drag.sy;
    var s = drag.start, W = iw(), H = ih(), MIN = 24;
    var x = s.x, y = s.y, w = s.w, h = s.h;
    var m = drag.mode;
    if (m === 'move') {
      rect.x = clamp(s.x + dx, 0, W - s.w);
      rect.y = clamp(s.y + dy, 0, H - s.h);
      paint(); return;
    }
    if (m.indexOf('e') > -1) w = clamp(s.w + dx, MIN, W - s.x);
    if (m.indexOf('s') > -1) h = clamp(s.h + dy, MIN, H - s.y);
    if (m.indexOf('w') > -1) { var nx = clamp(s.x + dx, 0, s.x + s.w - MIN); w = s.w + (s.x - nx); x = nx; }
    if (m.indexOf('n') > -1) { var ny = clamp(s.y + dy, 0, s.y + s.h - MIN); h = s.h + (s.y - ny); y = ny; }
    if (ratio) {
      /* фиксируем пропорции: подгоняем высоту под ширину и проверяем границы */
      h = w / ratio;
      if (m.indexOf('n') > -1) y = s.y + s.h - h;
      if (y < 0) { h += y; w = h * ratio; if (m.indexOf('w') > -1) x = s.x + s.w - w; y = 0; }
      if (y + h > H) { h = H - y; w = h * ratio; if (m.indexOf('w') > -1) x = s.x + s.w - w; }
      if (x < 0) { w += x; h = w / ratio; if (m.indexOf('n') > -1) y = s.y + s.h - h; x = 0; }
      if (x + w > W) { w = W - x; h = w / ratio; if (m.indexOf('n') > -1) y = s.y + s.h - h; }
    }
    rect = { x: x, y: y, w: Math.max(MIN, w), h: Math.max(MIN, h) };
    paint();
  });
  function endDrag() { drag = null; }
  sel.addEventListener('pointerup', endDrag);
  sel.addEventListener('pointercancel', endDrag);

  /* обрезка + отправка */
  applyBtn.addEventListener('click', function () {
    if (!img.naturalWidth || rect.w < 2 || rect.h < 2) return;
    var scale = img.naturalWidth / iw();
    var sx = Math.round(rect.x * scale), sy = Math.round(rect.y * scale);
    var sw = Math.round(rect.w * scale), sh = Math.round(rect.h * scale);
    var outW = Math.min(1920, sw), outH = Math.round(outW * sh / sw);
    var c = document.createElement('canvas');
    c.width = outW; c.height = outH;
    var ctx = c.getContext('2d');
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, outW, outH);
    try {
      ctx.drawImage(img, sx, sy, sw, sh, 0, 0, outW, outH);
    } catch (e) {
      status.textContent = 'Это фото нельзя кадрировать (внешний источник). Загрузите его файлом.';
      return;
    }
    applyBtn.disabled = true;
    status.textContent = 'Сохраняем…';
    c.toBlob(function (blob) {
      if (!blob) { status.textContent = 'Не удалось обрезать фото.'; applyBtn.disabled = false; return; }
      var fd = new FormData();
      fd.append('csrf', csrf);
      fd.append('action', 'crop_upload');
      fd.append('crop_file', blob, 'crop.jpg');
      /* шлём на текущий адрес: работает и с .php, и без (ЧПУ хостинга) */
      fetch(location.href, { method: 'POST', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (!j.ok) throw new Error(j.error || 'Ошибка загрузки');
          if (doneCb) doneCb(j.path, j.url);
          closeCropper();
        })
        .catch(function (err) {
          status.textContent = err.message || 'Ошибка сети — попробуйте ещё раз.';
          applyBtn.disabled = false;
        });
    }, 'image/jpeg', 0.88);
  });

  /* кадрирование обложки */
  if (coverBtn) {
    coverBtn.addEventListener('click', function () {
      var src = coverImg.getAttribute('src');
      if (!src) return;
      openCropper(src, function (newPath, newUrl) {
        imageUrlInput.value = newPath;
        coverImg.src = newUrl;
        coverBox.hidden = false;
      });
    });
  }
})();
</script>

<?php admin_footer(); ?>
