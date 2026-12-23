<?php
declare(strict_types=1);
/**
 * Генераторы документов договора: PDF и DOCX без внешних зависимостей.
 *  - PDF: собственная сборка PDF 1.4 c внедрением TTF-шрифта (кириллица),
 *    выравниванием по ширине, подписью-картинкой и нумерацией страниц.
 *  - DOCX: минимальный OOXML-пакет, ZIP собирается на чистом PHP (gzcompress).
 */

/* =====================================================================
   ZIP (для DOCX) — чистый PHP, без ext-zip
   ===================================================================== */

function ctr_zip_build(array $files): string
{
    $out = '';
    $central = '';
    $count = 0;
    $dt = getdate();
    $dosTime = ($dt['hours'] << 11) | ($dt['minutes'] << 5) | intdiv($dt['seconds'], 2);
    $dosDate = (max(0, $dt['year'] - 1980) << 9) | ($dt['mon'] << 5) | $dt['mday'];
    foreach ($files as $name => $data) {
        $crc  = crc32($data);
        $ulen = strlen($data);
        $comp = substr(gzcompress($data, 6), 2, -4); // raw deflate
        $clen = strlen($comp);
        $off  = strlen($out);
        $out .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 8, $dosTime, $dosDate, $crc, $clen, $ulen, strlen($name), 0)
              . $name . $comp;
        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 8, $dosTime, $dosDate, $crc, $clen, $ulen, strlen($name), 0, 0, 0, 0, 0, $off)
                  . $name;
        $count++;
    }
    $cdOff = strlen($out);
    return $out . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($central), $cdOff, 0);
}

/* =====================================================================
   TTF: разбор таблиц для внедрения в PDF
   ===================================================================== */

final class CtrTtf
{
    public string $data;
    public int $units = 1000;
    public array $widths = [];      // gid => advance (font units)
    public array $cmap = [];        // codepoint => gid
    public array $bbox = [0, 0, 1000, 1000];
    public int $ascent = 800, $descent = -200, $capHeight = 700;
    private array $tables = [];

    public function __construct(string $path)
    {
        $this->data = (string)file_get_contents($path);
        $d = $this->data;
        $n = self::u16($d, 4);
        for ($i = 0; $i < $n; $i++) {
            $o = 12 + 16 * $i;
            $this->tables[substr($d, $o, 4)] = [self::u32($d, $o + 8), self::u32($d, $o + 12)];
        }
        $head = $this->tables['head'][0];
        $this->units = self::u16($d, $head + 18) ?: 1000;
        $this->bbox = [self::s16($d, $head + 36), self::s16($d, $head + 38), self::s16($d, $head + 40), self::s16($d, $head + 42)];
        $hhea = $this->tables['hhea'][0];
        $this->ascent  = self::s16($d, $hhea + 4);
        $this->descent = self::s16($d, $hhea + 6);
        $this->capHeight = $this->ascent;
        if (isset($this->tables['OS/2'])) {
            $os2 = $this->tables['OS/2'][0];
            if (self::u16($d, $os2) >= 2 && $this->tables['OS/2'][1] >= 96) {
                $ch = self::s16($d, $os2 + 88);
                if ($ch > 0) $this->capHeight = $ch;
            }
        }
        $numGlyphs = self::u16($d, $this->tables['maxp'][0] + 4);
        $nMetrics  = self::u16($d, $hhea + 34);
        $hmtx = $this->tables['hmtx'][0];
        $last = 0;
        for ($g = 0; $g < $numGlyphs; $g++) {
            if ($g < $nMetrics) $last = self::u16($d, $hmtx + 4 * $g);
            $this->widths[$g] = $last;
        }
        $this->parseCmap();
    }

    private static function u16(string $d, int $o): int { return unpack('n', substr($d, $o, 2))[1]; }
    private static function u32(string $d, int $o): int { return unpack('N', substr($d, $o, 4))[1]; }
    private static function s16(string $d, int $o): int { $v = self::u16($d, $o); return $v >= 32768 ? $v - 65536 : $v; }

    private function parseCmap(): void
    {
        $d = $this->data;
        $base = $this->tables['cmap'][0];
        $n = self::u16($d, $base + 2);
        $best4 = $best12 = null;
        for ($i = 0; $i < $n; $i++) {
            $o = $base + 4 + 8 * $i;
            $plat = self::u16($d, $o);
            $enc  = self::u16($d, $o + 2);
            $off  = $base + self::u32($d, $o + 4);
            $fmt  = self::u16($d, $off);
            if ($fmt === 12 && $plat === 3 && $enc === 10) $best12 = $off;
            if ($fmt === 4 && ($plat === 3 && $enc === 1 || $plat === 0)) $best4 = $off;
        }
        if ($best12 !== null) {
            $groups = self::u32($d, $best12 + 12);
            for ($g = 0; $g < $groups; $g++) {
                $o = $best12 + 16 + 12 * $g;
                $start = self::u32($d, $o);
                $end   = self::u32($d, $o + 4);
                $gid   = self::u32($d, $o + 8);
                for ($cp = $start; $cp <= $end && $cp - $start < 65536; $cp++) $this->cmap[$cp] = $gid + ($cp - $start);
            }
            return;
        }
        if ($best4 !== null) {
            $segX2 = self::u16($d, $best4 + 6);
            $segs = intdiv($segX2, 2);
            $endO = $best4 + 14;
            $startO = $endO + 2 + $segX2;
            $deltaO = $startO + $segX2;
            $rangeO = $deltaO + $segX2;
            for ($s = 0; $s < $segs; $s++) {
                $end = self::u16($d, $endO + 2 * $s);
                $start = self::u16($d, $startO + 2 * $s);
                $delta = self::u16($d, $deltaO + 2 * $s);
                $range = self::u16($d, $rangeO + 2 * $s);
                if ($start === 0xFFFF) continue;
                for ($cp = $start; $cp <= $end; $cp++) {
                    if ($range === 0) {
                        $gid = ($cp + $delta) & 0xFFFF;
                    } else {
                        $addr = $rangeO + 2 * $s + $range + 2 * ($cp - $start);
                        $gid = self::u16($d, $addr);
                        if ($gid !== 0) $gid = ($gid + $delta) & 0xFFFF;
                    }
                    if ($gid !== 0) $this->cmap[$cp] = $gid;
                }
            }
        }
    }

    public function gid(string $ch): int
    {
        $cp = mb_ord($ch, 'UTF-8');
        if ($cp === false) return 0;
        if (isset($this->cmap[$cp])) return $this->cmap[$cp];
        if ($cp === 0xA0) return $this->cmap[32] ?? 0; // nbsp -> space
        return $this->cmap[63] ?? 0; // '?'
    }

    public function width(int $gid): int
    {
        return $this->widths[$gid] ?? 0;
    }

    public function scale(int $v): int
    {
        return (int)round($v * 1000 / $this->units);
    }
}

/* =====================================================================
   PNG/JPG -> сырой RGB (для PDF). GD, либо собственный PNG-декодер.
   ===================================================================== */

/** GD: фон в белый, обрезка по содержимому подписи. */
function ctr_sig_clean_gd(string $bin)
{
    if (!function_exists('imagecreatefromstring')) return false;
    $im = @imagecreatefromstring($bin);
    if ($im === false) return false;
    imagepalettetotruecolor($im);
    $w = imagesx($im); $h = imagesy($im);
    $canvas = imagecreatetruecolor($w, $h);
    $white = imagecolorallocate($canvas, 255, 255, 255);
    imagefill($canvas, 0, 0, $white);
    imagecopy($canvas, $im, 0, 0, 0, 0, $w, $h); // альфа-смешивание с белым
    imagedestroy($im);
    $minX = $w; $minY = $h; $maxX = -1; $maxY = -1;
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $rgb = imagecolorat($canvas, $x, $y);
            $r = ($rgb >> 16) & 255; $g = ($rgb >> 8) & 255; $b = $rgb & 255;
            if ($r >= 232 && $g >= 232 && $b >= 232) {
                imagesetpixel($canvas, $x, $y, $white); // почти белый фон -> чистый белый
            } else {
                if ($x < $minX) $minX = $x;
                if ($x > $maxX) $maxX = $x;
                if ($y < $minY) $minY = $y;
                if ($y > $maxY) $maxY = $y;
            }
        }
    }
    if ($maxX >= 0) {
        $pad = 8;
        $cx = max(0, $minX - $pad); $cy = max(0, $minY - $pad);
        $cw = min($w - $cx, $maxX - $minX + 1 + 2 * $pad);
        $ch = min($h - $cy, $maxY - $minY + 1 + 2 * $pad);
        if ($cw < $w || $ch < $h) $canvas = imagecrop($canvas, ['x' => $cx, 'y' => $cy, 'width' => $cw, 'height' => $ch]);
    }
    return $canvas;
}

function ctr_img_rgb(string $path): ?array
{
    $bin = (string)@file_get_contents($path);
    if ($bin === '') return null;
    $im = ctr_sig_clean_gd($bin);
    if ($im !== false) {
        $w = imagesx($im); $h = imagesy($im);
        if ($w > 640) {
            $im = imagescale($im, 640, (int)round($h * 640 / $w), IMG_BILINEAR_FIXED);
            $w = imagesx($im); $h = imagesy($im);
        }
        $data = '';
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $rgb = imagecolorat($im, $x, $y);
                $r = ($rgb >> 16) & 255; $g = ($rgb >> 8) & 255; $b = $rgb & 255;
                if ($r >= 232 && $g >= 232 && $b >= 232) { $r = $g = $b = 255; } // артефакты масштабирования GD
                $data .= chr($r) . chr($g) . chr($b);
            }
        }
        imagedestroy($im);
        return [$w, $h, $data];
    }
    return ctr_png_decode($bin); // запасной путь без GD
}

/**
 * Скан/фото страницы -> сырой RGB для встраивания в PDF.
 * Без «подписной» обрезки: поворот по EXIF, белый фон, разумный размер.
 */
function ctr_photo_rgb(string $path, int $maxW = 1400, int $maxH = 2000): ?array
{
    $bin = (string)@file_get_contents($path);
    if ($bin === '') return null;
    if (function_exists('imagecreatefromstring')) {
        $im = @imagecreatefromstring($bin);
        if ($im !== false) {
            if (function_exists('exif_read_data') && preg_match('/\.jpe?g$/i', $path)) {
                $ex = @exif_read_data($path);
                $o  = (int)($ex['Orientation'] ?? 1);
                $ang = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
                if ($ang !== 0) {
                    $rot = imagerotate($im, $ang, 0);
                    if ($rot !== false) { imagedestroy($im); $im = $rot; }
                }
            }
            $w = imagesx($im); $h = imagesy($im);
            $scale = min(1.0, $maxW / max(1, $w), $maxH / max(1, $h));
            if ($scale < 1.0) {
                $sc = imagescale($im, max(1, (int)round($w * $scale)), max(1, (int)round($h * $scale)), IMG_BILINEAR_FIXED);
                if ($sc !== false) { imagedestroy($im); $im = $sc; }
            }
            $w = imagesx($im); $h = imagesy($im);
            $canvas = imagecreatetruecolor($w, $h);
            imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
            imagecopy($canvas, $im, 0, 0, 0, 0, $w, $h);
            imagedestroy($im);
            $data = '';
            for ($y = 0; $y < $h; $y++) {
                for ($x = 0; $x < $w; $x++) {
                    $rgb = imagecolorat($canvas, $x, $y);
                    $data .= chr(($rgb >> 16) & 255) . chr(($rgb >> 8) & 255) . chr($rgb & 255);
                }
            }
            imagedestroy($canvas);
            return [$w, $h, $data];
        }
    }
    return ctr_png_decode($bin);
}

/** Минимальный PNG-декодер: 8 бит, без interlace, типы 0/2/3/6. */
function ctr_png_decode(string $bin): ?array
{
    if (substr($bin, 0, 8) !== "\x89PNG\r\n\x1a\n") return null;
    $pos = 8; $ihdr = null; $plte = ''; $trns = ''; $idat = '';
    while ($pos + 8 <= strlen($bin)) {
        $len = unpack('N', substr($bin, $pos, 4))[1];
        $tag = substr($bin, $pos + 4, 4);
        $chunk = substr($bin, $pos + 8, $len);
        if ($tag === 'IHDR') $ihdr = unpack('Nw/Nh/Cbd/Cct/Ccm/Cfl/Cil', $chunk);
        elseif ($tag === 'PLTE') $plte = $chunk;
        elseif ($tag === 'tRNS') $trns = $chunk;
        elseif ($tag === 'IDAT') $idat .= $chunk;
        elseif ($tag === 'IEND') break;
        $pos += 12 + $len;
    }
    if (!$ihdr || $ihdr['bd'] !== 8 || $ihdr['il'] !== 0) return null;
    $ct = $ihdr['ct'];
    $bpp = [0 => 1, 2 => 3, 3 => 1, 6 => 4][$ct] ?? 0;
    if ($bpp === 0) return null;
    $raw = @gzuncompress($idat);
    if ($raw === false) return null;
    $w = $ihdr['w']; $h = $ihdr['h'];
    $stride = $w * $bpp;
    if (strlen($raw) < ($stride + 1) * $h) return null;
    $prev = str_repeat("\0", $stride);
    $rows = [];
    $p = 0;
    for ($y = 0; $y < $h; $y++) {
        $f = ord($raw[$p]); $p++;
        $line = substr($raw, $p, $stride); $p += $stride;
        if ($f === 0) {
            // без фильтра
        } elseif ($f === 2) {
            $new = '';
            for ($i = 0; $i < $stride; $i++) $new .= chr((ord($line[$i]) + ord($prev[$i])) & 255);
            $line = $new;
        } else {
            $new = $line;
            for ($i = 0; $i < $stride; $i++) {
                $a = $i >= $bpp ? ord($new[$i - $bpp]) : 0;
                $b = ord($prev[$i]);
                $c = $i >= $bpp ? ord($prev[$i - $bpp]) : 0;
                $v = ord($line[$i]);
                if ($f === 1) $v += $a;
                elseif ($f === 3) $v += intdiv($a + $b, 2);
                elseif ($f === 4) {
                    $pp = $a + $b - $c;
                    $pa = abs($pp - $a); $pb = abs($pp - $b); $pc = abs($pp - $c);
                    $v += ($pa <= $pb && $pa <= $pc) ? $a : ($pb <= $pc ? $b : $c);
                }
                $new[$i] = chr($v & 255);
            }
            $line = $new;
        }
        $rows[] = $line;
        $prev = $line;
    }
    $data = '';
    foreach ($rows as $line) {
        for ($x = 0; $x < $w; $x++) {
            $o = $x * $bpp;
            if ($ct === 2) { $r = ord($line[$o]); $g = ord($line[$o + 1]); $b = ord($line[$o + 2]); }
            elseif ($ct === 0) { $r = $g = $b = ord($line[$o]); }
            elseif ($ct === 3) {
                $idx = ord($line[$o]);
                $r = ord($plte[$idx * 3] ?? "\0"); $g = ord($plte[$idx * 3 + 1] ?? "\0"); $b = ord($plte[$idx * 3 + 2] ?? "\0");
            } else {
                $r = ord($line[$o]); $g = ord($line[$o + 1]); $b = ord($line[$o + 2]);
                $al = ord($line[$o + 3]) / 255;
                $r = (int)round($r * $al + 255 * (1 - $al));
                $g = (int)round($g * $al + 255 * (1 - $al));
                $b = (int)round($b * $al + 255 * (1 - $al));
            }
            if ($r >= 232 && $g >= 232 && $b >= 232) { $r = $g = $b = 255; }
            $data .= chr($r) . chr($g) . chr($b);
        }
    }
    return [$w, $h, $data];
}

/* =====================================================================
   PDF: вёрстка и сборка
   ===================================================================== */

final class CtrPdf
{
    const PW = 595.28, PH = 841.89;
    public float $ml = 56.7, $mr = 42.52, $mt = 46.0, $mb = 52.0;
    /** @var array<string,CtrTtf> */
    private array $fonts;
    private array $pages = [];
    private string $cur = '';
    private float $y = 0;
    private array $used = [];   // fk => [gid => codepoint]
    private array $imgs = []; // список [w,h,rgb] — подпись, скан и т.п.
    public string $docTitle = '';

    public function __construct(array $fonts)
    {
        $this->fonts = $fonts;
        $this->y = $this->mt;
    }

    private function contentW(): float { return self::PW - $this->ml - $this->mr; }

    public function newPage(): void
    {
        if ($this->cur !== '') $this->pages[] = $this->cur;
        $this->cur = '';
        $this->y = $this->mt;
    }

    /**
     * Регистрирует картинку и возвращает [имя в ресурсах, ширина, высота] в pt.
     * $photo = true — скан/фото (без обрезки подписи, с поворотом по EXIF).
     */
    public function imgRef(string $path, float $maxW, float $maxH, bool $photo = false): ?array
    {
        $im = $photo ? ctr_photo_rgb($path) : ctr_img_rgb($path);
        if (!$im) return null;
        [$iw, $ih] = $im;
        if ($iw <= 0 || $ih <= 0) return null;
        $w = $maxW;
        $h = $w * $ih / $iw;
        if ($h > $maxH) { $h = $maxH; $w = $h * $iw / $ih; }
        $this->imgs[] = $im;
        return ['Im' . count($this->imgs), $w, $h];
    }

    /** Картинка по центру страницы (с переносом, если не влезает). */
    public function image(string $path, float $maxW, float $maxH): bool
    {
        $ref = $this->imgRef($path, $maxW, $maxH, true);
        if (!$ref) return false;
        [$name, $w, $h] = $ref;
        $this->ensure($h + 6);
        $x = $this->ml + ($this->contentW() - $w) / 2;
        $this->cur .= sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /%s Do Q\n", $w, $h, $x, self::PH - ($this->y + $h), $name);
        $this->y += $h + 6;
        return true;
    }

    private function ensure(float $h): void
    {
        if ($this->y + $h > self::PH - $this->mb) $this->newPage();
    }

    private function hex(CtrTtf $f, string $fk, string $text): string
    {
        $h = '';
        foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $ch) {
            $gid = $f->gid($ch);
            $this->used[$fk][$gid] = mb_ord($ch, 'UTF-8') ?: 32;
            $h .= str_pad(dechex($gid), 4, '0', STR_PAD_LEFT);
        }
        return strtoupper($h);
    }

    public function strW(string $text, string $fk, float $size): float
    {
        $f = $this->fonts[$fk];
        $w = 0;
        foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $ch) {
            $w += $f->width($f->gid($ch));
        }
        return $w * $size / $f->units;
    }

    /** @return string[][] строки, каждая — массив слов */
    private function wrap(string $text, string $fk, float $size, float $maxW, float $indent): array
    {
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $spaceW = $this->strW(' ', $fk, $size);
        $lines = [];
        $line = [];
        $lineW = 0.0;
        $avail = $maxW - $indent;
        foreach ($words as $w) {
            $ww = $this->strW($w, $fk, $size);
            $add = $line ? $spaceW + $ww : $ww;
            if ($line && $lineW + $add > $avail) {
                $lines[] = $line;
                $line = [$w];
                $lineW = $ww;
                $avail = $maxW;
            } else {
                $line[] = $w;
                $lineW += $add;
            }
        }
        if ($line) $lines[] = $line;
        return $lines;
    }

    private function drawWords(array $words, float $x, float $baseline, string $fk, float $size, float $gap, bool $gray = false): void
    {
        $f = $this->fonts[$fk];
        $color = $gray ? '0.42 0.42 0.42 rg ' : '';
        foreach ($words as $w) {
            $hex = $this->hex($f, $fk, $w);
            $this->cur .= sprintf("%sBT /%s %.2F Tf 1 0 0 1 %.2F %.2F Tm <%s> Tj ET\n",
                $color, $fk === 'B' ? 'F2' : 'F1', $size, $x, self::PH - $baseline, $hex);
            $x += $this->strW($w, $fk, $size) + $gap;
        }
        if ($gray) $this->cur .= "0 0 0 rg\n";
    }

    /** Абзац с переносами и выравниванием. */
    public function para(string $text, string $fk = 'R', float $size = 10.5, string $align = 'justify', bool $indent = false, float $before = 0, float $after = 3.5): void
    {
        $lh = $size * 1.36;
        $maxW = $this->contentW();
        $ind = $indent ? 35.44 : 0.0; // 1.25 см
        $lines = $this->wrap($text, $fk, $size, $maxW, $ind);
        $spaceW = $this->strW(' ', $fk, $size);
        $this->y += $before;
        $last = count($lines) - 1;
        foreach ($lines as $i => $words) {
            $this->ensure($lh);
            $avail = $maxW - ($i === 0 ? $ind : 0);
            $wordsW = 0.0;
            foreach ($words as $w) $wordsW += $this->strW($w, $fk, $size);
            $n = count($words);
            $gap = $spaceW;
            $x = $this->ml + ($i === 0 ? $ind : 0);
            if ($align === 'center') {
                $lineW = $wordsW + $spaceW * max(0, $n - 1);
                $x = $this->ml + ($maxW - $lineW) / 2;
            } elseif ($align === 'justify' && $i < $last && $n > 1) {
                $gap = ($avail - $wordsW) / ($n - 1);
            }
            $this->drawWords($words, $x, $this->y + $size, $fk, $size, $gap);
            $this->y += $lh;
        }
        $this->y += $after;
    }

    public function rowLR(string $l, string $r, float $size = 10.5): void
    {
        $lh = $size * 1.4;
        $this->ensure($lh);
        $this->drawWords([$l], $this->ml, $this->y + $size, 'R', $size, 0);
        $this->drawWords([$r], self::PW - $this->mr - $this->strW($r, 'R', $size), $this->y + $size, 'R', $size, 0);
        $this->y += $lh + 6;
    }

    /** Две колонки реквизитов; подпись — над строкой ФИО исполнителя. */
    public function cols(array $L, array $R, ?string $sigPath): void
    {
        $size = 9.5;
        $lh = $size * 1.42;
        $gap = 22.0;
        $colW = ($this->contentW() - $gap) / 2;
        $wrapCol = function (array $lines) use ($colW, $size): array {
            $out = [];
            foreach ($lines as $i => $ln) {
                $fk = $i === 0 ? 'B' : 'R';
                if (trim($ln) === '') { $out[] = ['words' => [], 'fk' => $fk]; continue; }
                foreach ($this->wrap($ln, $fk, $size, $colW, 0) as $words) {
                    $out[] = ['words' => $words, 'fk' => $fk];
                }
            }
            return $out;
        };
        $lc = $wrapCol($L);
        $rc = $wrapCol($R);
        $sig = null;
        if ($sigPath !== null) {
            $sig = $this->imgRef($sigPath, min(118.0, $colW * 0.72), 78.0);
        }
        $sigH = $sig ? $sig[2] : 0.0;
        $hL = count($lc) * $lh;
        $hR = count($rc) * $lh + ($sig ? $sigH + 2 : 0);
        $blockH = max($hL, $hR) + 4;
        if ($this->y + $blockH > self::PH - $this->mb && $blockH < self::PH - $this->mt - $this->mb) $this->newPage();
        $y0 = $this->y;
        // левая колонка
        $y = $y0;
        foreach ($lc as $ln) {
            if ($ln['words']) $this->drawWords($ln['words'], $this->ml, $y + $size, $ln['fk'], $size, $this->strW(' ', $ln['fk'], $size));
            $y += $lh;
        }
        // правая колонка: все строки кроме последней, затем подпись, затем последняя
        $y = $y0;
        $xR = $this->ml + $colW + $gap;
        $lastIdx = count($rc) - 1;
        foreach ($rc as $i => $ln) {
            if ($i === $lastIdx && $sig) {
                $this->cur .= sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /%s Do Q\n", $sig[1], $sig[2], $xR + 6, self::PH - ($y + $sig[2]), $sig[0]);
                $y += $sigH + 2;
            }
            if ($ln['words']) $this->drawWords($ln['words'], $xR, $y + $size, $ln['fk'], $size, $this->strW(' ', $ln['fk'], $size));
            $y += $lh;
        }
        $this->y = $y0 + $blockH;
    }

    private function fontObjs(string $fk, int $startId): array
    {
        $f = $this->fonts[$fk];
        $used = $this->used[$fk] ?? [];
        ksort($used);
        $name = $fk === 'B' ? 'PTSerif-Bold' : 'PTSerif';
        $ids = ['type0' => $startId, 'cid' => $startId + 1, 'desc' => $startId + 2, 'file' => $startId + 3, 'touni' => $startId + 4];
        // ширины
        $wArr = '';
        foreach ($used as $gid => $cp) $wArr .= $gid . ' [' . $f->scale($f->width($gid)) . '] ';
        $bbox = implode(' ', array_map(fn($v) => $f->scale($v), $f->bbox));
        // ToUnicode
        $pairs = '';
        $cnt = 0;
        $chunks = [];
        foreach ($used as $gid => $cp) {
            $pairs .= sprintf("<%04X> <%04X>\n", $gid, $cp);
            $cnt++;
            if ($cnt === 100) { $chunks[] = [$cnt, $pairs]; $cnt = 0; $pairs = ''; }
        }
        if ($cnt > 0) $chunks[] = [$cnt, $pairs];
        $tu = "/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n/CMapName /Adobe-Identity-UCS def\n/CMapType 2 def\n1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n";
        foreach ($chunks as [$n, $p]) $tu .= $n . " beginbfchar\n" . $p . "endbfchar\n";
        $tu .= "endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend";
        $ttf = gzcompress($f->data, 6);
        $objs = [];
        $objs[$ids['type0']] = "<< /Type /Font /Subtype /Type0 /BaseFont /" . $name . " /Encoding /Identity-H /DescendantFonts [" . $ids['cid'] . " 0 R] /ToUnicode " . $ids['touni'] . " 0 R >>";
        $objs[$ids['cid']] = "<< /Type /Font /Subtype /CIDFontType2 /BaseFont /" . $name . " /CIDSystemInfo << /Registry (Adobe) /Ordering (Identity) /Supplement 0 >> /FontDescriptor " . $ids['desc'] . " 0 R /DW 1000 /W [" . $wArr . "] /CIDToGIDMap /Identity >>";
        $objs[$ids['desc']] = "<< /Type /FontDescriptor /FontName /" . $name . " /Flags 32 /FontBBox [" . $bbox . "] /ItalicAngle 0 /Ascent " . $f->scale($f->ascent) . " /Descent " . $f->scale($f->descent) . " /CapHeight " . $f->scale($f->capHeight) . " /StemV " . ($fk === 'B' ? 120 : 80) . " /FontFile2 " . $ids['file'] . " 0 R >>";
        $objs[$ids['file']] = "<< /Length " . strlen($ttf) . " /Length1 " . strlen($f->data) . " /Filter /FlateDecode >>\nstream\n" . $ttf . "\nendstream";
        $objs[$ids['touni']] = "<< /Length " . strlen($tu) . " >>\nstream\n" . $tu . "\nendstream";
        return $objs;
    }

    public function output(): string
    {
        $pages = $this->pages;
        if ($this->cur !== '') $pages[] = $this->cur;
        $n = count($pages);
        // нумерация страниц
        $footerHex = [];
        for ($i = 0; $i < $n; $i++) {
            $t = $this->docTitle . '  ·  стр. ' . ($i + 1) . ' из ' . $n;
            $hex = $this->hex($this->fonts['R'], 'R', $t);
            $w = $this->strW($t, 'R', 8.5);
            $pages[$i] .= sprintf("0.42 0.42 0.42 rg BT /F1 8.50 Tf 1 0 0 1 %.2F %.2F Tm <%s> Tj ET 0 0 0 rg\n",
                (self::PW - $w) / 2, 26.0, $hex);
        }
        $objs = [];
        $kids = [];
        for ($i = 0; $i < $n; $i++) {
            $pid = 3 + 2 * $i;
            $kids[] = $pid . ' 0 R';
        }
        $next = 3 + 2 * $n;
        $fontIds = [];
        $fontObjMap = [];
        foreach (['R', 'B'] as $fk) {
            if (!isset($this->used[$fk])) continue;
            $fontIds[$fk] = $next;
            $fontObjMap += $this->fontObjs($fk, $next);
            $next += 5;
        }
        $imgRes = '';
        if ($this->imgs) {
            $imgRes = '/XObject << ';
            foreach ($this->imgs as $i => $im) {
                $imgId = $next++;
                [$iw, $ih, $raw] = $im;
                $z = gzcompress($raw, 6);
                $fontObjMap[$imgId] = "<< /Type /XObject /Subtype /Image /Width " . $iw . " /Height " . $ih . " /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode /Length " . strlen($z) . " >>\nstream\n" . $z . "\nendstream";
                $imgRes .= '/Im' . ($i + 1) . ' ' . $imgId . ' 0 R ';
            }
            $imgRes .= '>> ';
        }
        $infoId = $next++;
        $res = "<< /Font << ";
        foreach ($fontIds as $fk => $id) $res .= ($fk === 'B' ? '/F2 ' : '/F1 ') . $id . ' 0 R ';
        $res .= ">> " . $imgRes . ">>";
        $objs[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objs[2] = "<< /Type /Pages /Kids [" . implode(' ', $kids) . "] /Count " . $n . " >>";
        for ($i = 0; $i < $n; $i++) {
            $pid = 3 + 2 * $i;
            $cid = $pid + 1;
            $objs[$pid] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 " . self::PW . " " . self::PH . "] /Resources " . $res . " /Contents " . $cid . " 0 R >>";
            $stream = gzcompress($pages[$i], 6);
            $objs[$cid] = "<< /Length " . strlen($stream) . " /Filter /FlateDecode >>\nstream\n" . $stream . "\nendstream";
        }
        $objs += $fontObjMap;
        $titleHex = 'FEFF' . strtoupper(bin2hex(mb_convert_encoding($this->docTitle, 'UTF-16BE', 'UTF-8')));
        $objs[$infoId] = "<< /Title <" . $titleHex . "> /Producer (aura-sites contract builder) /CreationDate (D:" . date('YmdHis') . ") >>";
        ksort($objs);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $maxId = max(array_keys($objs));
        $pdf .= "xref\n0 " . ($maxId + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $maxId; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }
        $pdf .= "trailer\n<< /Size " . ($maxId + 1) . " /Root 1 0 R /Info " . $infoId . " 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
        return $pdf;
    }
}

/** Полный PDF договора из блоков. */
function ctr_make_pdf(array $blocks, string $title): string
{
    $dir = __DIR__ . '/../assets/fonts/';
    $fonts = [
        'R' => new CtrTtf($dir . 'pt-serif-regular.ttf'),
        'B' => new CtrTtf($dir . 'pt-serif-bold.ttf'),
    ];
    $pdf = new CtrPdf($fonts);
    $pdf->docTitle = $title;
    foreach ($blocks as $b) {
        switch ($b['t']) {
            case 'row':   $pdf->rowLR($b['l'], $b['r']); break;
            case 'title': $pdf->para($b['text'], 'B', 13, 'center', false, 2, 1); break;
            case 'sub':   $pdf->para($b['text'], 'R', 11, 'center', false, 0, 12); break;
            case 'h':     $pdf->para($b['text'], 'B', 10.5, 'center', false, 8, 4); break;
            case 'p':     $pdf->para($b['text'], 'R', 10.5, 'justify', !empty($b['indent'])); break;
            case 'cols':  $pdf->cols($b['l'], $b['r'], $b['sig'] ?? null); break;
            case 'pagebreak': $pdf->newPage(); break;
            case 'img':
                if (!empty($b['path']) && is_file((string)$b['path'])) {
                    $pdf->image((string)$b['path'], (float)($b['maxw'] ?? 458), (float)($b['maxh'] ?? 600));
                }
                break;
        }
    }
    return $pdf->output();
}

/* =====================================================================
   DOCX
   ===================================================================== */

function ctr_xml_esc(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function ctr_docx_p(string $text, string $jc = 'both', bool $bold = false, int $sz = 22, bool $indent = false, int $before = 0, int $after = 80, string $extraP = '', string $extraR = ''): string
{
    $ppr = $extraP . '<w:spacing w:before="' . $before . '" w:after="' . $after . '"/>'
         . ($indent ? '<w:ind w:firstLine="709"/>' : '')
         . '<w:jc w:val="' . $jc . '"/>';
    $rpr = ($bold ? '<w:b/>' : '') . '<w:sz w:val="' . $sz . '"/><w:szCs w:val="' . $sz . '"/>' . $extraR;
    return '<w:p><w:pPr>' . $ppr . '<w:rPr>' . $rpr . '</w:rPr></w:pPr>'
         . '<w:r><w:rPr>' . $rpr . '</w:rPr><w:t xml:space="preserve">' . ctr_xml_esc($text) . '</w:t></w:r></w:p>';
}

function ctr_make_docx(array $blocks, array $c): string
{
    $body = '';
    $sigFile = null;
    $sigPath = null;
    $scanPath = null;
    foreach ($blocks as $b) {
        switch ($b['t']) {
            case 'row':
                $body .= '<w:p><w:pPr><w:tabs><w:tab w:val="right" w:pos="9922"/></w:tabs>'
                    . '<w:spacing w:before="0" w:after="160"/><w:jc w:val="left"/></w:pPr>'
                    . '<w:r><w:t xml:space="preserve">' . ctr_xml_esc($b['l']) . '</w:t></w:r>'
                    . '<w:r><w:tab/><w:t xml:space="preserve">' . ctr_xml_esc($b['r']) . '</w:t></w:r></w:p>';
                break;
            case 'title':
                $body .= ctr_docx_p($b['text'], 'center', true, 26, false, 60, 40);
                break;
            case 'sub':
                $body .= ctr_docx_p($b['text'], 'center', false, 22, false, 0, 240);
                break;
            case 'h':
                $body .= ctr_docx_p($b['text'], 'center', true, 22, false, 200, 100);
                break;
            case 'p':
                $body .= ctr_docx_p($b['text'], 'both', false, 22, !empty($b['indent']));
                break;
            case 'pagebreak':
                $body .= '<w:p><w:r><w:br w:type="page"/></w:r></w:p>';
                break;
            case 'img':
                if (!empty($b['path']) && is_file((string)$b['path'])) {
                    $scanPath = (string)$b['path'];
                    $body .= '__SCAN__';
                }
                break;
            case 'cols':
                $sigPath = $b['sig'] ?? null;
                $cell = function (array $lines, bool $withSig) use ($sigPath): string {
                    $xml = '';
                    $last = count($lines) - 1;
                    foreach ($lines as $i => $ln) {
                        if ($withSig && $i === $last && $sigPath) {
                            $xml .= '__SIG__';
                        }
                        $xml .= ctr_docx_p($ln, 'left', $i === 0, 19, false, 0, 40);
                    }
                    return $xml;
                };
                $leftXml = $cell($b['l'], false);
                $rightXml = $cell($b['r'], $sigPath !== null);
                $tbl = '<w:tbl><w:tblPr><w:tblW w:w="9922" w:type="dxa"/>'
                     . '<w:tblBorders><w:top w:val="none"/><w:left w:val="none"/><w:bottom w:val="none"/><w:right w:val="none"/><w:insideH w:val="none"/><w:insideV w:val="none"/></w:tblBorders>'
                     . '<w:tblLayout w:type="fixed"/>'
                     . '<w:tblCellMar><w:top w:w="0" w:type="dxa"/><w:left w:w="0" w:type="dxa"/><w:bottom w:w="0" w:type="dxa"/><w:right w:w="120" w:type="dxa"/></w:tblCellMar></w:tblPr>'
                     . '<w:tblGrid><w:gridCol w:w="4961"/><w:gridCol w:w="4961"/></w:tblGrid>'
                     . '<w:tr><w:tc><w:tcPr><w:tcW w:w="4961" w:type="dxa"/></w:tcPr>' . $leftXml . '</w:tc>'
                     . '<w:tc><w:tcPr><w:tcW w:w="4961" w:type="dxa"/></w:tcPr>' . $rightXml . '</w:tc></w:tr></w:tbl>'
                     . '<w:p><w:pPr><w:spacing w:after="0"/></w:pPr></w:p>';
                $body .= $tbl;
                break;
        }
    }

    /* Картинки: факсимиле исполнителя (rId3) и скан подписанного листа (rId4). */
    $picXml = function (string $relId, int $docPrId, string $name, string $bin, int $maxCx): string {
        $info = @getimagesizefromstring($bin);
        $iw = (int)($info[0] ?? 800);
        $ih = (int)($info[1] ?? 1100);
        if ($iw <= 0 || $ih <= 0) { $iw = 800; $ih = 1100; }
        $cx = $maxCx;
        $cy = (int)round($cx * $ih / $iw);
        $maxCy = 7600000;
        if ($cy > $maxCy) { $cy = $maxCy; $cx = (int)round($cy * $iw / $ih); }
        return '<w:p><w:pPr><w:spacing w:before="60" w:after="80"/><w:jc w:val="center"/></w:pPr><w:r><w:drawing>'
            . '<wp:inline distT="0" distB="0" distL="0" distR="0">'
            . '<wp:extent cx="' . $cx . '" cy="' . $cy . '"/><wp:effectExtent l="0" t="0" r="0" b="0"/>'
            . '<wp:docPr id="' . $docPrId . '" name="' . ctr_xml_esc($name) . '"/><wp:cNvGraphicFramePr/>'
            . '<a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main">'
            . '<a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            . '<pic:pic xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            . '<pic:nvPicPr><pic:cNvPr id="' . $docPrId . '" name="' . ctr_xml_esc($name) . '"/><pic:cNvPicPr/></pic:nvPicPr>'
            . '<pic:blipFill><a:blip r:embed="' . $relId . '"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
            . '<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm>'
            . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic>'
            . '</a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';
    };

    if ($sigPath !== null && is_file($sigPath) && strpos($body, '__SIG__') !== false) {
        $sigBin = (string)file_get_contents($sigPath);
        $info = @getimagesize($sigPath);
        $isJpg = ($info['mime'] ?? '') === 'image/jpeg';
        $sigName = $isJpg ? 'signature.jpg' : 'signature.png';
        if (!$isJpg) {
            $im = ctr_sig_clean_gd($sigBin);
            if ($im !== false) {
                ob_start(); imagepng($im, null, 8); $sigBin = (string)ob_get_clean();
                imagedestroy($im);
            }
        }
        $body = str_replace('__SIG__', $picXml('rId3', 1, 'Подпись исполнителя', $sigBin, 1397000), $body);
        $sigFile = [$sigName, $sigBin];
    }
    $body = str_replace('__SIG__', '', $body);

    $scanFile = null;
    if ($scanPath !== null && strpos($body, '__SCAN__') !== false) {
        $scanBin = (string)file_get_contents($scanPath);
        $scanName = 'scan.png';
        if (function_exists('imagecreatefromstring')) {
            $im = @imagecreatefromstring($scanBin);
            if ($im !== false) {
                $w = imagesx($im); $h = imagesy($im);
                $sc = min(1.0, 1400 / max(1, $w), 2000 / max(1, $h));
                if ($sc < 1.0) {
                    $tmpIm = imagescale($im, max(1, (int)round($w * $sc)), max(1, (int)round($h * $sc)), IMG_BILINEAR_FIXED);
                    if ($tmpIm !== false) { imagedestroy($im); $im = $tmpIm; }
                }
                $w = imagesx($im); $h = imagesy($im);
                $canvas = imagecreatetruecolor($w, $h);
                imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
                imagecopy($canvas, $im, 0, 0, 0, 0, $w, $h);
                imagedestroy($im);
                ob_start(); imagejpeg($canvas, null, 82); $scanBin = (string)ob_get_clean();
                imagedestroy($canvas);
                $scanName = 'scan.jpg';
            }
        }
        $body = str_replace('__SCAN__', $picXml('rId4', 2, 'Скан подписанного листа', $scanBin, 5486400), $body);
        $scanFile = [$scanName, $scanBin];
    }
    $body = str_replace('__SCAN__', '', $body);

    $numEsc = ctr_xml_esc('Договор № ' . ($c['num'] ?? ''));
    $footer = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<w:ftr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:p>'
        . '<w:pPr><w:jc w:val="center"/><w:rPr><w:color w:val="6B6B6B"/><w:sz w:val="17"/></w:rPr></w:pPr>'
        . '<w:r><w:rPr><w:color w:val="6B6B6B"/><w:sz w:val="17"/></w:rPr><w:t xml:space="preserve">' . $numEsc . ' — стр. </w:t></w:r>'
        . '<w:r><w:rPr><w:color w:val="6B6B6B"/><w:sz w:val="17"/></w:rPr><w:fldChar w:fldCharType="begin"/></w:r>'
        . '<w:r><w:rPr><w:color w:val="6B6B6B"/><w:sz w:val="17"/></w:rPr><w:instrText xml:space="preserve"> PAGE </w:instrText></w:r>'
        . '<w:r><w:rPr><w:color w:val="6B6B6B"/><w:sz w:val="17"/></w:rPr><w:fldChar w:fldCharType="separate"/></w:r>'
        . '<w:r><w:rPr><w:color w:val="6B6B6B"/><w:sz w:val="17"/></w:rPr><w:t>1</w:t></w:r>'
        . '<w:r><w:rPr><w:color w:val="6B6B6B"/><w:sz w:val="17"/></w:rPr><w:fldChar w:fldCharType="end"/></w:r>'
        . '<w:r><w:rPr><w:color w:val="6B6B6B"/><w:sz w:val="17"/></w:rPr><w:t xml:space="preserve"> из </w:t></w:r>'
        . '<w:r><w:rPr><w:color w:val="6B6B6B"/><w:sz w:val="17"/></w:rPr><w:fldChar w:fldCharType="begin"/></w:r>'
        . '<w:r><w:rPr><w:color w:val="6B6B6B"/><w:sz w:val="17"/></w:rPr><w:instrText xml:space="preserve"> NUMPAGES </w:instrText></w:r>'
        . '<w:r><w:rPr><w:color w:val="6B6B6B"/><w:sz w:val="17"/></w:rPr><w:fldChar w:fldCharType="separate"/></w:r>'
        . '<w:r><w:rPr><w:color w:val="6B6B6B"/><w:sz w:val="17"/></w:rPr><w:t>1</w:t></w:r>'
        . '<w:r><w:rPr><w:color w:val="6B6B6B"/><w:sz w:val="17"/></w:rPr><w:fldChar w:fldCharType="end"/></w:r>'
        . '</w:p></w:ftr>';

    $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" '
        . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" '
        . 'xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing">'
        . '<w:body>' . $body
        . '<w:sectPr><w:footerReference w:type="default" r:id="rId2"/>'
        . '<w:pgSz w:w="11906" w:h="16838"/>'
        . '<w:pgMar w:top="1134" w:right="850" w:bottom="1134" w:left="1134" w:header="708" w:footer="567" w:gutter="0"/>'
        . '</w:sectPr></w:body></w:document>';

    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
        . '<w:docDefaults><w:rPrDefault><w:rPr>'
        . '<w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman" w:eastAsia="Times New Roman" w:cs="Times New Roman"/>'
        . '<w:sz w:val="22"/><w:szCs w:val="22"/><w:lang w:val="ru-RU"/>'
        . '</w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:line="252" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
        . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style>'
        . '</w:styles>';

    $relsRoot = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
        . '</Relationships>';

    $relsDoc = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer" Target="footer1.xml"/>'
        . ($sigFile ? '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/' . $sigFile[0] . '"/>' : '')
        . ($scanFile ? '<Relationship Id="rId4" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/' . $scanFile[0] . '"/>' : '')
        . '</Relationships>';

    $types = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Default Extension="png" ContentType="image/png"/>'
        . '<Default Extension="jpg" ContentType="image/jpeg"/>'
        . '<Default Extension="jpeg" ContentType="image/jpeg"/>'
        . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
        . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
        . '<Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/>'
        . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
        . '</Types>';

    $core = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" '
        . 'xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
        . '<dc:title>' . ctr_xml_esc('Договор № ' . ($c['num'] ?? '')) . '</dc:title>'
        . '<dc:creator>' . ctr_xml_esc((string)($c['exec_name'] ?? 'aura•sites')) . '</dc:creator>'
        . '<cp:lastModifiedBy>' . ctr_xml_esc((string)($c['exec_name'] ?? 'aura•sites')) . '</cp:lastModifiedBy>'
        . '<dcterms:created xsi:type="dcterms:W3CDTF">' . date('Y-m-d\TH:i:s\Z') . '</dcterms:created>'
        . '</cp:coreProperties>';

    $files = [
        '[Content_Types].xml' => $types,
        '_rels/.rels' => $relsRoot,
        'word/document.xml' => $document,
        'word/_rels/document.xml.rels' => $relsDoc,
        'word/styles.xml' => $styles,
        'word/footer1.xml' => $footer,
        'docProps/core.xml' => $core,
    ];
    if ($sigFile) $files['word/media/' . $sigFile[0]] = $sigFile[1];
    if ($scanFile) $files['word/media/' . $scanFile[0]] = $scanFile[1];
    return ctr_zip_build($files);
}
