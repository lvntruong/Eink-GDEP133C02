<?php
/**
 * calendar.php — overlays a Vietnamese calendar band (solar + lunar date,
 * can-chi, giờ hoàng đạo, holidays, weather) onto a pre-dithered photo .bin
 * and returns a panel-ready 960000-byte .bin for the GDEP133C02 frame.
 *
 *   calendar.php                             → .bin for the frame; each call serves the
 *                                              next photo from img/ (new uploads first)
 *   calendar.php?format=png                  → PNG preview of the current photo (no rotation)
 *   calendar.php?photo=X.bin[&format=png]    → a specific photo
 *   &date=2026-02-17                         → render another day (testing)
 *
 * The photo is never re-dithered: the band is drawn with pure panel colors
 * (no anti-aliasing) and its pixels are written straight into the .bin.
 */

require __DIR__ . '/config.php';
require __DIR__ . '/lib/lunar.php';
require __DIR__ . '/lib/holidays.php';
require __DIR__ . '/lib/weather.php';
require __DIR__ . '/lib/gallery.php';

const PANEL_W = 1200;
const PANEL_H = 1600;
const BIN_SIZE = PANEL_W * PANEL_H / 2;

// Pure colors used for drawing → 4-bit panel codes (main/GDEP133C02.h)
const PEN = [
    'black'  => [0x000000, 0x0],
    'white'  => [0xFFFFFF, 0x1],
    'yellow' => [0xFFFF00, 0x2],
    'red'    => [0xFF0000, 0x3],
    'blue'   => [0x0000FF, 0x5],
    'green'  => [0x00FF00, 0x6],
];
// Approximate real ink colors, only for the PNG preview (same as eink.html)
const PREVIEW_RGB = [0x0 => 0x191E21, 0x1 => 0xE8E8E8, 0x2 => 0xEFDE44,
                     0x3 => 0xB21318, 0x5 => 0x2157BA, 0x6 => 0x125F20];

const WEEKDAYS = ['Chủ Nhật', 'Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy'];

const FONT_REG = __DIR__ . '/fonts/BeVietnamPro-Regular.ttf';
const FONT_BOLD = __DIR__ . '/fonts/BeVietnamPro-Bold.ttf';
const FONT_XBOLD = __DIR__ . '/fonts/BeVietnamPro-ExtraBold.ttf';

/* ---------------- Input ---------------- */

function load_photo_bin(?string $name): string
{
    if ($name !== null && $name !== '') {
        $path = IMG_DIR . '/' . basename($name);     // basename: no path traversal
        if (substr($path, -4) === '.bin' && is_file($path) && filesize($path) === BIN_SIZE) {
            return file_get_contents($path);
        }
    }
    return str_repeat("\x11", BIN_SIZE); // all white
}

function resolve_date(): int
{
    $q = $_GET['date'] ?? '';
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $q)) {
        $ts = strtotime($q . ' ' . date('H:i'));
        if ($ts !== false) return $ts;
    }
    return time();
}

function cache_file(string $name): string
{
    $dir = CACHE_DIR;
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    if (!is_dir($dir) || !is_writable($dir)) $dir = sys_get_temp_dir();
    return $dir . '/' . $name;
}

/* ---------------- Drawing helpers ---------------- */

function pen($im, string $name): int
{
    return imagecolorallocate($im, PEN[$name][0] >> 16, (PEN[$name][0] >> 8) & 0xFF, PEN[$name][0] & 0xFF);
}

function text_width(float $size, string $font, string $text): int
{
    $b = imagettfbbox($size, 0, $font, $text);
    return $b[2] - $b[0];
}

/** Largest size <= $size (down to $min) at which $text fits in $maxW. */
function fit_size(float $size, float $min, string $font, string $text, int $maxW): float
{
    while ($size > $min && text_width($size, $font, $text) > $maxW) $size -= 1;
    return $size;
}

/**
 * Draw text with its baseline at $y. Anti-aliasing is disabled (negative
 * color) so every pixel is a pure panel color.
 */
function draw_text($im, float $size, int $x, int $y, int $color, string $font, string $text, string $align = 'left'): void
{
    $w = text_width($size, $font, $text);
    if ($align === 'center') $x -= intdiv($w, 2);
    if ($align === 'right') $x -= $w;
    imagettftext($im, $size, 0, $x, $y, -$color, $font, $text);
}

/** Draw consecutive text runs [[text, color], ...] on one baseline; returns the end x. */
function draw_runs($im, float $size, int $x, int $y, string $font, array $runs): int
{
    foreach ($runs as [$text, $color]) {
        draw_text($im, $size, $x, $y, $color, $font, $text);
        $x += text_width($size, $font, $text);
    }
    return $x;
}

function runs_width(float $size, string $font, array $runs): int
{
    return text_width($size, $font, implode('', array_column($runs, 0)));
}

/** Simple weather glyph drawn with pure panel colors, centered at ($cx,$cy), size ~2r. */
function draw_weather_icon($im, string $icon, int $cx, int $cy, int $r): void
{
    $black = pen($im, 'black');
    $white = pen($im, 'white');
    $yellow = pen($im, 'yellow');
    $blue = pen($im, 'blue');
    $o = max(2, (int)round($r / 14));          // outline width, scales with size

    $sun = function (int $x, int $y, int $rr) use ($im, $yellow, $black, $o) {
        imagesetthickness($im, $o);
        for ($a = 0; $a < 360; $a += 45) {
            $t = deg2rad($a);
            imageline($im, (int)($x + cos($t) * $rr * 1.3), (int)($y + sin($t) * $rr * 1.3),
                      (int)($x + cos($t) * $rr * 1.65), (int)($y + sin($t) * $rr * 1.65), $black);
        }
        imagesetthickness($im, 1);
        imagefilledellipse($im, $x, $y, $rr * 2 + 2 * $o, $rr * 2 + 2 * $o, $black);
        imagefilledellipse($im, $x, $y, $rr * 2, $rr * 2, $yellow);
    };
    $cloud = function (int $x, int $y, int $s) use ($im, $white, $black, $o) {
        // [dx, dy, radius] in units of $s; flat bottom at y + 0.5s
        $parts = [[-0.75, 0.2, 0.3], [-0.3, -0.05, 0.45], [0.25, -0.2, 0.55], [0.75, 0.15, 0.35]];
        $bottom = (int)($y + 0.5 * $s);
        foreach ([[$black, $o], [$white, 0]] as [$col, $grow]) {   // black silhouette, then white inset
            foreach ($parts as [$dx, $dy, $rr]) {
                $dia = (int)($rr * $s * 2) + 2 * $grow;
                imagefilledellipse($im, (int)($x + $dx * $s), (int)($y + $dy * $s), $dia, $dia, $col);
            }
            imagefilledrectangle($im, (int)($x - 0.75 * $s), (int)($y + 0.1 * $s),
                                 (int)($x + 0.75 * $s), $bottom + $grow, $col);
        }
    };

    switch ($icon) {
        case 'sun':
            $sun($cx, $cy, (int)($r * 0.55));
            break;
        case 'partly':
            $sun($cx + (int)($r * 0.35), $cy - (int)($r * 0.3), (int)($r * 0.4));
            $cloud($cx - (int)($r * 0.1), $cy + (int)($r * 0.15), (int)($r * 0.6));
            break;
        case 'fog':
            $h = max(2, (int)round($r / 12));
            for ($i = -1; $i <= 1; $i++) {
                $y = $cy + $i * (int)($r * 0.4);
                imagefilledrectangle($im, $cx - $r, $y - $h, $cx + $r, $y + $h, $black);
            }
            break;
        case 'storm':
        case 'rain':
        case 'cloud':
            $lift = $icon === 'cloud' ? 0 : (int)($r * 0.25);
            $cloud($cx, $cy - $lift, (int)($r * 0.75));
            if ($icon === 'rain') {
                $w = max(1, (int)round($r / 16));
                for ($i = -1; $i <= 1; $i++) {
                    $x = $cx + $i * (int)($r * 0.45);
                    imagefilledrectangle($im, $x - $w, $cy + (int)($r * 0.42), $x + $w, $cy + (int)($r * 0.9), $blue);
                }
            } elseif ($icon === 'storm') {
                $p = [[0.1, 0.3], [-0.3, 0.72], [0.0, 0.72], [-0.18, 1.05], [0.38, 0.58], [0.08, 0.58]];
                $pts = [];
                foreach ($p as [$dx, $dy]) { $pts[] = $cx + (int)($dx * $r); $pts[] = $cy + (int)($dy * $r); }
                imagefilledpolygon($im, $pts, $yellow);
                imagepolygon($im, $pts, $black);
            }
            break;
    }
}

/* ---------------- Calendar band ---------------- */

function render_band(int $ts, ?array $weather, array $customSolar, array $customLunar)
{
    $W = PANEL_W;
    $H = BAND_HEIGHT;
    $im = imagecreatetruecolor($W, $H);
    imagealphablending($im, true);
    $white = pen($im, 'white');
    $black = pen($im, 'black');
    $red = pen($im, 'red');
    $blue = pen($im, 'blue');
    $green = pen($im, 'green');
    $yellow = pen($im, 'yellow');
    imagefilledrectangle($im, 0, 0, $W - 1, $H - 1, $white);
    imagefilledrectangle($im, 0, 0, $W - 1, 5, $black);           // separator from photo

    [$d, $m, $y, $wd] = array_map('intval', explode(' ', date('j n Y w', $ts)));
    $lunar = solar_to_lunar($d, $m, $y);
    $hol = holidays_for($d, $m, $y, $lunar, $customSolar, $customLunar);
    $isRed = $wd === 0 || $hol['off'];

    // Column 1 (0..260): big date, weekday, month badge
    $c1 = 130;
    draw_text($im, fit_size(112, 80, FONT_XBOLD, (string)$d, 240), $c1, 166, $isRed ? $red : $black, FONT_XBOLD, (string)$d, 'center');
    $wdText = WEEKDAYS[$wd];
    draw_text($im, fit_size(32, 22, FONT_BOLD, $wdText, 240), $c1, 222, $wd === 0 ? $red : $blue, FONT_BOLD, $wdText, 'center');
    $monthText = sprintf('THÁNG %d · %d', $m, $y);
    $msize = fit_size(21, 16, FONT_BOLD, $monthText, 220);
    $mw = text_width($msize, FONT_BOLD, $monthText);
    imagefilledrectangle($im, $c1 - intdiv($mw, 2) - 12, 240, $c1 + intdiv($mw, 2) + 12, 282, $isRed ? $red : $blue);
    draw_text($im, $msize, $c1, 270, $white, FONT_BOLD, $monthText, 'center');
    imagefilledrectangle($im, 260, 40, 262, $H - 30, $black);

    // Column 2 (285..813): big time, lunar date, can-chi, giờ hoàng đạo
    $x2 = 285;
    $col2W = 528;                                  // right edge 813, clear of the divider at 830
    // Time of this render (the panel only changes on the next refresh)
    $time = date('H:i', $ts);
    draw_text($im, fit_size(124, 72, FONT_XBOLD, '00:00', $col2W), $x2 + intdiv($col2W, 2), 140, $black, FONT_XBOLD, $time, 'center');

    $ld = $lunar['day'];
    $lunarDay = $ld === 1 ? 'Mùng 1' : ($ld === 15 ? 'Rằm' : ($ld <= 10 ? "Mùng $ld" : (string)$ld));
    $lunarText = sprintf('Âm lịch: %s tháng %d%s', $lunarDay, $lunar['month'], $lunar['leap'] ? ' (nhuận)' : '');
    $lsize = fit_size(32, 22, FONT_BOLD, $lunarText, $col2W - 16);
    if ($ld === 1 || $ld === 15) {                                  // Mùng 1 / Rằm: yellow highlight
        imagefilledrectangle($im, $x2 - 8, 160, $x2 + text_width($lsize, FONT_BOLD, $lunarText) + 8, 208, $yellow);
    }
    draw_text($im, $lsize, $x2, 198, $red, FONT_BOLD, $lunarText);

    $canChi = sprintf('Năm %s · Tháng %s · Ngày %s', can_chi_year($lunar['year']),
                      can_chi_month($lunar['month'], $lunar['year']), can_chi_day($lunar['jd']));
    draw_text($im, fit_size(20, 14, FONT_BOLD, $canChi, $col2W), $x2, 240, $black, FONT_BOLD, $canChi);

    $gioRuns = [['Giờ hoàng đạo: ', $green], [implode(', ', gio_hoang_dao($lunar['jd'])), $black]];
    $gsize = 20;
    while ($gsize > 14 && runs_width($gsize, FONT_BOLD, $gioRuns) > $col2W) $gsize--;
    draw_runs($im, $gsize, $x2, 278, FONT_BOLD, $gioRuns);
    imagefilledrectangle($im, 830, 40, 832, $H - 30, $black);

    // Column 3: weather — now + 7-day forecast
    $x3 = 852;
    $col3R = 1180;
    $col3W = $col3R - $x3;
    draw_text($im, fit_size(17, 12, FONT_BOLD, WEATHER_PLACE, $col3W), $x3, 64, $black, FONT_BOLD, WEATHER_PLACE);
    if ($weather) {
        $temp = is_nan($weather['now']) ? '--' : (string)round($weather['now']);
        draw_text($im, 30, $x3, 106, $black, FONT_XBOLD, $temp . '°C');
        $tx = $x3 + text_width(30, FONT_XBOLD, $temp . '°C') + 14;
        $now = $weather['text'] . ($weather['stale'] ? ' (cũ)' : '');
        draw_text($im, fit_size(18, 12, FONT_BOLD, $now, $col3R - $tx), $tx, 104, $black, FONT_BOLD, $now);

        $short = ['CN', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7'];
        $today = date('Y-m-d', $ts);
        $y = 136;
        foreach (array_slice($weather['days'] ?? [], 0, 7) as $day) {
            $dts = strtotime($day['date'] . ' 12:00');
            $isToday = $day['date'] === $today;
            $label = $isToday ? 'Nay' : $short[(int)date('w', $dts)] . ' ' . date('j', $dts);
            $isSun = (int)date('w', $dts) === 0;
            $font = FONT_BOLD;
            if ($isToday) imagefilledrectangle($im, $x3 - 6, $y - 20, $col3R + 4, $y + 6, $yellow);
            draw_text($im, 16, $x3, $y, $isSun ? $red : $black, $font, $label);
            draw_weather_icon($im, $day['icon'], $x3 + 92, $y - 7, 13);
            draw_runs($im, 16, $x3 + 124, $y, FONT_BOLD, [
                [round($day['min']) . '°', $blue], [' – ', $black], [round($day['max']) . '°', $red]]);
            draw_text($im, 16, $col3R, $y, $blue, $font, $day['rain'] . '%', 'right');
            $y += 26;
        }
    } else {
        draw_text($im, 20, $x3, 150, $black, FONT_BOLD, 'Không lấy được');
        draw_text($im, 20, $x3, 182, $black, FONT_BOLD, 'thời tiết');
    }
    return $im;
}

/* ---------------- Packing into the panel .bin ---------------- */

/** Nearest pen for any stray non-pure pixel. */
function nibble_for_rgb(int $rgb, array &$memo): int
{
    if (isset($memo[$rgb])) return $memo[$rgb];
    $r = $rgb >> 16; $g = ($rgb >> 8) & 0xFF; $b = $rgb & 0xFF;
    $best = 0x1; $bestD = PHP_INT_MAX;
    foreach (PEN as [$c, $nib]) {
        $d = (($c >> 16) - $r) ** 2 + ((($c >> 8) & 0xFF) - $g) ** 2 + (($c & 0xFF) - $b) ** 2;
        if ($d < $bestD) { $bestD = $d; $best = $nib; }
    }
    return $memo[$rgb] = $best;
}

/**
 * Write band pixels into rows [PANEL_H - BAND_HEIGHT, PANEL_H) of the .bin.
 * Row-major, 2 px/byte, high nibble first; stored x = W-1-x when PANEL_MIRROR_X (same as index.php).
 */
function patch_band(string $bin, $band): string
{
    $memo = [];
    foreach (PEN as [$c, $nib]) $memo[$c] = $nib;
    $rowBytes = PANEL_W / 2;
    $y0 = PANEL_H - BAND_HEIGHT;
    for ($by = 0; $by < BAND_HEIGHT; $by++) {
        $row = '';
        for ($sx = 0; $sx < PANEL_W; $sx += 2) {
            [$x0, $x1] = PANEL_MIRROR_X ? [PANEL_W - 1 - $sx, PANEL_W - 2 - $sx] : [$sx, $sx + 1];
            $hi = nibble_for_rgb(imagecolorat($band, $x0, $by) & 0xFFFFFF, $memo);
            $lo = nibble_for_rgb(imagecolorat($band, $x1, $by) & 0xFFFFFF, $memo);
            $row .= chr(($hi << 4) | $lo);
        }
        $bin = substr_replace($bin, $row, ($y0 + $by) * $rowBytes, $rowBytes);
    }
    return $bin;
}

function bin_to_png($bin)
{
    $im = imagecreatetruecolor(PANEL_W, PANEL_H);
    $cols = [];
    foreach (PREVIEW_RGB as $nib => $rgb) $cols[$nib] = $rgb;
    $rowBytes = PANEL_W / 2;
    for ($y = 0; $y < PANEL_H; $y++) {
        for ($i = 0; $i < $rowBytes; $i++) {
            $byte = ord($bin[$y * $rowBytes + $i]);
            $sx = $i * 2;
            [$x0, $x1] = PANEL_MIRROR_X ? [PANEL_W - 1 - $sx, PANEL_W - 2 - $sx] : [$sx, $sx + 1];
            imagesetpixel($im, $x0, $y, $cols[$byte >> 4] ?? 0xFF00FF);
            imagesetpixel($im, $x1, $y, $cols[$byte & 0xF] ?? 0xFF00FF);
        }
    }
    return $im;
}

/* ---------------- Main ---------------- */

$ts = resolve_date();
$weather = get_weather(WEATHER_LAT, WEATHER_LON, cache_file('weather.json'), WEATHER_CACHE_TTL);
$band = render_band($ts, $weather, $CUSTOM_SOLAR, $CUSTOM_LUNAR);
$isPng = ($_GET['format'] ?? 'bin') === 'png';
$photo = $_GET['photo'] ?? gallery_pick(cache_file('rotation.json'), !$isPng);
$bin = patch_band(load_photo_bin($photo), $band);

header('Cache-Control: no-store');
header('X-Photo: ' . ($photo ?? 'none'));
if ($isPng) {
    header('Content-Type: image/png');
    $png = bin_to_png($bin);
    imagepng($png);
} else {
    header('Content-Type: application/octet-stream');
    header('Content-Length: ' . strlen($bin));
    echo $bin;
}
