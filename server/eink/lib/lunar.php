<?php
/**
 * Vietnamese lunar calendar (Âm lịch) helpers.
 *
 * Conversion follows Hồ Ngọc Đức's well-known algorithm
 * (https://www.informatik.uni-leipzig.de/~duc/amlich/), computed for
 * timezone UTC+7. Also provides can-chi, solar terms (tiết khí) and
 * auspicious hours (giờ hoàng đạo).
 */

const LUNAR_TZ = 7.0;

const CAN = ['Giáp', 'Ất', 'Bính', 'Đinh', 'Mậu', 'Kỷ', 'Canh', 'Tân', 'Nhâm', 'Quý'];
const CHI = ['Tý', 'Sửu', 'Dần', 'Mão', 'Thìn', 'Tỵ', 'Ngọ', 'Mùi', 'Thân', 'Dậu', 'Tuất', 'Hợi'];

// 24 solar terms, index 0 = sun longitude 0° (Xuân phân), 15° per term
const TIET_KHI = [
    'Xuân phân', 'Thanh minh', 'Cốc vũ', 'Lập hạ', 'Tiểu mãn', 'Mang chủng',
    'Hạ chí', 'Tiểu thử', 'Đại thử', 'Lập thu', 'Xử thử', 'Bạch lộ',
    'Thu phân', 'Hàn lộ', 'Sương giáng', 'Lập đông', 'Tiểu tuyết', 'Đại tuyết',
    'Đông chí', 'Tiểu hàn', 'Đại hàn', 'Lập xuân', 'Vũ thủy', 'Kinh trập',
];

// Auspicious hours by (day chi % 6); char i = 1 means hour-branch i is hoàng đạo
const GIO_HOANG_DAO = ['110100101100', '001101001011', '110011010010',
                       '101100110100', '001011001101', '010010110011'];

function lunar_int(float $x): int
{
    return (int)floor($x);
}

function jd_from_date(int $dd, int $mm, int $yy): int
{
    $a = lunar_int((14 - $mm) / 12);
    $y = $yy + 4800 - $a;
    $m = $mm + 12 * $a - 3;
    $jd = $dd + lunar_int((153 * $m + 2) / 5) + 365 * $y + lunar_int($y / 4)
        - lunar_int($y / 100) + lunar_int($y / 400) - 32045;
    if ($jd < 2299161) {
        $jd = $dd + lunar_int((153 * $m + 2) / 5) + 365 * $y + lunar_int($y / 4) - 32083;
    }
    return $jd;
}

function new_moon_day(int $k, float $tz = LUNAR_TZ): int
{
    $T = $k / 1236.85;
    $T2 = $T * $T;
    $T3 = $T2 * $T;
    $dr = M_PI / 180;
    $Jd1 = 2415020.75933 + 29.53058868 * $k + 0.0001178 * $T2 - 0.000000155 * $T3;
    $Jd1 += 0.00033 * sin((166.56 + 132.87 * $T - 0.009173 * $T2) * $dr);
    $M = 359.2242 + 29.10535608 * $k - 0.0000333 * $T2 - 0.00000347 * $T3;
    $Mpr = 306.0253 + 385.81691806 * $k + 0.0107306 * $T2 + 0.00001236 * $T3;
    $F = 21.2964 + 390.67050646 * $k - 0.0016528 * $T2 - 0.00000239 * $T3;
    $C1 = (0.1734 - 0.000393 * $T) * sin($M * $dr) + 0.0021 * sin(2 * $dr * $M);
    $C1 -= 0.4068 * sin($Mpr * $dr) + 0.0161 * sin($dr * 2 * $Mpr);
    $C1 -= 0.0004 * sin($dr * 3 * $Mpr);
    $C1 += 0.0104 * sin($dr * 2 * $F) - 0.0051 * sin($dr * ($M + $Mpr));
    $C1 -= 0.0074 * sin($dr * ($M - $Mpr)) + 0.0004 * sin($dr * (2 * $F + $M));
    $C1 -= 0.0004 * sin($dr * (2 * $F - $M)) - 0.0006 * sin($dr * (2 * $F + $Mpr));
    $C1 += 0.0010 * sin($dr * (2 * $F - $Mpr)) + 0.0005 * sin($dr * (2 * $Mpr + $M));
    if ($T < -11) {
        $deltat = 0.001 + 0.000839 * $T + 0.0002261 * $T2 - 0.00000845 * $T3 - 0.000000081 * $T * $T3;
    } else {
        $deltat = -0.000278 + 0.000265 * $T + 0.000262 * $T2;
    }
    return lunar_int($Jd1 + $C1 - $deltat + 0.5 + $tz / 24);
}

/** Apparent sun longitude in degrees [0, 360) at the start of local day $jdn. */
function sun_longitude_deg(float $jdn, float $tz = LUNAR_TZ): float
{
    $T = ($jdn - 2451545.5 - $tz / 24) / 36525;
    $T2 = $T * $T;
    $dr = M_PI / 180;
    $M = 357.52910 + 35999.05030 * $T - 0.0001559 * $T2 - 0.00000048 * $T * $T2;
    $L0 = 280.46645 + 36000.76983 * $T + 0.0003032 * $T2;
    $DL = (1.914600 - 0.004817 * $T - 0.000014 * $T2) * sin($dr * $M);
    $DL += (0.019993 - 0.000101 * $T) * sin($dr * 2 * $M) + 0.000290 * sin($dr * 3 * $M);
    $L = fmod($L0 + $DL, 360.0);
    return $L < 0 ? $L + 360.0 : $L;
}

/** Sun longitude sector 0..11 (30° each), used for lunar month rules. */
function sun_sector12(int $jdn, float $tz = LUNAR_TZ): int
{
    return lunar_int(sun_longitude_deg($jdn, $tz) / 30);
}

function lunar_month11(int $yy, float $tz = LUNAR_TZ): int
{
    $off = jd_from_date(31, 12, $yy) - 2415021;
    $k = lunar_int($off / 29.530588853);
    $nm = new_moon_day($k, $tz);
    if (sun_sector12($nm, $tz) >= 9) {
        $nm = new_moon_day($k - 1, $tz);
    }
    return $nm;
}

function leap_month_offset(int $a11, float $tz = LUNAR_TZ): int
{
    $k = lunar_int(($a11 - 2415021.076998695) / 29.530588853 + 0.5);
    $i = 1;
    $arc = sun_sector12(new_moon_day($k + $i, $tz), $tz);
    do {
        $last = $arc;
        $i++;
        $arc = sun_sector12(new_moon_day($k + $i, $tz), $tz);
    } while ($arc != $last && $i < 14);
    return $i - 1;
}

/**
 * Solar → lunar date.
 * @return array{day:int, month:int, year:int, leap:bool, jd:int}
 */
function solar_to_lunar(int $dd, int $mm, int $yy, float $tz = LUNAR_TZ): array
{
    $dayNumber = jd_from_date($dd, $mm, $yy);
    $k = lunar_int(($dayNumber - 2415021.076998695) / 29.530588853);
    $monthStart = new_moon_day($k + 1, $tz);
    if ($monthStart > $dayNumber) {
        $monthStart = new_moon_day($k, $tz);
    }
    $a11 = lunar_month11($yy, $tz);
    $b11 = $a11;
    if ($a11 >= $monthStart) {
        $lunarYear = $yy;
        $a11 = lunar_month11($yy - 1, $tz);
    } else {
        $lunarYear = $yy + 1;
        $b11 = lunar_month11($yy + 1, $tz);
    }
    $lunarDay = $dayNumber - $monthStart + 1;
    $diff = lunar_int(($monthStart - $a11) / 29);
    $lunarLeap = false;
    $lunarMonth = $diff + 11;
    if ($b11 - $a11 > 365) {
        $leapMonthDiff = leap_month_offset($a11, $tz);
        if ($diff >= $leapMonthDiff) {
            $lunarMonth = $diff + 10;
            if ($diff == $leapMonthDiff) {
                $lunarLeap = true;
            }
        }
    }
    if ($lunarMonth > 12) {
        $lunarMonth -= 12;
    }
    if ($lunarMonth >= 11 && $diff < 4) {
        $lunarYear -= 1;
    }
    return ['day' => $lunarDay, 'month' => $lunarMonth, 'year' => $lunarYear,
            'leap' => $lunarLeap, 'jd' => $dayNumber];
}

function can_chi_year(int $lunarYear): string
{
    return CAN[($lunarYear + 6) % 10] . ' ' . CHI[($lunarYear + 8) % 12];
}

function can_chi_month(int $lunarMonth, int $lunarYear): string
{
    return CAN[($lunarYear * 12 + $lunarMonth + 3) % 10] . ' ' . CHI[($lunarMonth + 1) % 12];
}

function can_chi_day(int $jd): string
{
    return CAN[($jd + 9) % 10] . ' ' . CHI[($jd + 1) % 12];
}

/** Solar term in effect today, and whether it starts today. */
function tiet_khi(int $jd): array
{
    // Evaluate at the end of the local day (start of next day), like amlich.
    $today = lunar_int(sun_longitude_deg($jd + 1) / 15);
    $yesterday = lunar_int(sun_longitude_deg($jd) / 15);
    return ['name' => TIET_KHI[$today], 'starts_today' => $today !== $yesterday];
}

/** List of auspicious hour branches, e.g. ['Tý', 'Sửu', ...]. */
function gio_hoang_dao(int $jd): array
{
    $pattern = GIO_HOANG_DAO[(($jd + 1) % 12) % 6];
    $out = [];
    for ($i = 0; $i < 12; $i++) {
        if ($pattern[$i] === '1') {
            $out[] = CHI[$i];
        }
    }
    return $out;
}
