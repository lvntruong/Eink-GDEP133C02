<?php
/**
 * Vietnamese holidays and observances.
 *
 * 'off' => true marks official days off: the date number is drawn in red.
 * Add family events (birthdays, giỗ) in config.php ($CUSTOM_SOLAR / $CUSTOM_LUNAR).
 */

// key: 'd-m' (solar)
const SOLAR_HOLIDAYS = [
    '1-1'   => ['Tết Dương lịch', true],
    '3-2'   => ['Thành lập Đảng CSVN', false],
    '14-2'  => ['Lễ Tình nhân', false],
    '8-3'   => ['Quốc tế Phụ nữ', false],
    '30-4'  => ['Giải phóng miền Nam', true],
    '1-5'   => ['Quốc tế Lao động', true],
    '1-6'   => ['Quốc tế Thiếu nhi', false],
    '2-9'   => ['Quốc khánh', true],
    '20-10' => ['Phụ nữ Việt Nam', false],
    '20-11' => ['Nhà giáo Việt Nam', false],
    '22-12' => ['Quân đội Nhân dân VN', false],
    '24-12' => ['Đêm Giáng sinh', false],
    '25-12' => ['Giáng sinh', false],
];

// key: 'd-m' (lunar, non-leap months only)
const LUNAR_HOLIDAYS = [
    '1-1'   => ['Tết Nguyên Đán', true],
    '2-1'   => ['Tết Nguyên Đán', true],
    '3-1'   => ['Tết Nguyên Đán', true],
    '15-1'  => ['Rằm tháng Giêng', false],
    '3-3'   => ['Tết Hàn thực', false],
    '10-3'  => ['Giỗ Tổ Hùng Vương', true],
    '15-4'  => ['Lễ Phật đản', false],
    '5-5'   => ['Tết Đoan ngọ', false],
    '15-7'  => ['Lễ Vu Lan', false],
    '15-8'  => ['Tết Trung thu', false],
    '23-12' => ['Ông Công Ông Táo', false],
];

/**
 * @return array{names: string[], off: bool}
 */
function holidays_for(int $d, int $m, int $y, array $lunar, array $customSolar = [], array $customLunar = []): array
{
    $names = [];
    $off = false;

    $sKey = "$d-$m";
    if (isset(SOLAR_HOLIDAYS[$sKey])) {
        [$name, $isOff] = SOLAR_HOLIDAYS[$sKey];
        $names[] = $name;
        $off = $off || $isOff;
    }
    if (isset($customSolar[$sKey])) {
        $names[] = $customSolar[$sKey];
    }

    if (!$lunar['leap']) {
        $lKey = $lunar['day'] . '-' . $lunar['month'];
        if (isset(LUNAR_HOLIDAYS[$lKey])) {
            [$name, $isOff] = LUNAR_HOLIDAYS[$lKey];
            $names[] = $name;
            $off = $off || $isOff;
        }
        if (isset($customLunar[$lKey])) {
            $names[] = $customLunar[$lKey];
        }
    }

    // Giao thừa: last day of lunar month 12 (tomorrow is 1/1)
    $tomorrow = solar_to_lunar(...array_map('intval', explode('-', date('j-n-Y', mktime(12, 0, 0, $m, $d + 1, $y)))));
    if ($tomorrow['day'] === 1 && $tomorrow['month'] === 1 && !$tomorrow['leap']) {
        $names[] = 'Giao thừa';
        $off = true;
    }

    return ['names' => array_values(array_unique($names)), 'off' => $off];
}
