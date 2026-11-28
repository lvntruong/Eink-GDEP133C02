<?php
require __DIR__ . '/config.php';
require __DIR__ . '/lib/gallery.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') { gallery_handle_post(); exit; }
header('Cache-Control: no-store');
$SERVER_STATE = [
    'images' => gallery_list(),
    'interval' => gallery_interval(),
    'version' => gallery_read_version()['settings']['current_version'] ?? null,
    'needPassword' => ADMIN_PASSWORD !== '',
    'bandHeight' => BAND_HEIGHT,
    'mirrorX' => PANEL_MIRROR_X,
];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8" />
  <title>NeoFrame Lịch ảnh</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <link href="https://fonts.googleapis.com/css2?family=Orbitron&display=swap" rel="stylesheet">
  <style>
    body { font-family:'Segoe UI',Tahoma,Geneva,Verdana,sans-serif; background:#1a1a2e; color:#e5e5e5; margin:0; padding:20px; min-height:100vh; display:flex; flex-direction:column; align-items:center; box-sizing:border-box; }
    h1 { font-family:'Orbitron',sans-serif; color:#00adb5; margin:10px 0; font-size:2.5em; text-shadow:2px 2px 5px rgba(0,173,181,.7); text-align:center; }
    h2 { font-size:1em; color:#00adb5; margin:18px 0 8px; }
    .container { background:#16213e; border-radius:12px; padding:15px; box-shadow:0 10px 20px rgba(0,0,0,.3); max-width:680px; width:100%; box-sizing:border-box; }
    .file-upload-container { position:sticky; top:10px; z-index:100; background:#16213e; padding:10px 0; border-radius:8px; text-align:center; }
    label.file-label { display:inline-block; padding:12px 24px; background:#00adb5; color:#fff; border-radius:8px; cursor:pointer; font-weight:bold; transition:background-color .3s, transform .2s; font-size:1.1em; }
    .drop-overlay { display:none; position:fixed; inset:0; z-index:1000; background:rgba(0,173,181,.25); border:4px dashed #00adb5; pointer-events:none;
                    align-items:center; justify-content:center; font-size:1.6em; font-weight:bold; color:#fff; text-shadow:0 2px 8px rgba(0,0,0,.6); }
    body.drop-active .drop-overlay { display:flex; }
    label.file-label:hover { background:#007f91; transform:scale(1.05); }
    input[type="file"] { display:none; }
    select, input[type="range"] { width:100%; padding:8px; border-radius:5px; border:none; outline:none; font-size:1em; background:#1f4068; color:#e5e5e5; margin-bottom:10px; }
    #canvas { border:2px solid #00adb5; border-radius:8px; margin:15px auto; display:block; max-width:100%; height:auto; background:#fff; }
    #canvas.croppable { cursor:grab; touch-action:none; }
    #canvas.dragging { cursor:grabbing; }
    .controls-group { margin-bottom:15px; }
    .controls-group label { display:block; font-size:.9em; margin-bottom:5px; }
    .slider-container { display:flex; align-items:center; gap:10px; margin-bottom:6px; }
    .slider-container label { flex:0 0 120px; font-size:.9em; }
    .slider-container input[type="range"] { margin-bottom:0; }
    .slider-container output { flex:0 0 44px; text-align:right; font-variant-numeric:tabular-nums; font-size:.9em; }
    .row { display:flex; align-items:center; gap:10px; flex-wrap:wrap; font-size:.9em; }
    .palette { display:grid; grid-template-columns:repeat(3, 1fr); gap:8px; margin-bottom:10px; }
    .palette label { display:flex; align-items:center; gap:8px; font-size:.9em; }
    .palette input[type="color"] { width:44px; height:32px; border:none; background:none; padding:0; cursor:pointer; }
    .hint { font-size:.8em; color:#9fb3c8; line-height:1.4; margin:4px 0 10px; }
    .button-group { display:flex; flex-wrap:wrap; justify-content:center; gap:10px; }
    button { padding:10px 20px; border:none; border-radius:8px; background:#00adb5; color:#fff; cursor:pointer; font-weight:bold; transition:background-color .3s, transform .2s; font-size:1em; }
    button.secondary { background:#1f4068; }
    button:hover { background:#007f91; transform:scale(1.05); }
    #log { margin-top:15px; padding:10px; background:#1f4068; border-radius:8px; max-height:150px; overflow-y:auto; font-size:.9em; line-height:1.4; }
    .back-to-top { position:fixed; bottom:20px; right:20px; padding:10px 15px; background:#00adb5; color:#fff; border-radius:50%; cursor:pointer; display:none; transition:background-color .3s; }
    .back-to-top:hover { background:#007f91; }
    .server-box { margin-top:18px; padding:12px; background:#1f4068; border-radius:8px; }
    .server-box input[type="password"], .server-box input[type="number"] { padding:8px; border-radius:5px; border:none; background:#16213e; color:#e5e5e5; font-size:1em; }
    .server-box input[type="number"] { width:110px; }
    #saveToServer { width:100%; margin:10px 0 0; font-size:1.1em; }
    .gallery { display:grid; grid-template-columns:repeat(3, 1fr); gap:10px; margin-top:10px; }
    .card { background:#16213e; border-radius:8px; padding:6px; font-size:.8em; display:flex; flex-direction:column; gap:6px; }
    .card.now { outline:2px solid #00adb5; }
    .card img, .card .noimg { width:100%; aspect-ratio:3/4; object-fit:cover; border-radius:4px; background:#e8e8e8; }
    .card .meta { display:flex; justify-content:space-between; align-items:center; gap:4px; }
    .card a { color:#00adb5; }
    .card button { padding:4px 10px; font-size:.85em; background:#b21318; }
    @media (max-width: 600px) {
      h1{font-size:2em;} .container{padding:10px;}
      button, label.file-label{padding:10px 15px; font-size:.9em;}
      .slider-container label{font-size:.8em; flex:0 0 90px;}
      .palette { grid-template-columns:repeat(2, 1fr); }
    }
  </style>
</head>
<body>
  <div class="container">
    <h1>NeoFrame</h1>

    <div class="drop-overlay">Thả ảnh vào đây</div>
    <div class="file-upload-container">
      <label for="upload" class="file-label">Upload Image</label>
      <input type="file" id="upload" accept="image/*">
      <div class="hint" style="margin:6px 0 0">hoặc kéo thả ảnh vào trang · dán ảnh bằng Ctrl/⌘+V</div>
    </div>

    <div class="controls-group" style="display:none;">
      <label for="esp32-ip">ESP32 IP Address:</label>
      <input type="text" id="esp32-ip" value="192.168.4.1" placeholder="Enter ESP32 IP Address"
             style="width:100%;padding:8px;border-radius:5px;border:none;background:#1f4068;color:#e5e5e5;">
    </div>

    <h2>Khung ảnh</h2>
    <div class="controls-group">
      <select id="frameMode">
        <option value="band" selected>Chừa dải lịch: ảnh 1200×1280, dưới để trống 320px</option>
        <option value="full">Toàn màn hình 1200×1600</option>
      </select>
      <div class="slider-container">
        <label for="cropZoom">Thu phóng</label>
        <input type="range" id="cropZoom" min="0.5" max="4" step="0.01" value="1">
        <output for="cropZoom">100%</output>
      </div>
      <p class="hint">Kéo trên ảnh xem trước để chọn vùng giữ lại, lăn chuột hoặc dùng thanh trên để phóng to / thu nhỏ.
        100% = phủ kín khung; thu nhỏ hết cỡ = giữ trọn ảnh, phần thừa để trắng.</p>
      <button class="secondary" id="cropReset">Căn giữa lại</button>
    </div>

    <h2>Dithering</h2>
    <div class="controls-group">
      <select id="ditherType">
        <option value="floydSteinberg">Floyd-Steinberg (ảnh chụp)</option>
        <option value="atkinson">Atkinson (tranh vẽ / đồ hoạ, ít nhiễu)</option>
        <option value="stucki">Stucki (mịn hơn, hạt to hơn)</option>
        <option value="jarvis">Jarvis-Judice-Ninke</option>
        <option value="none">Không dither (chỉ màu gần nhất)</option>
      </select>
      <label class="row"><input type="checkbox" id="serpentine" checked> Quét zig-zag (giảm vệt sọc)</label>
    </div>

    <div class="slider-container">
      <label for="ditherStrength">Dither Strength</label>
      <input type="range" id="ditherStrength" min="0" max="1.5" step="0.05" value="0.9">
      <output for="ditherStrength"></output>
    </div>

    <h2>Chỉnh ảnh trước khi dither</h2>
    <div class="slider-container">
      <label for="brightness">Brightness</label>
      <input type="range" id="brightness" min="-60" max="60" step="1" value="10">
      <output for="brightness"></output>
    </div>
    <div class="slider-container">
      <label for="contrast">Contrast</label>
      <input type="range" id="contrast" min="0.5" max="2" step="0.05" value="1.15">
      <output for="contrast"></output>
    </div>
    <div class="slider-container">
      <label for="saturation">Saturation</label>
      <input type="range" id="saturation" min="0" max="2.5" step="0.05" value="1.3">
      <output for="saturation"></output>
    </div>
    <div class="slider-container">
      <label for="warmFix" title="Màn không có màu hồng: môi/má hồng dễ bị dither thành chấm đỏ + xanh dương (nhìn ra tím). Tăng để giữ tông đỏ ấm. 0 = tắt.">Giảm tím môi/da</label>
      <input type="range" id="warmFix" min="0" max="1" step="0.05" value="0.8">
      <output for="warmFix"></output>
    </div>
    <div class="button-group" style="justify-content:flex-start;">
      <button class="secondary" id="resetAdjust">Reset chỉnh ảnh</button>
    </div>

    <h2>Bảng màu thật của màn</h2>
    <div class="palette" id="palette"></div>
    <p class="hint">
      Đây là màu mực <b>thật</b> trên màn (tối và nhạt hơn màu "lý tưởng"). Dither theo màu thật
      cho kết quả sát với màn nhất. Giá trị mặc định chỉ là ước lượng — để hiệu chỉnh: tải
      <b>calibration .bin</b> bên dưới, đưa lên server cho màn hiển thị, chụp màn dưới ánh sáng
      ban ngày (không flash), rồi dùng ô màu (có công cụ hút màu) chọn màu từ ảnh chụp.
      Bảng màu được lưu lại trong trình duyệt.
    </p>
    <div class="row" style="margin-bottom:10px;">
      <label class="row"><input type="checkbox" id="previewReal" checked> Xem trước bằng màu thật của màn</label>
    </div>
    <div class="button-group" style="justify-content:flex-start;">
      <button class="secondary" id="paletteDefault">Màu ước lượng mặc định</button>
      <button class="secondary" id="paletteIdeal">Màu lý tưởng (cũ)</button>
      <button class="secondary" id="downloadCalib">Download calibration .bin</button>
    </div>

    <!-- Canvas xuất đúng kích thước panel -->
    <canvas id="canvas" width="1200" height="1600"></canvas>

    <div class="button-group">
      <button id="downloadBin">Download .bin (4bpp)</button>
      <button id="downloadC">Download .c (hex)</button>
      <button id="sendToESP32">Send to Frame</button>
      <button id="switchToRealTime">Switch To Real-time Mode</button>
      <button id="switchToSlideShow">Switch To Slideshow Mode</button>
    </div>

    <div class="server-box">
      <h2 style="margin-top:0">Lưu lên khung</h2>
      <div class="row" id="pwRow" style="display:none">
        <label for="adminPw">Mật khẩu</label>
        <input type="password" id="adminPw" autocomplete="current-password">
      </div>
      <button id="saveToServer">Lưu ảnh này lên khung</button>
      <p class="hint">Khung chỉ tải <code>calendar.php</code>: ảnh mới lưu được chiếu trước (trong khoảng 30 giây, cách lần vẽ trước ít nhất 3 phút), sau đó lần lượt các ảnh cũ hơn rồi quay vòng.</p>
      <div class="row">
        <label for="interval">Đổi ảnh sau</label>
        <input type="number" id="interval" min="60" step="60"> giây
        <button class="secondary" id="saveInterval">Lưu</button>
      </div>
      <h2>Ảnh trên server <span id="galleryCount"></span></h2>
      <div class="gallery" id="gallery"></div>
    </div>

    <div id="log"></div>
  </div>

  <div class="back-to-top" onclick="window.scrollTo({top:0,behavior:'smooth'})">↑</div>

  <script>
    const SERVER = <?= json_encode($SERVER_STATE, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

    /* ---------------- Constants ---------------- */
    const W = 1200, H = 1600;

    // Xuất .bin: row-major + đảo X (khớp pic_display_test trong firmware)
    const BIN_EXPORT_LAYOUT = SERVER.mirrorX ? 'rowMajorXFlip' : 'rowMajor'; // theo PANEL_MIRROR_X trong config.php

    // Thứ tự palette nội bộ (index 0..5)
    const COLORS = ['black', 'white', 'yellow', 'red', 'blue', 'green'];
    const LABEL  = { black:'Black', white:'White', yellow:'Yellow', red:'Red', blue:'Blue', green:'Green' };

    // Mã 4 bit mỗi màu — PHẢI khớp main/GDEP133C02.h:
    // BLACK 0x00, WHITE 0x11, YELLOW 0x22, RED 0x33, BLUE 0x55, GREEN 0x66
    const NIBBLE = { black:0x0, white:0x1, yellow:0x2, red:0x3, blue:0x5, green:0x6 };

    // Giá trị 1 byte/pixel cho controller (chỉ dùng bởi Send to Frame của firmware gốc)
    const CONTROLLER8 = { black:0x00, white:0xff, yellow:0xe2, red:0x4c, blue:0x1d, green:0x96 };

    const IDEAL_PALETTE = {
      black:'#000000', white:'#ffffff', yellow:'#ffff00', red:'#ff0000', blue:'#0000ff', green:'#00ff00'
    };
    // Ước lượng màu thật của Spectra 6 — nên hiệu chỉnh lại theo màn của bạn
    const DEFAULT_PALETTE = {
      black:'#191e21', white:'#e8e8e8', yellow:'#efde44', red:'#b21318', blue:'#2157ba', green:'#125f20'
    };
    const PALETTE_STORAGE_KEY = 'neoframe.palette.v1';

    /* ---------------- State ---------------- */
    let srcImageData = null;   // ảnh gốc đã crop 1200x1600 — KHÔNG bao giờ bị sửa
    let indexMap = null;       // kết quả dither: Uint8Array W*H, giá trị 0..5 (theo COLORS)
    let palette = loadPalette();

    /* ---------------- Utils ---------------- */
    function log(msg){
      const el = document.getElementById('log');
      el.innerHTML += msg + '<br>';
      el.scrollTop = el.scrollHeight;
    }
    function hexToRgb(hex){
      const v = parseInt(hex.slice(1), 16);
      return { r:(v>>16)&255, g:(v>>8)&255, b:v&255 };
    }
    function loadPalette(){
      try {
        const saved = JSON.parse(localStorage.getItem(PALETTE_STORAGE_KEY) || 'null');
        if (saved && COLORS.every(c => /^#[0-9a-f]{6}$/i.test(saved[c]))) return saved;
      } catch (e) { /* storage không dùng được → dùng mặc định */ }
      return { ...DEFAULT_PALETTE };
    }
    function savePalette(){
      try { localStorage.setItem(PALETTE_STORAGE_KEY, JSON.stringify(palette)); } catch (e) {}
    }

    /* ---------------- Color science ---------------- */
    function srgbToLinear(c){
      c /= 255;
      return c > 0.04045 ? Math.pow((c + 0.055) / 1.055, 2.4) : c / 12.92;
    }
    function rgbToLab(r, g, b){
      const R = srgbToLinear(r), G = srgbToLinear(g), B = srgbToLinear(b);
      let x = (R*0.4124 + G*0.3576 + B*0.1805) / 0.95047;
      let y = (R*0.2126 + G*0.7152 + B*0.0722);
      let z = (R*0.0193 + G*0.1192 + B*0.9505) / 1.08883;
      const f = t => t > 0.008856 ? Math.cbrt(t) : (7.787*t) + 16/116;
      x = f(x); y = f(y); z = f(z);
      return [116*y - 16, 500*(x - y), 200*(y - z)];
    }

    // Palette dùng để tính toán (luôn là màu thật — đó là cái màn hiển thị được)
    let palRgb = [], palLab = [];
    // Cache màu gần nhất theo màu đã lượng tử 6 bit/kênh → nhanh hơn nhiều
    const NEAREST_CACHE = new Int8Array(64*64*64);
    function rebuildPalette(){
      palRgb = COLORS.map(c => hexToRgb(palette[c]));
      palLab = palRgb.map(p => rgbToLab(p.r, p.g, p.b));
      NEAREST_CACHE.fill(-1);
    }
    function nearestIndex(r, g, b){
      const key = ((r >> 2) << 12) | ((g >> 2) << 6) | (b >> 2);
      const cached = NEAREST_CACHE[key];
      if (cached >= 0) return cached;
      const [L, A, B] = rgbToLab(r, g, b);
      let best = 0, bestD = Infinity;
      for (let i = 0; i < palLab.length; i++){
        const dl = L - palLab[i][0], da = A - palLab[i][1], db = B - palLab[i][2];
        const d = dl*dl + da*da + db*db;   // CIE76: độ sáng và màu sắc cân bằng
        if (d < bestD){ bestD = d; best = i; }
      }
      NEAREST_CACHE[key] = best;
      return best;
    }

    /* ---------------- Adjust ---------------- */
    // Màn không có màu hồng: hồng ngả tím (đỏ trội, B > G) bị dither thành chấm đỏ + chấm
    // xanh dương, mắt trộn lại thành tím. Với các màu đỏ-hồng (môi, má, da) kéo B về G để
    // dither chỉ dùng đỏ + trắng. Lọc theo sắc độ nên tím/lavender thật (hoa, áo) giữ nguyên.
    function adjustToFloat(src, brightness, contrast, saturation, warmFix){
      const d = src.data;
      const out = new Float32Array(W * H * 3);
      for (let i = 0, j = 0; i < d.length; i += 4, j += 3){
        let r = d[i], g = d[i+1], b = d[i+2];
        if (warmFix && r >= b && b > g && r - g >= 12){
          const t = (b - g) / (r - g);              // 0 = đỏ/cam … 1 = magenta
          const w = Math.max(0, Math.min(1, (0.85 - t) / 0.4));
          b -= (b - g) * warmFix * w;
        }
        // saturation quanh độ sáng của pixel
        const lum = 0.299*r + 0.587*g + 0.114*b;
        r = lum + (r - lum) * saturation;
        g = lum + (g - lum) * saturation;
        b = lum + (b - lum) * saturation;
        // contrast + brightness
        out[j]   = (r - 128) * contrast + 128 + brightness;
        out[j+1] = (g - 128) * contrast + 128 + brightness;
        out[j+2] = (b - 128) * contrast + 128 + brightness;
      }
      return out;
    }

    /* ---------------- Dither ---------------- */
    // [dx, dy, weight] — dx tính theo hướng quét (được lật khi quét ngược)
    const KERNELS = {
      floydSteinberg: { div:16, k:[[1,0,7],[-1,1,3],[0,1,5],[1,1,1]] },
      // Atkinson chỉ khuếch tán 6/8 sai số → tương phản cao, ít nhiễu
      atkinson:       { div:8,  k:[[1,0,1],[2,0,1],[-1,1,1],[0,1,1],[1,1,1],[0,2,1]] },
      stucki:         { div:42, k:[[1,0,8],[2,0,4],[-2,1,2],[-1,1,4],[0,1,8],[1,1,4],[2,1,2],[-2,2,1],[-1,2,2],[0,2,4],[1,2,2],[2,2,1]] },
      jarvis:         { div:48, k:[[1,0,7],[2,0,5],[-2,1,3],[-1,1,5],[0,1,7],[1,1,5],[2,1,3],[-2,2,1],[-1,2,3],[0,2,5],[1,2,3],[2,2,1]] },
      none:           { div:1,  k:[] }
    };

    function dither(work, type, strength, serpentine){
      const { div, k } = KERNELS[type] || KERNELS.floydSteinberg;
      const out = new Uint8Array(W * H);
      for (let y = 0; y < H; y++){
        const dir = (serpentine && (y & 1)) ? -1 : 1;
        for (let xi = 0; xi < W; xi++){
          const x = dir > 0 ? xi : W - 1 - xi;
          const p = y * W + x, j = p * 3;
          // Kẹp giá trị đọc vào 0..255 (sai số vẫn giữ dạng số thực, không làm tròn)
          const r = Math.min(255, Math.max(0, work[j]));
          const g = Math.min(255, Math.max(0, work[j+1]));
          const b = Math.min(255, Math.max(0, work[j+2]));
          const ci = nearestIndex(r | 0, g | 0, b | 0);
          out[p] = ci;
          if (!k.length) continue;
          const c = palRgb[ci];
          const er = (r - c.r) * strength / div;
          const eg = (g - c.g) * strength / div;
          const eb = (b - c.b) * strength / div;
          for (let n = 0; n < k.length; n++){
            const nx = x + k[n][0] * dir, ny = y + k[n][1];
            if (nx < 0 || nx >= W || ny >= H) continue;
            const q = (ny * W + nx) * 3, w = k[n][2];
            work[q] += er * w; work[q+1] += eg * w; work[q+2] += eb * w;
          }
        }
      }
      return out;
    }

    /* ---------------- Preview ---------------- */
    function drawIndexMap(map){
      const useReal = document.getElementById('previewReal').checked;
      const cols = COLORS.map(c => hexToRgb(useReal ? palette[c] : IDEAL_PALETTE[c]));
      const ctx = document.getElementById('canvas').getContext('2d');
      const img = ctx.createImageData(W, H);
      const d = img.data;
      for (let p = 0, i = 0; p < map.length; p++, i += 4){
        const c = cols[map[p]];
        d[i] = c.r; d[i+1] = c.g; d[i+2] = c.b; d[i+3] = 255;
      }
      ctx.putImageData(img, 0, 0);
    }

    /* ---------------- Pipeline ---------------- */
    function val(id){ return parseFloat(document.getElementById(id).value); }

    function render(){
      if (!srcImageData) return;
      const t0 = performance.now();
      const work = adjustToFloat(srcImageData, val('brightness'), val('contrast'), val('saturation'),
                                 val('warmFix'));
      indexMap = dither(work, document.getElementById('ditherType').value,
                        val('ditherStrength'), document.getElementById('serpentine').checked);
      drawIndexMap(indexMap);
      log(`Đã xử lý trong ${Math.round(performance.now() - t0)} ms`);
    }

    let renderTimer = null;
    function scheduleRender(){
      clearTimeout(renderTimer);
      renderTimer = setTimeout(render, 200);
    }

    /* ---------------- Packing ---------------- */
    function remapLayout(map, layout){
      if (layout === 'rowMajor') return map;
      const out = new Uint8Array(map.length);
      for (let y = 0; y < H; y++){
        const row = y * W;
        for (let x = 0; x < W; x++) out[row + (W - 1 - x)] = map[row + x];
      }
      return out;
    }
    function pack4bpp(map){
      const nib = COLORS.map(c => NIBBLE[c]);
      const out = new Uint8Array(map.length / 2);
      for (let i = 0, o = 0; i < map.length; i += 2, o++){
        out[o] = (nib[map[i]] << 4) | nib[map[i+1]];
      }
      return out;
    }
    function exportPacked(map){
      return pack4bpp(remapLayout(map, BIN_EXPORT_LAYOUT));
    }
    function saveBlob(blob, name){
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url; a.download = name; a.click();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
    }

    /* ---------------- Downloads ---------------- */
    function requireImage(){
      if (!indexMap){ log('Chưa có ảnh — hãy Upload Image trước.'); return false; }
      return true;
    }
    function downloadBin(){
      if (!requireImage()) return;
      const packed = exportPacked(indexMap);
      saveBlob(new Blob([packed], { type:'application/octet-stream' }), `image_${W}x${H}_4bpp.bin`);
      log(`Đã xuất .bin: ${packed.length} bytes`);
    }
    function downloadCArray(){
      if (!requireImage()) return;
      const packed = exportPacked(indexMap);
      let out = `// sixColor, 4bpp, ${W}x${H}, bytes/row=${W/2}, layout=${BIN_EXPORT_LAYOUT}\n`;
      out += `// nibble map: ` + COLORS.map(c => `${LABEL[c]}=${NIBBLE[c]}`).join(', ') + '\n';
      out += 'const unsigned char gImage[] = {\n';
      const parts = [];
      for (let i = 0; i < packed.length; i++){
        parts.push('0x' + packed[i].toString(16).padStart(2, '0') + ((i + 1) % 16 === 0 ? ',\n' : ', '));
      }
      out += parts.join('').replace(/,\s*$/, '') + '\n};\n';
      saveBlob(new Blob([out], { type:'text/plain' }), 'image_data_array.c');
    }

    // 6 dải ngang (trên → dưới): Black, White, Yellow, Red, Blue, Green
    function downloadCalibration(){
      const map = new Uint8Array(W * H);
      const band = Math.ceil(H / COLORS.length);
      for (let y = 0; y < H; y++) map.fill(Math.min(COLORS.length - 1, Math.floor(y / band)), y * W, (y + 1) * W);
      indexMap = map;
      drawIndexMap(map);
      const packed = exportPacked(map);
      saveBlob(new Blob([packed], { type:'application/octet-stream' }), 'calibration_6colors.bin');
      log('Đã xuất calibration_6colors.bin — dải từ trên xuống: ' + COLORS.map(c => LABEL[c]).join(', '));
    }

    /* ---------------- Palette UI ---------------- */
    function buildPaletteUI(){
      const box = document.getElementById('palette');
      box.innerHTML = '';
      for (const c of COLORS){
        const lab = document.createElement('label');
        const inp = document.createElement('input');
        inp.type = 'color'; inp.value = palette[c]; inp.dataset.color = c;
        inp.addEventListener('input', () => {
          palette[c] = inp.value; savePalette(); rebuildPalette(); scheduleRender();
        });
        lab.appendChild(inp);
        lab.appendChild(document.createTextNode(LABEL[c]));
        box.appendChild(lab);
      }
    }
    function setPalette(p){
      palette = { ...p }; savePalette(); rebuildPalette(); buildPaletteUI(); scheduleRender();
    }

    /* ---------------- UI Wiring ---------------- */
    const ADJUST_DEFAULTS = { brightness:10, contrast:1.15, saturation:1.3, warmFix:0.8, ditherStrength:0.9 };
    function syncOutputs(){
      for (const id of Object.keys(ADJUST_DEFAULTS)){
        const el = document.getElementById(id);
        document.querySelector(`output[for="${id}"]`).textContent = el.value;
      }
    }
    for (const id of Object.keys(ADJUST_DEFAULTS)){
      document.getElementById(id).addEventListener('input', () => { syncOutputs(); scheduleRender(); });
    }
    document.getElementById('resetAdjust').addEventListener('click', () => {
      for (const [id, v] of Object.entries(ADJUST_DEFAULTS)) document.getElementById(id).value = v;
      syncOutputs(); scheduleRender();
    });
    document.getElementById('ditherType').addEventListener('change', scheduleRender);
    document.getElementById('frameMode').addEventListener('change', () => {
      try { localStorage.setItem('neoframe.frameMode', document.getElementById('frameMode').value); } catch (e) {}
      if (srcImg) cropChanged(true);
    });
    try {
      const fm = localStorage.getItem('neoframe.frameMode');
      if (fm === 'full' || fm === 'band') document.getElementById('frameMode').value = fm;
    } catch (e) {}
    document.getElementById('serpentine').addEventListener('change', scheduleRender);
    document.getElementById('previewReal').addEventListener('change', () => { if (indexMap) drawIndexMap(indexMap); });
    document.getElementById('paletteDefault').addEventListener('click', () => setPalette(DEFAULT_PALETTE));
    document.getElementById('paletteIdeal').addEventListener('click', () => setPalette(IDEAL_PALETTE));
    document.getElementById('downloadCalib').addEventListener('click', downloadCalibration);

    document.getElementById('upload').addEventListener('change', handleFileUpload);
    document.getElementById('downloadBin').addEventListener('click', downloadBin);
    document.getElementById('downloadC').addEventListener('click', downloadCArray);
    document.getElementById('sendToESP32').addEventListener('click', sendToESP32);
    document.getElementById('switchToRealTime').addEventListener('click', switchToRealTime);
    document.getElementById('switchToSlideShow').addEventListener('click', switchToSlideShow);

    window.addEventListener('scroll', () => {
      document.querySelector('.back-to-top').style.display = window.scrollY > 300 ? 'block' : 'none';
    });

    // Chiều cao dải lịch do server (calendar.php) vẽ đè lên — phải khớp BAND_HEIGHT trong config.php
    const CALENDAR_BAND_H = SERVER.bandHeight;
    let srcImg = null;

    // Crop: z = độ phóng so với "phủ kín" (1 = cover), (cx, cy) = tâm vùng giữ lại, theo tỉ lệ 0..1 của ảnh gốc
    const crop = { z:1, cx:0.5, cy:0.5, zMin:1 };
    const CROP_ZMAX = 4;

    function photoAreaH(){
      return document.getElementById('frameMode').value === 'band' ? H - CALENDAR_BAND_H : H;
    }
    // Tính vị trí vẽ ảnh gốc lên vùng ảnh; kẹp tâm để không lộ nền trắng khi ảnh còn phủ được
    function cropPlacement(){
      const iw = srcImg.width, ih = srcImg.height, areaH = photoAreaH();
      const cover = Math.max(W / iw, areaH / ih);
      crop.zMin = Math.min(W / iw, areaH / ih) / cover;            // giữ trọn ảnh
      crop.z = Math.min(CROP_ZMAX, Math.max(crop.zMin, crop.z));
      const s = cover * crop.z;
      const clampC = (c, visible, full) => {
        if (visible >= full) return 0.5;                            // ảnh nhỏ hơn khung theo chiều này → căn giữa
        const h = visible / 2 / full;
        return Math.min(1 - h, Math.max(h, c));
      };
      crop.cx = clampC(crop.cx, W / s, iw);
      crop.cy = clampC(crop.cy, areaH / s, ih);
      return { s, areaH, dx: W / 2 - crop.cx * iw * s, dy: areaH / 2 - crop.cy * ih * s, dw: iw * s, dh: ih * s };
    }
    function paintPhoto(ctx){
      const p = cropPlacement();
      ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, W, H);
      ctx.save();
      ctx.beginPath(); ctx.rect(0, 0, W, p.areaH); ctx.clip();
      ctx.imageSmoothingQuality = 'high';
      ctx.drawImage(srcImg, p.dx, p.dy, p.dw, p.dh);
      ctx.restore();
      return p;
    }
    function syncZoomUI(){
      const z = document.getElementById('cropZoom');
      z.min = crop.zMin.toFixed(3); z.value = crop.z;
      document.querySelector('output[for="cropZoom"]').textContent = Math.round(crop.z * 100) + '%';
    }
    // Ảnh nguồn đã crop (1200x1600) cho bước dither
    function buildSource(){
      if (!srcImg) return;
      const off = document.createElement('canvas');
      off.width = W; off.height = H;
      const ctx = off.getContext('2d');
      paintPhoto(ctx);
      srcImageData = ctx.getImageData(0, 0, W, H);
      syncZoomUI();
    }
    // Xem nhanh khi đang kéo/phóng: ảnh gốc chưa dither + vùng dải lịch tô mờ
    function previewCrop(){
      const ctx = document.getElementById('canvas').getContext('2d');
      const p = paintPhoto(ctx);
      if (p.areaH < H){
        ctx.fillStyle = 'rgba(0,0,0,.55)'; ctx.fillRect(0, p.areaH, W, H - p.areaH);
        ctx.fillStyle = '#fff'; ctx.font = 'bold 48px sans-serif'; ctx.textAlign = 'center';
        ctx.fillText('Dải lịch', W / 2, p.areaH + (H - p.areaH) / 2 + 16);
      }
      syncZoomUI();
    }
    let cropTimer = null;
    function cropChanged(immediate){
      previewCrop();
      clearTimeout(cropTimer);
      const go = () => { buildSource(); render(); };
      if (immediate) go(); else cropTimer = setTimeout(go, 300);
    }
    function flushCrop(){
      clearTimeout(cropTimer);
      buildSource();
    }

    (function setupCropControls(){
      const cv = document.getElementById('canvas');
      let drag = null;
      cv.addEventListener('pointerdown', e => {
        if (!srcImg) return;
        drag = { x:e.clientX, y:e.clientY, cx:crop.cx, cy:crop.cy };
        cv.setPointerCapture(e.pointerId);
        cv.classList.add('dragging');
        previewCrop();
      });
      cv.addEventListener('pointermove', e => {
        if (!drag) return;
        const k = W / cv.getBoundingClientRect().width;              // px CSS → px canvas
        const s = cropPlacement().s;
        crop.cx = drag.cx - (e.clientX - drag.x) * k / (s * srcImg.width);
        crop.cy = drag.cy - (e.clientY - drag.y) * k / (s * srcImg.height);
        previewCrop();
      });
      const end = () => { if (!drag) return; drag = null; cv.classList.remove('dragging'); cropChanged(true); };
      cv.addEventListener('pointerup', end);
      cv.addEventListener('pointercancel', end);
      cv.addEventListener('wheel', e => {
        if (!srcImg) return;
        e.preventDefault();
        crop.z *= Math.exp(-e.deltaY * 0.0015);
        cropChanged(false);
      }, { passive:false });
      document.getElementById('cropZoom').addEventListener('input', e => { if (srcImg) { crop.z = +e.target.value; cropChanged(false); } });
      document.getElementById('cropReset').addEventListener('click', () => {
        if (!srcImg) return;
        crop.z = 1; crop.cx = 0.5; crop.cy = 0.5;
        cropChanged(true);
      });
    })();

    function loadImageFile(file){
      if (!file) return;
      if (file.type && !file.type.startsWith('image/')) { log(`"${file.name}" không phải file ảnh.`); return; }
      const url = URL.createObjectURL(file);
      const img = new Image();
      img.onload = () => {
        srcImg = img;
        crop.z = 1; crop.cx = 0.5; crop.cy = 0.5;
        document.getElementById('canvas').classList.add('croppable');
        buildSource();
        log(`Ảnh ${img.width}x${img.height} — kéo trên ảnh để chọn vùng giữ lại`);
        render();
      };
      img.onerror = () => {
        URL.revokeObjectURL(url);
        log(`Trình duyệt không đọc được "${file.name || 'ảnh'}" (HEIC? hãy xuất sang JPG/PNG).`);
      };
      img.src = url;
    }
    function handleFileUpload(ev){
      const file = ev.target.files[0];
      ev.target.value = '';
      loadImageFile(file);
    }

    // Kéo thả file ảnh vào bất kỳ đâu trên trang, hoặc dán (Ctrl/Cmd+V) ảnh đã copy
    (function setupDropAndPaste(){
      const hasFiles = e => [...(e.dataTransfer?.types || [])].includes('Files');
      let depth = 0;
      window.addEventListener('dragenter', e => {
        if (!hasFiles(e)) return;
        e.preventDefault();
        if (++depth === 1) document.body.classList.add('drop-active');
      });
      window.addEventListener('dragover', e => {
        if (!hasFiles(e)) return;
        e.preventDefault();
        e.dataTransfer.dropEffect = 'copy';
      });
      window.addEventListener('dragleave', e => {
        if (!hasFiles(e)) return;
        if (--depth <= 0) { depth = 0; document.body.classList.remove('drop-active'); }
      });
      window.addEventListener('drop', e => {
        if (!hasFiles(e)) return;
        e.preventDefault();
        depth = 0; document.body.classList.remove('drop-active');
        const files = [...e.dataTransfer.files];
        const img = files.find(f => f.type.startsWith('image/')) || files[0];
        if (files.length > 1) log(`Đã thả ${files.length} file — dùng "${img.name}".`);
        loadImageFile(img);
      });
      window.addEventListener('paste', e => {
        const t = e.target;
        if (t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA')) return;
        const item = [...(e.clipboardData?.items || [])].find(i => i.kind === 'file' && i.type.startsWith('image/'));
        if (item) { e.preventDefault(); loadImageFile(item.getAsFile()); }
      });
    })();

    rebuildPalette();
    buildPaletteUI();
    syncOutputs();

    /* ---------------- Server: lưu ảnh + thư viện ---------------- */
    const PW_KEY = 'neoframe.adminPw';
    function serverForm(action){
      const fd = new FormData();
      fd.append('action', action);
      fd.append('password', document.getElementById('adminPw').value);
      return fd;
    }
    async function serverPost(fd){
      const res = await fetch('index.php', { method:'POST', body:fd });
      let data;
      try { data = await res.json(); } catch (e) { throw new Error(`Server trả về lỗi HTTP ${res.status}`); }
      if (!data.ok) throw new Error(data.error || `HTTP ${res.status}`);
      try { localStorage.setItem(PW_KEY, document.getElementById('adminPw').value); } catch (e) {}
      applyServerState(data);
      return data;
    }
    function fmtTime(t){
      const d = new Date(t * 1000);
      const p = n => String(n).padStart(2, '0');
      return `${p(d.getDate())}/${p(d.getMonth() + 1)} ${p(d.getHours())}:${p(d.getMinutes())}`;
    }
    function applyServerState(st){
      if (st.interval) document.getElementById('interval').value = st.interval;
      if (!st.images) return;
      const box = document.getElementById('gallery');
      box.innerHTML = '';
      document.getElementById('galleryCount').textContent = `(${st.images.length})`;
      if (!st.images.length) box.innerHTML = '<p class="hint">Chưa có ảnh nào — khung đang hiện lịch trên nền trắng.</p>';
      st.images.forEach((im, i) => {
        const card = document.createElement('div');
        card.className = 'card' + (i === 0 ? ' now' : '');
        const stem = im.name.replace(/\.bin$/, '');
        const pic = im.thumb ? document.createElement('img') : document.createElement('div');
        if (im.thumb) { pic.src = `img/${stem}.jpg`; pic.loading = 'lazy'; pic.alt = im.name; } else pic.className = 'noimg';
        const meta = document.createElement('div');
        meta.className = 'meta';
        const link = document.createElement('a');
        link.href = `calendar.php?photo=${encodeURIComponent(im.name)}&format=png`;
        link.target = '_blank';
        link.textContent = fmtTime(im.time) + (i === 0 ? ' · mới nhất' : '');
        const del = document.createElement('button');
        del.textContent = 'Xoá';
        del.addEventListener('click', async () => {
          if (!confirm('Xoá ảnh này khỏi khung?')) return;
          const fd = serverForm('delete'); fd.append('name', im.name);
          try { await serverPost(fd); log('Đã xoá ' + im.name); } catch (e) { log('Lỗi: ' + e.message); }
        });
        meta.append(link, del);
        card.append(pic, meta);
        box.appendChild(card);
      });
    }
    function makeThumb(){
      // ảnh đã dither (màu thật) thu nhỏ 300x400 làm thumbnail
      const t = document.createElement('canvas');
      t.width = 300; t.height = 400;
      const ctx = t.getContext('2d');
      ctx.imageSmoothingQuality = 'high';
      ctx.drawImage(document.getElementById('canvas'), 0, 0, 300, 400);
      return new Promise(r => t.toBlob(r, 'image/jpeg', 0.85));
    }
    async function saveToServer(){
      if (!srcImg) { log('Chưa có ảnh — hãy Upload Image trước.'); return; }
      if (document.getElementById('frameMode').value !== 'band'
          && !confirm('Ảnh đang ở chế độ toàn màn hình, dải lịch sẽ che 320px dưới cùng. Vẫn lưu?')) return;
      flushCrop();
      clearTimeout(renderTimer);
      render();                                  // đảm bảo .bin khớp đúng vùng crop + các thanh chỉnh hiện tại
      const btn = document.getElementById('saveToServer');
      btn.disabled = true; btn.textContent = 'Đang lưu…';
      try {
        const fd = serverForm('upload');
        fd.append('bin', new Blob([exportPacked(indexMap)], { type:'application/octet-stream' }), 'image.bin');
        const thumb = await makeThumb();
        if (thumb) fd.append('thumb', thumb, 'thumb.jpg');
        const data = await serverPost(fd);
        log(`Đã lưu lên khung (version ${data.version}). Khung sẽ đổi sang ảnh này trong khoảng 30 giây.`);
      } catch (e) {
        log('Lỗi lưu: ' + e.message);
      } finally {
        btn.disabled = false; btn.textContent = 'Lưu ảnh này lên khung';
      }
    }
    document.getElementById('saveToServer').addEventListener('click', saveToServer);
    document.getElementById('saveInterval').addEventListener('click', async () => {
      const fd = serverForm('settings'); fd.append('interval', document.getElementById('interval').value);
      try { const d = await serverPost(fd); log(`Đã đặt chu kỳ ${d.interval} giây.`); } catch (e) { log('Lỗi: ' + e.message); }
    });
    if (SERVER.needPassword) {
      document.getElementById('pwRow').style.display = '';
      try { document.getElementById('adminPw').value = localStorage.getItem(PW_KEY) || ''; } catch (e) {}
    }
    applyServerState(SERVER);

    /* ---------------- ESP32 Controls (firmware gốc NeoFrame AP mode) ---------------- */
    async function sendToESP32(){
      if (!requireImage()) return;
      // Firmware gốc nhận 1 byte/pixel theo mã controller
      const vals = COLORS.map(c => CONTROLLER8[c]);
      const packedController = new Uint8Array(indexMap.length);
      for (let i = 0; i < indexMap.length; i++) packedController[i] = vals[indexMap[i]];

      const esp32IP = (document.getElementById('esp32-ip').value.trim() || '192.168.4.1');
      const CHUNK_SIZE = 384000;
      const DELAY_TIME = 1000;

      try{
        const total = Math.ceil(packedController.length / CHUNK_SIZE);
        for (let i = 0; i < total; i++){
          const chunk = packedController.slice(i * CHUNK_SIZE, (i + 1) * CHUNK_SIZE);
          const form = new FormData();
          form.append('data', new Blob([chunk], { type:'application/octet-stream' }), 'image_data.bin');
          const res = await fetch(`http://${esp32IP}/upload`, { method:'POST', body:form, mode:'cors' });
          if (!res.ok) throw new Error(`Error: ${res.statusText}`);
          const txt = await res.text();
          console.log('Server response:', txt);
          if (txt.includes("文件上传成功")) { log('Image uploaded to ESP32 successfully.'); break; }
          await new Promise(r => setTimeout(r, DELAY_TIME));
        }
      }catch(e){ console.error(e); log('Unable to send data to ESP32 via Wi-Fi'); }
    }

    async function switchToRealTime(){
      const esp32IP = (document.getElementById('esp32-ip').value.trim() || '192.168.4.1');
      try{
        const res = await fetch(`http://${esp32IP}/switchToRealTime`, { method:'POST', mode:'cors' });
        if (!res.ok) throw new Error(`Error: ${res.statusText}`);
        const t = await res.text(); if (t.includes("切换到实时模式成功")) log('Switched to real-time mode');
      }catch(e){ console.error(e); log('Failed to switch to real-time mode'); }
    }

    async function switchToSlideShow(){
      const esp32IP = (document.getElementById('esp32-ip').value.trim() || '192.168.4.1');
      try{
        const res = await fetch(`http://${esp32IP}/switchToSlideShow`, { method:'POST', mode:'cors' });
        if (!res.ok) throw new Error(`Error: ${res.statusText}`);
        const t = await res.text(); if (t.includes("切换到轮播模式成功")) log('Switched to slideshow mode');
      }catch(e){ console.error(e); log('Failed to switch to slideshow mode'); }
    }
  </script>
</body>
</html>
