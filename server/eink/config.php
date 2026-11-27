<?php
/**
 * Settings for calendar.php — edit freely.
 */

date_default_timezone_set('Asia/Ho_Chi_Minh');

// Public URL of this folder, as the frame sees it (written into version.json).
const PUBLIC_BASE_URL = 'https://nhap.24h.dev/eink';

// Uploaded photos (.bin 960000 bytes + .jpg thumbnail), managed by index.php.
// The frame only ever loads calendar.php; each load serves the next photo:
// a newly uploaded photo first, then older ones in turn (newest → oldest, wrap).
const IMG_DIR = __DIR__ . '/img';

// version.json always lists the single URL calendar.php. index.php bumps its
// current_version on every change so the frame refreshes within ~30s.
const VERSION_FILE = __DIR__ . '/version.json';
const DEFAULT_INTERVAL_SEC = 3600;

// Password for uploading/deleting in index.php. Empty = anyone who can open
// the page can change the frame. Strongly recommended to set one.
const ADMIN_PASSWORD = '';

// Weather location: phường Hòa Xuân, quận Cẩm Lệ, Đà Nẵng
const WEATHER_LAT = 16.004;
const WEATHER_LON = 108.222;
const WEATHER_PLACE = 'Hòa Xuân, Đà Nẵng';
const WEATHER_CACHE_TTL = 1800; // seconds

// Writable folder for the weather cache (falls back to the system temp dir)
const CACHE_DIR = __DIR__ . '/cache';

// Calendar band at the bottom of the 1200x1600 panel.
// index.php crops photos to 1200x1280 in "Chừa dải lịch" mode.
const BAND_HEIGHT = 320;

// .bin pixel order: true = each row stored right → left (x' = 1199 - x).
// The firmware (main/updater.c render_packed_rowMajorXFlip) un-mirrors rows
// before drawing, so keep this true. index.php and calendar.php both follow it.
const PANEL_MIRROR_X = true;

// Family events. Key = 'ngày-tháng'.
$CUSTOM_SOLAR = [
    // '15-3' => 'Sinh nhật Mẹ',
];
$CUSTOM_LUNAR = [
    // '12-7' => 'Giỗ Ông nội',
];
