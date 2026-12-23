<?php
declare(strict_types=1);
require_once __DIR__ . '/helpers.php';

/**
 * Договоры: конструктор юридических договоров на продажу / адаптацию /
 * разработку сайта. Таблица создаётся автоматически при первом открытии
 * раздела (MySQL и SQLite). Файлы PDF/DOCX сохраняются в /dogovora/.
 */

function ctr_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    if (setting('ctr_schema', '0') === '1') return;

    $sqlite = db_driver() === 'sqlite';
    $pk  = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY';
    $opt = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';

    db()->exec("CREATE TABLE IF NOT EXISTS contracts (
        id $pk,
        num VARCHAR(40) NOT NULL DEFAULT '',
        doc_date VARCHAR(10) NOT NULL DEFAULT '',
        city VARCHAR(120) NOT NULL DEFAULT '',
        service_type VARCHAR(16) NOT NULL DEFAULT 'sale',
        service_name VARCHAR(255) NOT NULL DEFAULT '',
        service_desc TEXT,
        site_url VARCHAR(255) NOT NULL DEFAULT '',
        client_type VARCHAR(16) NOT NULL DEFAULT 'fiz',
        client_name VARCHAR(255) NOT NULL DEFAULT '',
        client_inn VARCHAR(12) NOT NULL DEFAULT '',
        client_kpp VARCHAR(9) NOT NULL DEFAULT '',
        client_ogrn VARCHAR(15) NOT NULL DEFAULT '',
        client_address VARCHAR(400) NOT NULL DEFAULT '',
        client_signer VARCHAR(160) NOT NULL DEFAULT '',
        client_basis VARCHAR(160) NOT NULL DEFAULT '',
        client_passport VARCHAR(255) NOT NULL DEFAULT '',
        client_email VARCHAR(160) NOT NULL DEFAULT '',
        client_phone VARCHAR(40) NOT NULL DEFAULT '',
        exec_name VARCHAR(160) NOT NULL DEFAULT '',
        exec_inn VARCHAR(12) NOT NULL DEFAULT '',
        exec_address VARCHAR(400) NOT NULL DEFAULT '',
        exec_phone VARCHAR(40) NOT NULL DEFAULT '',
        exec_email VARCHAR(160) NOT NULL DEFAULT '',
        exec_bank VARCHAR(200) NOT NULL DEFAULT '',
        exec_bik VARCHAR(9) NOT NULL DEFAULT '',
        exec_account VARCHAR(25) NOT NULL DEFAULT '',
        exec_corr VARCHAR(25) NOT NULL DEFAULT '',
        price_kop INT NOT NULL DEFAULT 0,
        prepay_pct INT NOT NULL DEFAULT 100,
        pay_days INT NOT NULL DEFAULT 3,
        deadline_type VARCHAR(8) NOT NULL DEFAULT 'days',
        deadline_days INT NOT NULL DEFAULT 3,
        deadline_date VARCHAR(10) NOT NULL DEFAULT '',
        accept_days INT NOT NULL DEFAULT 3,
        warranty_days INT NOT NULL DEFAULT 14,
        edits_rounds INT NOT NULL DEFAULT 2,
        extra TEXT,
        file_pdf VARCHAR(255) NOT NULL DEFAULT '',
        file_docx VARCHAR(255) NOT NULL DEFAULT '',
        created_at VARCHAR(19) NOT NULL DEFAULT '',
        updated_at VARCHAR(19) NOT NULL DEFAULT ''
    )$opt");

    set_setting('ctr_schema', '1');
}

/* ---------- справочники ---------- */

function ctr_service_types(): array
{
    return [
        'sale'   => 'Продажа готового сайта',
        'adapt'  => 'Адаптация готового сайта',
        'custom' => 'Разработка сайта с нуля',
    ];
}

function ctr_client_types(): array
{
    return [
        'npd' => 'Самозанятый',
        'ip'  => 'ИП',
        'ooo' => 'ООО',
        'fiz' => 'Физлицо',
    ];
}

/* ---------- CRUD ---------- */

function ctr_all(): array
{
    return db()->query('SELECT * FROM contracts ORDER BY id DESC')->fetchAll();
}

function ctr_find(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM contracts WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    return $r ?: null;
}

function ctr_count(): int
{
    return (int)db()->query('SELECT COUNT(*) FROM contracts')->fetchColumn();
}

/**
 * Подпись заказчика по договору (последняя завершённая запись).
 * Таблица создаётся модулем подписания; пока её нет — просто null.
 */
function ctr_signature_row(int $contractId, bool $fresh = false): ?array
{
    static $cache = [];
    if ($fresh) unset($cache[$contractId]);
    if (array_key_exists($contractId, $cache)) return $cache[$contractId];
    $cache[$contractId] = null;
    if ($contractId <= 0) return null;
    try {
        $st = db()->prepare("SELECT * FROM contract_signatures WHERE contract_id = ? AND status = 'signed' ORDER BY id DESC LIMIT 1");
        $st->execute([$contractId]);
        $r = $st->fetch();
        if ($r) $cache[$contractId] = $r;
    } catch (Throwable $e) {
    }
    return $cache[$contractId];
}

function ctr_next_num(): string
{
    $y = date('Y');
    $n = (int)db()->query('SELECT COALESCE(MAX(id), 0) FROM contracts')->fetchColumn() + 1;
    return $y . '-' . str_pad((string)$n, 3, '0', STR_PAD_LEFT);
}

/** Папка договоров на сервере + защита от прямого доступа. */
function ctr_dir(): string
{
    $dir = dirname(__DIR__) . '/dogovora';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $ht = $dir . '/.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht, "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n");
    }
    if (!is_file($dir . '/index.html')) @file_put_contents($dir . '/index.html', '');
    return $dir;
}

function ctr_delete(int $id): void
{
    $c = ctr_find($id);
    if (!$c) return;
    $dir = ctr_dir();
    foreach (['file_pdf', 'file_docx'] as $f) {
        $name = basename((string)$c[$f]);
        if ($name !== '' && is_file($dir . '/' . $name)) @unlink($dir . '/' . $name);
    }
    // удаляем сканы и архивные копии подписанных версий
    try {
        $st = db()->prepare('SELECT scan_file, doc_file FROM contract_signatures WHERE contract_id = ?');
        $st->execute([$id]);
        foreach ($st->fetchAll() as $r) {
            foreach (['scan_file', 'doc_file'] as $k) {
                $n = basename((string)($r[$k] ?? ''));
                if ($n !== '' && is_file($dir . '/sign/' . $n)) @unlink($dir . '/sign/' . $n);
            }
        }
        db()->prepare('DELETE FROM contract_signatures WHERE contract_id = ?')->execute([$id]);
    } catch (Throwable $e) {
    }
    db()->prepare('DELETE FROM contracts WHERE id = ?')->execute([$id]);
}

/** Путь к картинке подписи исполнителя (facsimile). */
function ctr_signature_path(): ?string
{
    $base = dirname(__DIR__);
    $custom = trim((string)setting('ctr_signature', ''));
    if ($custom !== '' && is_file($base . '/' . $custom)) return $base . '/' . $custom;
    $def = $base . '/assets/img/executor-signature.png';
    return is_file($def) ? $def : null;
}

/* ---------- реквизиты исполнителя по умолчанию ---------- */

function ctr_exec_defaults(): array
{
    return [
        'exec_name'    => (string)setting('ctr_exec_name', ''),
        'exec_inn'     => (string)setting('ctr_exec_inn', ''),
        'exec_address' => (string)setting('ctr_exec_address', seller_address()),
        'exec_phone'   => (string)setting('ctr_exec_phone', ''),
        'exec_email'   => (string)setting('ctr_exec_email', seller_email()),
        'exec_bank'    => (string)setting('ctr_exec_bank', ''),
        'exec_bik'     => (string)setting('ctr_exec_bik', ''),
        'exec_account' => (string)setting('ctr_exec_account', ''),
        'exec_corr'    => (string)setting('ctr_exec_corr', ''),
        'city'         => (string)setting('ctr_city', ''),
    ];
}

function ctr_remember_exec(array $d): void
{
    foreach (['exec_name','exec_inn','exec_address','exec_phone','exec_email','exec_bank','exec_bik','exec_account','exec_corr','city'] as $k) {
        set_setting('ctr_' . $k, (string)($d[$k] ?? ''));
    }
}

/* ---------- форматирование ---------- */

function ctr_ru_date(string $iso, bool $withG = true): string
{
    $ts = strtotime($iso);
    if ($ts === false) return $iso;
    $m = [1=>'января','февраля','марта','апреля','мая','июня','июля','августа','сентября','октября','ноября','декабря'];
    return date('j', $ts) . ' ' . $m[(int)date('n', $ts)] . ' ' . date('Y', $ts) . ($withG ? ' г.' : '');
}

function ctr_plural(int $n, string $f1, string $f2, string $f5): string
{
    $a = $n % 10; $b = $n % 100;
    if ($a === 1 && $b !== 11) return $f1;
    if ($a >= 2 && $a <= 4 && ($b < 12 || $b > 14)) return $f2;
    return $f5;
}

/** Число прописью по-русски: 15000 -> «пятнадцать тысяч». */
function ctr_num_words(int $n): string
{
    if ($n === 0) return 'ноль';
    $ones = [
        'm' => ['','один','два','три','четыре','пять','шесть','семь','восемь','девять'],
        'f' => ['','одна','две','три','четыре','пять','шесть','семь','восемь','девять'],
    ];
    $teens = ['десять','одиннадцать','двенадцать','тринадцать','четырнадцать','пятнадцать','шестнадцать','семнадцать','восемнадцать','девятнадцать'];
    $tens  = ['','','двадцать','тридцать','сорок','пятьдесят','шестьдесят','семьдесят','восемьдесят','девяносто'];
    $hunds = ['','сто','двести','триста','четыреста','пятьсот','шестьсот','семьсот','восемьсот','девятьсот'];
    $trip = function (int $x, string $g) use ($ones, $teens, $tens, $hunds): array {
        $w = [];
        if ($x >= 100) { $w[] = $hunds[intdiv($x, 100)]; $x %= 100; }
        if ($x >= 10 && $x <= 19) { $w[] = $teens[$x - 10]; $x = 0; }
        else {
            if ($x >= 20) { $w[] = $tens[intdiv($x, 10)]; $x %= 10; }
            if ($x > 0) $w[] = $ones[$g][$x];
        }
        return array_values(array_filter($w, fn($s) => $s !== ''));
    };
    $parts = [];
    $groups = [
        [1000000000, 'm', ['миллиард','миллиарда','миллиардов']],
        [1000000,    'm', ['миллион','миллиона','миллионов']],
        [1000,       'f', ['тысяча','тысячи','тысяч']],
        [1,          'm', ['',''/*dummy*/,'']],
    ];
    foreach ($groups as [$div, $g, $forms]) {
        $x = intdiv($n, $div) % 1000;
        if ($x === 0) continue;
        $w = $trip($x, $g);
        if ($div > 1) $w[] = ctr_plural($x, $forms[0], $forms[1], $forms[2]);
        $parts = array_merge($parts, $w);
    }
    return implode(' ', $parts);
}

/** «15 000 (Пятнадцать тысяч) рублей 00 копеек» */
function ctr_price_words(int $kop): string
{
    $rub = intdiv($kop, 100);
    $kk  = str_pad((string)($kop % 100), 2, '0', STR_PAD_LEFT);
    $w   = ctr_num_words($rub);
    $w   = mb_strtoupper(mb_substr($w, 0, 1)) . mb_substr($w, 1);
    return number_format($rub, 0, '', ' ') . ' (' . $w . ') ' . ctr_plural($rub, 'рубль', 'рубля', 'рублей') . ' ' . $kk . ' ' . ctr_plural((int)$kk, 'копейка', 'копейки', 'копеек');
}

function ctr_money_fmt(int $kop): string
{
    $rub = intdiv($kop, 100);
    $s = number_format($rub, 0, '', ' ');
    if ($kop % 100 !== 0) $s .= ',' . str_pad((string)($kop % 100), 2, '0', STR_PAD_LEFT);
    return $s . ' руб.';
}

/** Пол по ФИО: по отчеству, иначе по имени. 'm' | 'f'. */
function ctr_fio_gender(string $fio): string
{
    $p = preg_split('/\s+/u', trim($fio)) ?: [];
    if (count($p) >= 3) {
        $ot = mb_strtolower($p[2]);
        if (preg_match('/(овна|евна|ична|инична)$/u', $ot)) return 'f';
        if (preg_match('/(ович|евич|ич)$/u', $ot)) return 'm';
    }
    $im = mb_strtolower($p[1] ?? $p[0] ?? '');
    $maleA = ['никита', 'илья', 'фома', 'лука', 'савва', 'кузьма', 'добрыня', 'хома'];
    if (in_array($im, $maleA, true)) return 'm';
    if (preg_match('/(а|я)$/u', $im)) return 'f';
    return 'm';
}

/** Родительный падеж одного слова ФИО (эвристики для русских имён/фамилий). */
function ctr_name_gen(string $w, string $g, string $kind): string
{
    $lw = mb_strtolower($w);
    $rep = function (string $from, string $to) use ($w): string {
        return mb_substr($w, 0, mb_strlen($w) - mb_strlen($from)) . $to;
    };
    $end = function (string $s) use ($lw): bool { return $s !== '' && mb_substr($lw, -mb_strlen($s)) === $s; };
    if ($kind === 'ot') {
        if ($g === 'f') {
            foreach (['овна' => 'овны', 'евна' => 'евны', 'ична' => 'ичны'] as $a => $b) if ($end($a)) return $rep($a, $b);
        } else {
            foreach (['ович' => 'овича', 'евич' => 'евича', 'ич' => 'ича'] as $a => $b) if ($end($a)) return $rep($a, $b);
        }
        return $w;
    }
    if ($kind === 'fam') {
        if ($g === 'f') {
            foreach (['ская' => 'ской', 'цкая' => 'цкой', 'ова' => 'овой', 'ева' => 'евой', 'ёва' => 'ёвой', 'ина' => 'иной', 'ына' => 'ыной'] as $a => $b) if ($end($a)) return $rep($a, $b);
            if ($end('а')) return preg_match('/[гкхжшщч]а$/u', $lw) ? $rep('а', 'и') : $rep('а', 'ы');
            return $w; // женские фамилии на согласный не склоняются
        }
        foreach (['ский' => 'ского', 'ской' => 'ского', 'ецкий' => 'ецкого', 'цкой' => 'цкого', 'цкий' => 'цкого', 'ый' => 'ого', 'ий' => 'ия'] as $a => $b) if ($end($a)) return $rep($a, $b);
        foreach (['ов', 'ев', 'ёв', 'ин', 'ын'] as $a) if ($end($a)) return $w . 'а';
        if (preg_match('/[оеэиыую]$/u', $lw) || $end('ко') || $end('енко') || $end('аго') || $end('яго')) return $w;
        if ($end('ь')) return $rep('ь', 'я');
        if ($end('й')) return $rep('й', 'я');
        if (preg_match('/[бвгджзклмнпрстфхцчшщ]$/u', $lw)) return $w . 'а';
        return $w;
    }
    // имя
    $fleeting = ['павел' => 'Павла', 'лев' => 'Льва', 'пётр' => 'Петра', 'петр' => 'Петра'];
    if ($g === 'm' && isset($fleeting[$lw])) return $fleeting[$lw];
    if ($g === 'f') {
        if ($end('ия')) return $rep('ия', 'ии');
        if ($end('ья')) return $rep('ья', 'ьи');
        if ($end('а')) return preg_match('/[гкхжшщч]а$/u', $lw) ? $rep('а', 'и') : $rep('а', 'ы');
        if ($end('я')) return $rep('я', 'и');
        if ($end('ь')) return $rep('ь', 'и');
        return $w;
    }
    if ($end('ий')) return $rep('ий', 'ия');
    if ($end('ей')) return $rep('ей', 'ея');
    if ($end('й')) return $rep('й', 'я');
    if ($end('а')) return $rep('а', 'ы');
    if ($end('я')) return $rep('я', 'и');
    if ($end('ь')) return $rep('ь', 'я');
    if (preg_match('/[бвгджзклмнпрстфхцчшщ]$/u', $lw)) return $w . 'а';
    return $w;
}

/** ФИО целиком в родительном падеже: Иванов Иван Иванович -> Иванова Ивана Ивановича. */
function ctr_fio_gen(string $fio): string
{
    $p = preg_split('/\s+/u', trim($fio)) ?: [];
    $g = ctr_fio_gender($fio);
    if (count($p) >= 3) return ctr_name_gen($p[0], $g, 'fam') . ' ' . ctr_name_gen($p[1], $g, 'im') . ' ' . ctr_name_gen($p[2], $g, 'ot');
    if (count($p) === 2) {
        // «Имя Фамилия» (Ольга Петрова) против «Фамилия Имя» (Иванов Иван)
        if (preg_match('/(ова|ева|ёва|ина|ына|ская|цкая|ский|цкий|ой)$/u', mb_strtolower($p[1]))
            && !preg_match('/(ова|ева|ёва|ина|ына|ская|цкая|ский|цкий)$/u', mb_strtolower($p[0]))) {
            return ctr_name_gen($p[0], $g, 'im') . ' ' . ctr_name_gen($p[1], $g, 'fam');
        }
        return ctr_name_gen($p[0], $g, 'fam') . ' ' . ctr_name_gen($p[1], $g, 'im');
    }
    return $fio;
}

function ctr_fio_short(string $fio): string
{
    $p = preg_split('/\s+/u', trim($fio)) ?: [];
    if (count($p) >= 3) return $p[0] . ' ' . mb_strtoupper(mb_substr($p[1], 0, 1)) . '. ' . mb_strtoupper(mb_substr($p[2], 0, 1)) . '.';
    if (count($p) === 2) return $p[0] . ' ' . mb_strtoupper(mb_substr($p[1], 0, 1)) . '.';
    return $fio;
}

/* ---------- валидация реквизитов ---------- */

function ctr_inn_valid(string $inn): bool
{
    if (!preg_match('/^\d{10}$|^\d{12}$/', $inn)) return false;
    $d = array_map('intval', str_split($inn));
    $sum = function (array $w) use ($d): int {
        $s = 0; foreach ($w as $i => $k) $s += $k * $d[$i];
        return $s % 11 % 10;
    };
    if (strlen($inn) === 10) {
        return $sum([2,4,10,3,5,9,4,6,8]) === $d[9];
    }
    return $sum([7,2,4,10,3,5,9,4,6,8]) === $d[10]
        && $sum([3,7,2,4,10,3,5,9,4,6,8]) === $d[11];
}

function ctr_ogrn_valid(string $ogrn, bool $ip): bool
{
    $len = $ip ? 15 : 13;
    if (!preg_match('/^\d{' . $len . '}$/', $ogrn)) return false;
    $base = (int)substr($ogrn, 0, $len - 1);
    return $base % ($ip ? 13 : 11) % 10 === (int)$ogrn[$len - 1];
}

/* =====================================================================
   ТЕКСТ ДОГОВОРА — единый для PDF, DOCX и предпросмотра.
   Возвращает массив блоков: row / title / sub / h / p / cols.
   ===================================================================== */

function ctr_client_preamble(array $c): string
{
    $name = trim((string)$c['client_name']);
    $inn  = trim((string)$c['client_inn']);
    $ogrn = trim((string)$c['client_ogrn']);
    $kpp  = trim((string)$c['client_kpp']);
    switch ($c['client_type']) {
        case 'ooo':
            $co = preg_replace('/^(ООО|Общество с ограниченной ответственностью)\s*/iu', '', $name);
            $co = trim((string)$co, " \t«»\"'");
            $s = 'Общество с ограниченной ответственностью «' . $co . '» (ОГРН ' . $ogrn . ', ИНН ' . $inn . ($kpp !== '' ? ', КПП ' . $kpp : '') . ')';
            $signer = trim((string)$c['client_signer']);
            $basis  = trim((string)$c['client_basis']) ?: 'Устава';
            if ($basis === 'Устав') $basis = 'Устава';
            if ($basis === 'Доверенность') $basis = 'Доверенности';
            if ($signer !== '') {
                $g = ctr_fio_gender($signer);
                $s .= ', в лице ' . ctr_fio_gen($signer) . ', действующ' . ($g === 'f' ? 'ей' : 'его') . ' на основании ' . $basis;
            }
            return $s;
        case 'ip':
            return 'Индивидуальный предприниматель ' . $name . ' (ОГРНИП ' . $ogrn . ', ИНН ' . $inn . ')';
        case 'npd':
            return $name . ', применяющ' . (ctr_fio_gender($name) === 'f' ? 'ая' : 'ий') . ' специальный налоговый режим «Налог на профессиональный доход» (самозанят' . (ctr_fio_gender($name) === 'f' ? 'ая' : 'ый') . '), ИНН ' . $inn;
        default:
            $s = $name;
            $p = trim((string)$c['client_passport']);
            if ($p !== '') $s .= ', паспорт: ' . $p;
            if ($inn !== '') $s .= ', ИНН ' . $inn;
            return $s;
    }
}

function ctr_blocks(array $c): array
{
    $B = [];
    $type = (string)$c['service_type'];
    $isSale = $type === 'sale';
    $svc  = trim((string)$c['service_name']);
    $desc = trim((string)($c['service_desc'] ?? ''));
    $url  = trim((string)($c['site_url'] ?? ''));
    $price = (int)$c['price_kop'];
    $pct   = (int)$c['prepay_pct'];
    $payDays = max(1, (int)$c['pay_days']);
    $accDays = max(1, (int)$c['accept_days']);
    $warDays = max(0, (int)$c['warranty_days']);
    $rounds  = max(0, (int)$c['edits_rounds']);
    $execName = trim((string)$c['exec_name']);
    $execInn  = trim((string)$c['exec_inn']);

    $titles = [
        'sale'   => 'отчуждения исключительного права на готовый сайт',
        'adapt'  => 'возмездного оказания услуг по адаптации сайта',
        'custom' => 'авторского заказа на разработку сайта',
    ];
    $B[] = ['t' => 'row', 'l' => 'г. ' . trim((string)$c['city']), 'r' => ctr_ru_date((string)$c['doc_date'])];
    $B[] = ['t' => 'title', 'text' => 'ДОГОВОР № ' . trim((string)$c['num'])];
    $B[] = ['t' => 'sub', 'text' => $titles[$type] ?? $titles['sale']];

    $cg = ctr_fio_gender((string)$c['client_name']);
    $eg = ctr_fio_gender($execName);
    $clientWord = $c['client_type'] === 'ooo' ? 'именуемое' : ($cg === 'f' ? 'именуемая' : 'именуемый');
    $execWord = $eg === 'f' ? 'именуемая' : 'именуемый';
    $B[] = ['t' => 'p', 'indent' => true, 'text' =>
        ctr_client_preamble($c) . ', ' . $clientWord . ' в дальнейшем «Заказчик», с одной стороны, и ' . $execName .
        ', применяющ' . ($eg === 'f' ? 'ая' : 'ий') . ' специальный налоговый режим «Налог на профессиональный доход» (Федеральный закон от 27.11.2018 № 422-ФЗ), ИНН ' . $execInn .
        ', ' . $execWord . ' в дальнейшем «Исполнитель», с другой стороны, совместно именуемые «Стороны», заключили настоящий Договор (далее — Договор) о нижеследующем:'];

    /* 1. Предмет */
    $B[] = ['t' => 'h', 'text' => '1. ПРЕДМЕТ ДОГОВОРА'];
    if ($isSale) {
        $subj = 'Исполнитель обязуется передать Заказчику готовый сайт «' . $svc . '» (далее — Сайт), включая все исходные файлы (HTML, CSS, JavaScript, изображения и иные материалы, входящие в состав Сайта), и отчуждить Заказчику исключительное право на Сайт в полном объёме, а Заказчик обязуется принять Сайт и уплатить обусловленную Договором цену.';
    } elseif ($type === 'adapt') {
        $subj = 'Исполнитель обязуется оказать Заказчику услуги по адаптации готового сайта «' . $svc . '» под требования Заказчика (далее — Услуги), передать Заказчику результат Услуг — адаптированный сайт, включая исходные файлы, — и исключительное право на него в полном объёме, а Заказчик обязуется принять результат Услуг и оплатить его.';
    } else {
        $subj = 'Исполнитель обязуется по заданию Заказчика создать (разработать) сайт «' . $svc . '» (далее — Сайт), передать Заказчику Сайт, включая все исходные файлы, и отчуждить Заказчику исключительное право на Сайт в полном объёме, а Заказчик обязуется принять Сайт и уплатить обусловленную Договором цену.';
    }
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '1.1. ' . $subj];
    if ($desc !== '') {
        $B[] = ['t' => 'p', 'indent' => true, 'text' => '1.2. Состав и характеристики ' . ($type === 'adapt' ? 'Услуг' : 'Сайта') . ': ' . $desc];
        $n = 3;
    } else { $n = 2; }
    if ($url !== '') {
        $B[] = ['t' => 'p', 'indent' => true, 'text' => '1.' . $n . '. ' . ($isSale ? 'Демонстрационная версия Сайта' : 'Материалы и референсы') . ' доступны по адресу: ' . $url . '.'];
        $n++;
    }
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '1.' . $n . '. Исполнитель гарантирует, что обладает всеми правами и полномочиями, необходимыми для ' . ($type === 'adapt' ? 'оказания Услуг и передачи исключительного права на результат Услуг' : 'передачи Сайта и отчуждения исключительного права на него') . '.'];
    $n++;
    if (!$isSale) {
        $B[] = ['t' => 'p', 'indent' => true, 'text' => '1.' . $n . '. Заказчик своевременно предоставляет Исполнителю тексты, изображения и иные материалы, необходимые для исполнения Договора, и гарантирует правомерность их использования и передачи Исполнителю.'];
    } else {
        $B[] = ['t' => 'p', 'indent' => true, 'text' => '1.' . $n . '. Сайт передаётся в состоянии, соответствующем демонстрационной версии и описанию в п. 1.2 Договора. Доработки сверх указанного состава оформляются отдельным соглашением Сторон.'];
    }

    /* 2. Цена и расчёты */
    $B[] = ['t' => 'h', 'text' => '2. ЦЕНА ДОГОВОРА И ПОРЯДОК РАСЧЁТОВ'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '2.1. Цена Договора составляет ' . ctr_price_words($price) . '. Вознаграждение за отчуждение исключительного права ' . ($type === 'adapt' ? 'на результат Услуг ' : 'на Сайт ') . 'в полном объёме включено в цену Договора и отдельной оплате не подлежит.'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '2.2. НДС не облагается: Исполнитель применяет специальный налоговый режим «Налог на профессиональный доход» и не признаётся налогоплательщиком налога на добавленную стоимость (ч. 9 ст. 2 Федерального закона от 27.11.2018 № 422-ФЗ).'];
    if ($pct >= 100) {
        $pay = 'Заказчик уплачивает 100% цены Договора в порядке предварительной оплаты в течение ' . $payDays . ' ' . ctr_plural($payDays, 'рабочего дня', 'рабочих дней', 'рабочих дней') . ' с даты подписания Договора.';
    } elseif ($pct > 0) {
        $adv = (int)round($price * $pct / 100);
        $rest = $price - $adv;
        $pay = 'Заказчик уплачивает аванс в размере ' . $pct . '% цены Договора — ' . ctr_price_words($adv) . ' — в течение ' . $payDays . ' ' . ctr_plural($payDays, 'рабочего дня', 'рабочих дней', 'рабочих дней') . ' с даты подписания Договора. Оставшуюся сумму в размере ' . ctr_price_words($rest) . ' Заказчик уплачивает в течение ' . $payDays . ' ' . ctr_plural($payDays, 'рабочего дня', 'рабочих дней', 'рабочих дней') . ' с даты приёмки результата.';
    } else {
        $pay = 'Оплата производится в порядке постоплаты: в течение ' . $payDays . ' ' . ctr_plural($payDays, 'рабочего дня', 'рабочих дней', 'рабочих дней') . ' с даты приёмки результата Заказчиком.';
    }
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '2.3. ' . $pay];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '2.4. Оплата производится безналичным переводом денежных средств по реквизитам Исполнителя, указанным в разделе 10 Договора, либо иным согласованным Сторонами способом (в том числе переводом по номеру телефона через СБП). Обязательство Заказчика по оплате считается исполненным с даты зачисления денежных средств на счёт Исполнителя.'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '2.5. Исполнитель обязуется сформировать и передать Заказчику чек, предусмотренный Федеральным законом № 422-ФЗ (приложение «Мой налог»), в порядке и сроки, установленные ст. 14 указанного закона. Чек передаётся в электронном виде по контактам Заказчика, указанным в разделе 10 Договора или в переписке Сторон.'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '2.6. Исполнитель самостоятельно уплачивает налог на профессиональный доход с полученных вознаграждений. Заказчик не является налоговым агентом Исполнителя, НДФЛ не удерживает, страховые взносы не начисляет. В случае утраты статуса плательщика НПД Исполнитель обязуется письменно уведомить об этом Заказчика в течение 3 (трёх) рабочих дней.'];

    /* 3. Сроки и сдача-приёмка */
    $B[] = ['t' => 'h', 'text' => '3. СРОКИ И ПОРЯДОК СДАЧИ-ПРИЁМКИ'];
    if ((string)$c['deadline_type'] === 'date' && (string)$c['deadline_date'] !== '') {
        $dl = 'Исполнитель передаёт Заказчику результат не позднее ' . ctr_ru_date((string)$c['deadline_date']) . '.';
    } else {
        $dd = max(1, (int)$c['deadline_days']);
        $from = $pct > 0 ? 'с момента получения ' . ($pct >= 100 ? 'оплаты' : 'аванса') : 'с даты подписания Договора';
        $dl = 'Исполнитель передаёт Заказчику результат в течение ' . $dd . ' ' . ctr_plural($dd, 'календарного дня', 'календарных дней', 'календарных дней') . ' ' . $from . '.';
    }
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '3.1. ' . $dl];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '3.2. Результат передаётся в электронном виде: архив файлов направляется по контактам Заказчика, указанным в разделе 10 Договора или в переписке Сторон, либо, по согласованию Сторон, размещается на хостинге Заказчика. Факт передачи подтверждается сообщением Исполнителя по указанным контактам.'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '3.3. Заказчик в течение ' . $accDays . ' ' . ctr_plural($accDays, 'рабочего дня', 'рабочих дней', 'рабочих дней') . ' с даты получения результата рассматривает его и подписывает акт сдачи-приёмки либо направляет Исполнителю мотивированный отказ с перечнем конкретных недостатков. При неполучении Исполнителем подписанного акта или мотивированного отказа в указанный срок результат считается принятым Заказчиком без замечаний, а акт — подписанным Исполнителем в одностороннем порядке. Подтверждение приёмки по электронной почте или в мессенджере признаётся надлежащей приёмкой.'];
    if (!$isSale && $rounds > 0) {
        $B[] = ['t' => 'p', 'indent' => true, 'text' => '3.4. В цену Договора включено ' . $rounds . ' ' . ctr_plural($rounds, 'раунд', 'раунда', 'раундов') . ' правок по замечаниям Заказчика, не изменяющим предмет Договора. Правки вносятся в согласованный Сторонами срок.'];
        $k = 5;
    } else { $k = 4; }
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '3.' . $k . '. Недостатки, допущенные по вине Исполнителя, устраняются Исполнителем безвозмездно в согласованный Сторонами разумный срок.'];
    if ($warDays > 0) {
        $k++;
        $B[] = ['t' => 'p', 'indent' => true, 'text' => '3.' . $k . '. Гарантийный срок на результат составляет ' . $warDays . ' ' . ctr_plural($warDays, 'календарный день', 'календарных дня', 'календарных дней') . ' с даты приёмки: выявленные в этот период ошибки и дефекты, возникшие по вине Исполнителя, устраняются им безвозмездно. Гарантия не распространяется на изменения, внесённые Заказчиком или третьими лицами, и на сбои оборудования, хостинга и сторонних сервисов.'];
    }

    /* 4. Права и обязанности */
    $B[] = ['t' => 'h', 'text' => '4. ПРАВА И ОБЯЗАННОСТИ СТОРОН'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '4.1. Исполнитель обязуется: выполнить обязательства качественно и в срок; информировать Заказчика о ходе исполнения по его запросу; незамедлительно сообщать об обстоятельствах, препятствующих исполнению; передать результат и исключительное право в объёме, предусмотренном Договором.'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '4.2. Заказчик обязуется: своевременно предоставлять необходимые материалы и обратную связь; принять результат в порядке раздела 3 Договора; оплатить цену Договора в порядке раздела 2 Договора.'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '4.3. Исполнитель вправе привлекать к исполнению третьих лиц, оставаясь ответственным перед Заказчиком за результат их работы.'];

    /* 5. Исключительные права */
    $B[] = ['t' => 'h', 'text' => '5. ИСКЛЮЧИТЕЛЬНЫЕ ПРАВА'];
    $obj = $type === 'adapt' ? 'результат Услуг (адаптированный Сайт), включая все внесённые изменения,' : 'Сайт (результат Услуг)';
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '5.1. Исключительное право на ' . $obj . ' в полном объёме переходит к Заказчику с момента полной оплаты цены Договора и передачи результата (ст. 1234, 1285, 1296 Гражданского кодекса РФ). С этого момента Заказчик вправе использовать результат любым не противоречащим закону способом, в том числе размещать в сети «Интернет», изменять, дополнять, доводить до всеобщего сведения и передавать права третьим лицам.'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '5.2. Исполнитель даёт согласие на использование результата без указания своего имени (анонимно), а также на внесение в результат изменений, сокращений и дополнений (переработку) в соответствии со ст. 1266 ГК РФ. Личные неимущественные права автора сохраняются за Исполнителем и неотчуждаемы.'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '5.3. Исполнитель гарантирует, что результат создан его творческим трудом, на момент передачи не обременён правами третьих лиц, не заложен и не находится под арестом. Компоненты с открытыми лицензиями и стоковые материалы, если они входят в состав результата, используются в рамках соответствующих лицензий; сведения о них предоставляются Заказчику по запросу.'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '5.4. Исполнитель вправе размещать изображения результата и ссылку на него в своём портфолио, если Заказчик не заявил письменный запрет.'];

    /* 6. Ответственность */
    $B[] = ['t' => 'h', 'text' => '6. ОТВЕТСТВЕННОСТЬ СТОРОН'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '6.1. За нарушение сроков оплаты Заказчик по письменному требованию Исполнителя уплачивает неустойку в размере 0,1% от просроченной суммы за каждый день просрочки, но не более 10% цены Договора.'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '6.2. За нарушение срока передачи результата Исполнитель по письменному требованию Заказчика уплачивает неустойку в размере 0,1% от цены Договора за каждый день просрочки, но не более 10% цены Договора.'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '6.3. Совокупный размер ответственности каждой из Сторон по Договору ограничивается ценой Договора. Упущенная выгода возмещению не подлежит, если иное прямо не предусмотрено законодательством РФ.'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '6.4. Стороны освобождаются от ответственности за неисполнение обязательств, если оно вызвано обстоятельствами непреодолимой силы (форс-мажор). Сторона, для которой создалась невозможность исполнения, обязана уведомить другую Сторону в разумный срок.'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '6.5. В остальном Стороны несут ответственность в соответствии с законодательством Российской Федерации.'];

    /* 7. Конфиденциальность и ПДн */
    $B[] = ['t' => 'h', 'text' => '7. КОНФИДЕНЦИАЛЬНОСТЬ И ПЕРСОНАЛЬНЫЕ ДАННЫЕ'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '7.1. Стороны обязуются не разглашать третьим лицам конфиденциальную информацию, полученную при исполнении Договора (условия Договора, материалы, доступы, переписку), в течение срока действия Договора и 3 (трёх) лет после его прекращения, кроме случаев, предусмотренных законом.'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '7.2. Стороны дают друг другу согласие на обработку персональных данных, указанных в Договоре и в переписке, исключительно в целях заключения и исполнения Договора в соответствии с Федеральным законом от 27.07.2006 № 152-ФЗ «О персональных данных».'];

    /* 8. Споры */
    $B[] = ['t' => 'h', 'text' => '8. РАЗРЕШЕНИЕ СПОРОВ'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '8.1. Все споры и разногласия Стороны стремятся урегулировать путём переговоров. Претензионный порядок обязателен: срок ответа на претензию — 10 (десять) рабочих дней с даты её получения. Претензия направляется по контактам, указанным в разделе 10 Договора, в том числе в электронном виде.'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '8.2. При недостижении согласия спор передаётся на рассмотрение суда в соответствии с законодательством Российской Федерации.'];

    /* 9. Прочие условия */
    $B[] = ['t' => 'h', 'text' => '9. СРОК ДЕЙСТВИЯ И ПРОЧИЕ УСЛОВИЯ'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '9.1. Договор вступает в силу с даты его подписания обеими Сторонами и действует до полного исполнения Сторонами своих обязательств.'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '9.2. Стороны признают юридическую силу документов и сообщений, направленных по электронной почте и в мессенджерах (ВКонтакте, Telegram) по контактам, указанным в разделе 10 Договора и в переписке Сторон. Такие документы считаются подписанными простой электронной подписью (п. 2 ст. 160, п. 2 ст. 434 ГК РФ); ключом простой электронной подписи признаётся доступ отправителя к соответствующему аккаунту (адресу почты, профилю мессенджера). Обмен сканированными копиями подписанного Договора признаётся равнозначным обмену оригиналами.'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '9.3. Стороны договорились, что факсимильное воспроизведение подписи Исполнителя (графическое изображение собственноручной подписи) признаётся аналогом собственноручной подписи Исполнителя на Договоре, актах, счетах и иных документах, связанных с исполнением Договора (п. 2 ст. 160 ГК РФ).'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '9.4. Все изменения и дополнения к Договору действительны, если совершены в письменной форме, в том числе в порядке п. 9.2 Договора, и подписаны обеими Сторонами.'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '9.5. Договор составлен в двух экземплярах, имеющих равную юридическую силу, по одному для каждой Стороны.'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '9.6. Заказчик вправе подписать Договор простой электронной подписью (ПЭП) в личном кабинете на сайте Исполнителя: одноразовый код направляется на адрес электронной почты Заказчика, вводится на странице подписания и фиксируется в протоколе подписания (п. 2 ст. 160, п. 2 ст. 434 ГК РФ, ст. 6 Федерального закона от 06.04.2011 № 63-ФЗ). Условия применения ПЭП — в Приложении № 1 к Договору. Договор, подписанный ПЭП, имеет юридическую силу оригинала. Заказчик также вправе подписать Договор собственноручно на бумаге и загрузить скан-копию подписанного листа; такая скан-копия равнозначна оригиналу (п. 9.2).'];
    $extra = trim((string)($c['extra'] ?? ''));
    if ($extra !== '') {
        $B[] = ['t' => 'p', 'indent' => true, 'text' => '9.7. Особые условия: ' . $extra];
    }

    /* 10. Реквизиты и подписи */
    $B[] = ['t' => 'h', 'text' => '10. РЕКВИЗИТЫ И ПОДПИСИ СТОРОН'];
    $L = [];
    $ct = (string)$c['client_type'];
    if ($ct === 'ooo') {
        $co = trim((string)preg_replace('/^(ООО|Общество с ограниченной ответственностью)\s*/iu', '', (string)$c['client_name']), " \t«»\"'");
        $L[] = 'ЗАКАЗЧИК:';
        $L[] = 'ООО «' . $co . '»';
        if (trim((string)$c['client_address']) !== '') $L[] = 'Адрес: ' . trim((string)$c['client_address']);
        $L[] = 'ИНН ' . $c['client_inn'] . (trim((string)$c['client_kpp']) !== '' ? ' / КПП ' . $c['client_kpp'] : '');
        $L[] = 'ОГРН ' . $c['client_ogrn'];
    } elseif ($ct === 'ip') {
        $L[] = 'ЗАКАЗЧИК:';
        $L[] = 'ИП ' . $c['client_name'];
        if (trim((string)$c['client_address']) !== '') $L[] = 'Адрес: ' . trim((string)$c['client_address']);
        $L[] = 'ИНН ' . $c['client_inn'];
        $L[] = 'ОГРНИП ' . $c['client_ogrn'];
    } else {
        $L[] = 'ЗАКАЗЧИК:';
        $L[] = (string)$c['client_name'];
        if ($ct === 'npd') $L[] = 'Самозанятый (плательщик НПД)';
        if (trim((string)$c['client_address']) !== '') $L[] = 'Адрес: ' . trim((string)$c['client_address']);
        if (trim((string)$c['client_inn']) !== '') $L[] = 'ИНН ' . $c['client_inn'];
        if ($ct === 'fiz' && trim((string)$c['client_passport']) !== '') $L[] = 'Паспорт: ' . trim((string)$c['client_passport']);
    }
    if (trim((string)$c['client_email']) !== '') $L[] = 'Email: ' . trim((string)$c['client_email']);
    if (trim((string)$c['client_phone']) !== '') $L[] = 'Тел.: ' . trim((string)$c['client_phone']);
    $signerName = $ct === 'ooo' && trim((string)$c['client_signer']) !== '' ? (string)$c['client_signer'] : (string)$c['client_name'];
    $sigRow = ctr_signature_row((int)($c['id'] ?? 0));
    $L[] = '';
    if ($sigRow) {
        foreach (ctr_client_sign_lines($c, $sigRow) as $ln) $L[] = $ln;
    } else {
        $L[] = '_________________ / ' . ctr_fio_short($signerName) . ' /';
    }

    $R = [];
    $R[] = 'ИСПОЛНИТЕЛЬ:';
    $R[] = (string)$c['exec_name'];
    $R[] = 'Самозанятый (плательщик НПД)';
    $R[] = 'ИНН ' . $c['exec_inn'];
    if (trim((string)$c['exec_address']) !== '') $R[] = 'Адрес: ' . trim((string)$c['exec_address']);
    if (trim((string)$c['exec_phone']) !== '') $R[] = 'Тел.: ' . trim((string)$c['exec_phone']);
    if (trim((string)$c['exec_email']) !== '') $R[] = 'Email: ' . trim((string)$c['exec_email']);
    if (trim((string)$c['exec_bank']) !== '') $R[] = 'Банк: ' . trim((string)$c['exec_bank']);
    if (trim((string)$c['exec_bik']) !== '') $R[] = 'БИК ' . $c['exec_bik'];
    if (trim((string)$c['exec_account']) !== '') $R[] = 'Счёт ' . $c['exec_account'];
    if (trim((string)$c['exec_corr']) !== '') $R[] = 'к/с ' . $c['exec_corr'];
    $R[] = '';
    $R[] = '/ ' . ctr_fio_short((string)$c['exec_name']) . ' /';

    $B[] = ['t' => 'cols', 'l' => $L, 'r' => $R, 'sig' => ctr_signature_path()];
    if ($sigRow) {
        $B = array_merge($B, ctr_sign_doc_blocks($c, $sigRow));
    }
    $B = array_merge($B, ctr_sign_annex_blocks($c));
    return $B;
}

/* ---------- подпись заказчика: тексты для документа ---------- */

/** ФИО подписанта: для ООО — директор, иначе сам заказчик. */
function ctr_sign_signer_name(array $c): string
{
    if ((string)($c['client_type'] ?? '') === 'ooo' && trim((string)($c['client_signer'] ?? '')) !== '') {
        return trim((string)$c['client_signer']);
    }
    return trim((string)($c['client_name'] ?? ''));
}

/** Дата/время протокола: 24.12.2026 14:32:10 (MSK). */
function ctr_sign_dt(string $iso): string
{
    $ts = strtotime($iso);
    if ($ts === false) return $iso;
    return date('d.m.Y H:i:s', $ts) . ' (' . date('T', $ts) . ')';
}

function ctr_sign_scan_path(array|string|null $sig): ?string
{
    if (is_array($sig)) $sig = (string)($sig['scan_file'] ?? '');
    $name = basename((string)$sig);
    if ($name === '') return null;
    $p = ctr_dir() . '/sign/' . $name;
    return is_file($p) ? $p : null;
}

/** Строки в блоке «Реквизиты и подписи» на стороне заказчика. */
function ctr_client_sign_lines(array $c, array $sig): array
{
    $name = ctr_sign_signer_name($c);
    $out  = ['_________________ / ' . ctr_fio_short($name) . ' /'];
    $out[] = '';
    if ((string)$sig['method'] === 'pes') {
        $out[] = 'Подписано простой электронной подписью';
        $out[] = ctr_sign_dt((string)$sig['signed_at']);
        $out[] = 'Ключ: ' . (string)$sig['signer_email'];
        $out[] = 'Код: ' . (string)$sig['code_hint']
            . ((string)$sig['doc_hash'] !== '' ? ', SHA-256: ' . substr((string)$sig['doc_hash'], 0, 16) . '…' : '');
        $out[] = 'Протокол подписания — на следующей странице';
    } else {
        $out[] = 'Подписано собственноручно';
        $out[] = 'Скан загружен: ' . ctr_sign_dt((string)$sig['signed_at']);
        $out[] = 'Скан-копия — на следующей странице';
    }
    return $out;
}

/** Протокол ПЭП или лист со сканом — после раздела 10. */
function ctr_sign_doc_blocks(array $c, array $sig): array
{
    $B = [['t' => 'pagebreak']];
    $num  = (string)$c['num'];
    $date = ctr_ru_date((string)$c['doc_date']);

    if ((string)$sig['method'] === 'pes') {
        $B[] = ['t' => 'title', 'text' => 'ПРОТОКОЛ ПОДПИСАНИЯ'];
        $B[] = ['t' => 'sub', 'text' => 'документа простой электронной подписью к Договору № ' . $num . ' от ' . $date];
        $B[] = ['t' => 'p', 'text' => 'Настоящий протокол подтверждает, что Договор № ' . $num . ' от ' . $date . ' (далее — Документ) подписан Заказчиком простой электронной подписью (ПЭП) в порядке, предусмотренном п. 9.2 и п. 9.6 Документа и Приложением № 1 к нему.'];
        $rows = [
            'Документ'                  => 'Договор № ' . $num . ' от ' . $date,
            'Заказчик (владелец ключа)' => ctr_sign_signer_name($c),
            'Адрес электронной почты'   => (string)$sig['signer_email'],
            'Учётная запись на сайте'   => (int)($sig['user_id'] ?? 0) > 0 ? 'ID ' . (int)$sig['user_id'] . ' (личный кабинет)' : '—',
            'Способ подтверждения'      => 'одноразовый код, направленный на указанный адрес электронной почты',
            'Дата и время подписания'   => ctr_sign_dt((string)$sig['signed_at']),
            'Код подтверждения'         => (string)$sig['code_hint'],
            'IP-адрес'                  => (string)$sig['ip'],
            'Отпечаток Документа'       => (string)$sig['doc_hash'] !== '' ? (string)$sig['doc_hash'] : '—',
            'Версия до подписания'      => (string)$sig['doc_file'] !== '' ? 'архивная копия ' . (string)$sig['doc_file'] : '—',
        ];
        foreach ($rows as $k => $v) $B[] = ['t' => 'p', 'text' => $k . ': ' . $v];
        $B[] = ['t' => 'p', 'text' => 'Подписание выполнено на сайте Исполнителя ' . rtrim((string)(cfg()['site_url'] ?? ''), '/') . '. Факт ввода верного кода подтверждения зафиксирован сервером Исполнителя; отпечаток (SHA-256) версии Документа до подписания позволяет проверить, что подписан именно тот текст, который был направлен Заказчику. Технические данные (IP-адрес, браузер) и журнал событий сохранены у Исполнителя.'];
        $B[] = ['t' => 'p', 'text' => ''];
        $B[] = ['t' => 'p', 'text' => 'Правовое основание: п. 2 ст. 160, п. 2 ст. 434 ГК РФ; ч. 1 ст. 6 Федерального закона от 06.04.2011 № 63-ФЗ «Об электронной подписи»; п. 9.2, 9.6 Договора; Приложение № 1 к Договору. Документ, подписанный ПЭП, имеет юридическую силу оригинала.'];
        $B[] = ['t' => 'p', 'text' => 'ИСПОЛНИТЕЛЬ: ' . (string)$c['exec_name'] . ', ИНН ' . (string)$c['exec_inn'] . ' — подпись проставлена в разделе 10 Договора.'];
        $B[] = ['t' => 'p', 'text' => 'ЗАКАЗЧИК: ' . ctr_sign_signer_name($c) . ' — подписано ПЭП ' . ctr_sign_dt((string)$sig['signed_at']) . ', код ' . (string)$sig['code_hint'] . '.'];
        return $B;
    }

    $B[] = ['t' => 'title', 'text' => 'ЛИСТ ПОДПИСАНИЯ'];
    $B[] = ['t' => 'sub', 'text' => 'скан-копия листа, подписанного Заказчиком собственноручно, к Договору № ' . $num . ' от ' . $date];
    $B[] = ['t' => 'p', 'text' => 'Настоящий лист содержит скан-копию подписанного Заказчиком листа Договора № ' . $num . ' от ' . $date . ' (раздел 10 «Реквизиты и подписи сторон»). Подпись на скане признаётся собственноручной подписью Заказчика, а скан-копия — равнозначной оригиналу в порядке п. 9.2 Договора.'];
    $B[] = ['t' => 'p', 'text' => 'Заказчик: ' . ctr_sign_signer_name($c) . '. Дата загрузки скана: ' . ctr_sign_dt((string)$sig['signed_at']) . '. Файл: ' . (string)$sig['scan_file'] . ', SHA-256: ' . (string)$sig['scan_hash'] . '.'];
    $path = ctr_sign_scan_path($sig);
    if ($path) {
        $B[] = ['t' => 'img', 'path' => $path, 'maxw' => 458, 'maxh' => 608];
    } else {
        $B[] = ['t' => 'p', 'text' => 'Файл скана недоступен. Обратитесь к Исполнителю.'];
    }
    $B[] = ['t' => 'p', 'text' => 'Оригинал подписанного Документа на бумаге находится у Заказчика. Стороны подтверждают, что обмен сканированными копиями равнозначен обмену оригиналами (п. 9.2 Договора).'];
    return $B;
}

/** Приложение № 1 — соглашение о ПЭП. Печатается в каждом договоре. */
function ctr_sign_annex_blocks(array $c): array
{
    $num  = (string)$c['num'];
    $date = ctr_ru_date((string)$c['doc_date']);
    $B = [['t' => 'pagebreak']];
    $B[] = ['t' => 'title', 'text' => 'ПРИЛОЖЕНИЕ № 1'];
    $B[] = ['t' => 'sub', 'text' => 'к Договору № ' . $num . ' от ' . $date];
    $B[] = ['t' => 'h', 'text' => 'СОГЛАШЕНИЕ ОБ ИСПОЛЬЗОВАНИИ ПРОСТОЙ ЭЛЕКТРОННОЙ ПОДПИСИ'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '1. Термины. Простая электронная подпись (ПЭП) — электронная подпись, которая посредством использования кодов, паролей или иных средств подтверждает факт формирования электронной подписи определённым лицом (ст. 5 Федерального закона от 06.04.2011 № 63-ФЗ «Об электронной подписи»). Ключом ПЭП признаётся совокупность адреса электронной почты Заказчика и одноразового кода подтверждения, направленного на этот адрес. Документ — настоящий Договор со всеми приложениями и дополнительными соглашениями.'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '2. Порядок подписания. Заказчик в личном кабинете на сайте Исполнителя открывает страницу подписания Документа, запрашивает одноразовый код и вводит его в соответствующем поле. С момента ввода верного кода Документ считается подписанным Заказчиком. Подписание собственноручной подписью на бумаге с последующей загрузкой скана регулируется п. 9.2 Договора.'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '3. Правила определения подписанта. Подписантом считается лицо, указанное в Документе в качестве Заказчика (для юридического лица — его уполномоченный представитель), которое имеет доступ к адресу электронной почты, на который направлен код, и ввело этот код в сессии своей учётной записи на сайте Исполнителя. Исполнитель фиксирует в протоколе подписания дату и время, адрес электронной почты, IP-адрес, хеш-значение кода и контрольную сумму (SHA-256) версии Документа до подписания.'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '4. Юридическая сила. ПЭП признаётся Сторонами равнозначной собственноручной подписи в отношении Документа (п. 2 ст. 160, п. 2 ст. 434 ГК РФ, ч. 1 ст. 6 Закона № 63-ФЗ). Документ, подписанный ПЭП, имеет юридическую силу оригинала и может использоваться в качестве доказательства в суде.'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '5. Конфиденциальность кода. Заказчик обязуется не передавать полученные коды третьим лицам и обеспечивать конфиденциальность доступа к своей электронной почте. Риск подписания Документа третьим лицом вследствие разглашения кода или доступа к почте несёт Заказчик.'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '6. Хранение доказательств. Протокол подписания, архивная копия версии Документа до подписания и её контрольная сумма хранятся у Исполнителя не менее 3 (трёх) лет с даты подписания и предоставляются по запросу любой Стороны.'];
    $B[] = ['t' => 'p', 'indent' => true, 'text' => '7. Срок действия. Настоящее Соглашение действует в отношении всех документов, подписываемых Сторонами в рамках Договора, и прекращается одновременно с Договором.'];
    $B[] = ['t' => 'p', 'text' => 'ИСПОЛНИТЕЛЬ: ' . (string)$c['exec_name'] . ', ИНН ' . (string)$c['exec_inn'] . '. ЗАКАЗЧИК: ' . ctr_sign_signer_name($c) . '.'];
    return $B;
}

/* ---------- генерация файлов ---------- */

/** Создаёт/обновляет PDF и DOCX в /dogovora/, возвращает имена файлов. */
function ctr_generate_files(array $c): array
{
    require_once __DIR__ . '/contracts_docs.php';
    $blocks = ctr_blocks($c);
    $dir = ctr_dir();
    $slug = preg_replace('/[^A-Za-z0-9\-]+/', '-', (string)$c['num']);
    $slug = trim((string)$slug, '-') ?: (string)$c['id'];
    $base = 'dogovor-' . (int)$c['id'] . '-' . $slug . '-' . (string)$c['doc_date'];
    $pdfName = $base . '.pdf';
    $docxName = $base . '.docx';
    file_put_contents($dir . '/' . $pdfName, ctr_make_pdf($blocks, 'Договор № ' . $c['num']));
    file_put_contents($dir . '/' . $docxName, ctr_make_docx($blocks, $c));
    // старые файлы с другим именем (после смены номера/даты) убираем
    foreach (['file_pdf' => $pdfName, 'file_docx' => $docxName] as $field => $newName) {
        $old = basename((string)($c[$field] ?? ''));
        if ($old !== '' && $old !== $newName && is_file($dir . '/' . $old)) @unlink($dir . '/' . $old);
    }
    return [$pdfName, $docxName];
}
