<?php
/**
 * Photo store for the frame: img/*.bin (+ .jpg thumbnails) and version.json.
 * Requires config.php.
 */

const GALLERY_BIN_SIZE = 960000;

/** @return list<array{name:string, time:int, thumb:bool}> newest first */
function gallery_list(): array
{
    $out = [];
    foreach (glob(IMG_DIR . '/*.bin') ?: [] as $path) {
        if (filesize($path) !== GALLERY_BIN_SIZE) continue;
        $name = basename($path);
        $out[] = [
            'name' => $name,
            'time' => filemtime($path),
            'thumb' => is_file(IMG_DIR . '/' . substr($name, 0, -4) . '.jpg'),
        ];
    }
    usort($out, fn($a, $b) => [$b['time'], $b['name']] <=> [$a['time'], $a['name']]);
    return $out;
}

/**
 * Photo for this frame refresh. Rotation state lives in $stateFile.
 * - A photo uploaded after the last pick is shown first (newest of them).
 * - Otherwise the next older photo after the last one shown, wrapping to the newest.
 * $advance = false (previews) returns the current photo without moving on.
 */
function gallery_pick(string $stateFile, bool $advance): ?string
{
    $list = gallery_list();
    if (!$list) return null;

    $fp = fopen($stateFile, 'c+');
    if ($fp) flock($fp, LOCK_EX);
    $state = $fp ? json_decode((string)stream_get_contents($fp), true) : null;
    $last = $state['last'] ?? null;
    $seenUpto = (int)($state['seen_upto'] ?? 0);
    $names = array_column($list, 'name');
    $idx = $last === null ? false : array_search($last, $names, true);

    if (!$advance) {
        $pick = $idx === false ? $names[0] : $last;
    } elseif ($list[0]['time'] > $seenUpto) {
        $pick = $names[0];                              // fresh upload goes first
        $seenUpto = $list[0]['time'];
    } else {
        $pick = $names[$idx === false ? 0 : ($idx + 1) % count($names)];
    }

    if ($fp) {
        if ($advance) {
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode(['last' => $pick, 'seen_upto' => $seenUpto, 'at' => time()]));
        }
        flock($fp, LOCK_UN);
        fclose($fp);
    }
    return $pick;
}

function gallery_valid_name(string $name): bool
{
    return (bool)preg_match('/^[A-Za-z0-9_-][A-Za-z0-9._-]*\.bin$/', $name);
}

function gallery_read_version(): array
{
    $v = is_file(VERSION_FILE) ? json_decode((string)file_get_contents(VERSION_FILE), true) : null;
    return is_array($v) ? $v : [];
}

function gallery_interval(): int
{
    $v = gallery_read_version();
    return (int)($v['settings']['image_change_interval_sec'] ?? DEFAULT_INTERVAL_SEC);
}

/**
 * Rewrite version.json (single URL: calendar.php). $bump = true (new upload)
 * increments current_version so the frame reloads now instead of waiting for
 * the next interval. The frame re-reads the interval on every 30s poll, so
 * interval changes need no bump.
 */
function gallery_write_version(?int $interval = null, bool $bump = false): array
{
    $old = gallery_read_version();
    $urls = [['url' => rtrim(PUBLIC_BASE_URL, '/') . '/calendar.php']];

    $doc = [
        'settings' => [
            'image_change_interval_sec' => $interval ?? (int)($old['settings']['image_change_interval_sec'] ?? DEFAULT_INTERVAL_SEC),
            'current_version' => (int)($old['settings']['current_version'] ?? 0) + ($bump ? 1 : 0),
        ],
        'images' => $urls,
    ];
    $tmp = VERSION_FILE . '.tmp';
    if (file_put_contents($tmp, json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n") === false
        || !rename($tmp, VERSION_FILE)) {
        throw new RuntimeException('Không ghi được version.json (kiểm tra quyền ghi thư mục)');
    }
    return $doc;
}

/** Handle POST from index.php and print a JSON response. */
function gallery_handle_post(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    try {
        if (ADMIN_PASSWORD !== '' && !hash_equals(ADMIN_PASSWORD, (string)($_POST['password'] ?? ''))) {
            http_response_code(403);
            throw new RuntimeException('Sai mật khẩu');
        }
        $action = $_POST['action'] ?? '';
        $interval = null;

        if ($action === 'upload') {
            $f = $_FILES['bin'] ?? null;
            if (!$f || $f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Upload lỗi (mã ' . ($f['error'] ?? '?') . ')');
            if ($f['size'] !== GALLERY_BIN_SIZE) throw new RuntimeException('File .bin phải đúng ' . GALLERY_BIN_SIZE . ' byte');
            if (!is_dir(IMG_DIR) && !mkdir(IMG_DIR, 0775, true)) throw new RuntimeException('Không tạo được thư mục img');
            $stem = date('Ymd-His') . '-' . bin2hex(random_bytes(3));
            if (!move_uploaded_file($f['tmp_name'], IMG_DIR . "/$stem.bin")) throw new RuntimeException('Không lưu được file');
            $t = $_FILES['thumb'] ?? null;
            if ($t && $t['error'] === UPLOAD_ERR_OK && $t['size'] < 512000
                && (getimagesize($t['tmp_name'])[2] ?? 0) === IMAGETYPE_JPEG) {
                move_uploaded_file($t['tmp_name'], IMG_DIR . "/$stem.jpg");
            }
        } elseif ($action === 'delete') {
            $name = (string)($_POST['name'] ?? '');
            if (!gallery_valid_name($name) || !is_file(IMG_DIR . "/$name")) throw new RuntimeException('Không tìm thấy ảnh');
            unlink(IMG_DIR . "/$name");
            @unlink(IMG_DIR . '/' . substr($name, 0, -4) . '.jpg');
        } elseif ($action === 'settings') {
            $interval = (int)($_POST['interval'] ?? 0);
            if ($interval < 180 || $interval > 7 * 86400) throw new RuntimeException('Chu kỳ phải từ 180 giây đến 7 ngày');
        } elseif ($action !== 'list') {
            throw new RuntimeException('Hành động không hợp lệ');
        }

        $doc = $action === 'list' ? gallery_read_version() : gallery_write_version($interval, $action === 'upload');
        echo json_encode(['ok' => true, 'images' => gallery_list(),
                          'version' => $doc['settings']['current_version'] ?? null,
                          'interval' => $doc['settings']['image_change_interval_sec'] ?? gallery_interval()],
                         JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        if (http_response_code() < 400) http_response_code(400);
        echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
}
