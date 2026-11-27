<?php
/**
 * Daily weather from Open-Meteo (free, no API key), cached on disk.
 * On network failure the last cached value is reused (marked stale).
 */

const WMO_TEXT = [
    0 => 'Trời quang', 1 => 'Ít mây', 2 => 'Có mây', 3 => 'Nhiều mây',
    45 => 'Sương mù', 48 => 'Sương mù',
    51 => 'Mưa phùn nhẹ', 53 => 'Mưa phùn', 55 => 'Mưa phùn dày',
    56 => 'Mưa phùn lạnh', 57 => 'Mưa phùn lạnh',
    61 => 'Mưa nhẹ', 63 => 'Mưa vừa', 65 => 'Mưa to',
    66 => 'Mưa lạnh', 67 => 'Mưa lạnh to',
    71 => 'Tuyết nhẹ', 73 => 'Tuyết', 75 => 'Tuyết dày', 77 => 'Mưa tuyết',
    80 => 'Mưa rào nhẹ', 81 => 'Mưa rào', 82 => 'Mưa rào rất to',
    85 => 'Mưa tuyết', 86 => 'Mưa tuyết to',
    95 => 'Dông', 96 => 'Dông, mưa đá', 99 => 'Dông, mưa đá',
];

/** Rough icon class for drawing: sun, partly, cloud, fog, rain, storm */
function wmo_icon(int $code): string
{
    if ($code === 0) return 'sun';
    if ($code <= 2) return 'partly';
    if ($code === 3) return 'cloud';
    if ($code === 45 || $code === 48) return 'fog';
    if ($code >= 95) return 'storm';
    return 'rain';
}

/**
 * @return array|null ['now' => float, 'min' => float, 'max' => float, 'rain' => int,
 *                     'code' => int, 'text' => string, 'icon' => string,
 *                     'days' => list of [date, code, min, max, rain, text, icon] (7 days, today first),
 *                     'fetched_at' => int, 'stale' => bool]
 */
function get_weather(float $lat, float $lon, string $cacheFile, int $ttlSec = 1800): ?array
{
    $cached = null;
    if (is_file($cacheFile)) {
        $cached = json_decode((string)@file_get_contents($cacheFile), true);
        if (is_array($cached) && isset($cached['days']) && time() - ($cached['fetched_at'] ?? 0) < $ttlSec
            && ($cached['date'] ?? '') === date('Y-m-d')) {
            $cached['stale'] = false;
            return $cached;
        }
    }

    $url = 'https://api.open-meteo.com/v1/forecast?' . http_build_query([
        'latitude' => $lat,
        'longitude' => $lon,
        'current' => 'temperature_2m,weather_code',
        'daily' => 'weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max',
        'timezone' => 'Asia/Ho_Chi_Minh',
        'forecast_days' => 7,
    ]);
    $ctx = stream_context_create(['http' => ['timeout' => 5, 'ignore_errors' => true]]);
    $raw = @file_get_contents($url, false, $ctx);
    $data = $raw ? json_decode($raw, true) : null;

    if (is_array($data) && isset($data['daily']['weather_code'][0])) {
        $code = (int)$data['daily']['weather_code'][0];
        $days = [];
        foreach ($data['daily']['time'] as $i => $date) {
            $c = (int)$data['daily']['weather_code'][$i];
            $days[] = [
                'date' => $date,
                'code' => $c,
                'min' => (float)$data['daily']['temperature_2m_min'][$i],
                'max' => (float)$data['daily']['temperature_2m_max'][$i],
                'rain' => (int)($data['daily']['precipitation_probability_max'][$i] ?? 0),
                'text' => WMO_TEXT[$c] ?? 'Không rõ',
                'icon' => wmo_icon($c),
            ];
        }
        $w = [
            'date' => date('Y-m-d'),
            'now' => (float)($data['current']['temperature_2m'] ?? NAN),
            'min' => (float)$data['daily']['temperature_2m_min'][0],
            'max' => (float)$data['daily']['temperature_2m_max'][0],
            'rain' => (int)($data['daily']['precipitation_probability_max'][0] ?? 0),
            'code' => $code,
            'text' => WMO_TEXT[$code] ?? 'Không rõ',
            'icon' => wmo_icon($code),
            'days' => $days,
            'fetched_at' => time(),
        ];
        @file_put_contents($cacheFile, json_encode($w, JSON_UNESCAPED_UNICODE));
        $w['stale'] = false;
        return $w;
    }

    if (is_array($cached)) {
        $cached['stale'] = true;
        return $cached;
    }
    return null;
}
