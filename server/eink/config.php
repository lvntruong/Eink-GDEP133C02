<?php
/**
 * Settings for calendar.php — edit freely.
 */

date_default_timezone_set('Asia/Ho_Chi_Minh');

// Where the dithered photo .bin files live (exported from eink.html).
// calendar.php?photo=image1.bin reads PHOTO_DIR/image1.bin
const PHOTO_DIR = __DIR__;

// Weather location: phường Hòa Xuân, quận Cẩm Lệ, Đà Nẵng
const WEATHER_LAT = 16.004;
const WEATHER_LON = 108.222;
const WEATHER_PLACE = 'Hòa Xuân, Đà Nẵng';
const WEATHER_CACHE_TTL = 1800; // seconds

// Writable folder for the weather cache (falls back to the system temp dir)
const CACHE_DIR = __DIR__ . '/cache';

// Calendar band at the bottom of the 1200x1600 panel.
// In eink.html choose "Chừa dải lịch" so photos are cropped to 1200x1280.
const BAND_HEIGHT = 320;

// Family events. Key = 'ngày-tháng'.
$CUSTOM_SOLAR = [
    // '15-3' => 'Sinh nhật Mẹ',
];
$CUSTOM_LUNAR = [
    // '12-7' => 'Giỗ Ông nội',
];
