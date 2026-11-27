# Lịch ảnh cho khung E Ink GDEP133C02

Khung chỉ tải **một URL duy nhất**: `calendar.php`. Mỗi lần khung vẽ lại, server chọn ảnh tiếp theo trong `img/`
và vẽ đè dải lịch 1200×320 phía dưới: dương lịch, âm lịch, can chi, giờ hoàng đạo, ngày lễ / tiết khí,
thời tiết hiện tại + 7 ngày (Open-Meteo). Firmware không cần biết có bao nhiêu ảnh.

Thứ tự chiếu: ảnh mới upload được chiếu trước, sau đó lần lượt các ảnh cũ hơn (mới → cũ), hết thì quay vòng.

## Cài đặt
1. Chép cả thư mục `eink/` lên PHP server (PHP ≥ 8.0, GD có FreeType).
2. Cho PHP quyền ghi: thư mục `eink/` (để ghi `version.json`), `eink/img/`, `eink/cache/`.
3. Sửa `config.php`:
   - `PUBLIC_BASE_URL`: URL thư mục này mà khung truy cập được.
   - **`ADMIN_PASSWORD`**: đặt mật khẩu, nếu để trống thì ai mở được trang cũng upload/xoá được.
   - Toạ độ thời tiết, sinh nhật / ngày giỗ gia đình.

## Dùng
Mở `index.php` → Upload Image → chỉnh → **Lưu ảnh này lên khung**.
- Ảnh được dither ngay trên trình duyệt, server chỉ lưu `.bin` (960000 byte) + thumbnail `.jpg` vào `img/`.
- Mỗi lần upload, `version.json` tăng `current_version` → khung tải lại trong khoảng 30 giây
  (vẫn giữ khoảng cách tối thiểu 3 phút giữa 2 lần vẽ để bảo vệ màn).
- "Đổi ảnh sau" ghi `image_change_interval_sec` (≥ 60 giây; firmware vẫn giữ tối thiểu 180 giây nếu ENFORCE_PANEL_MIN_REFRESH = 1); xoá ảnh / đổi chu kỳ không tăng version.

`version.json` do `index.php` tự ghi, luôn chỉ có một URL:
```json
{ "settings": { "image_change_interval_sec": 3600, "current_version": 5 },
  "images": [ { "url": "https://nhap.24h.dev/eink/calendar.php" } ] }
```

## Xem trước / kiểm tra
- `calendar.php?format=png`: ảnh đang chiếu + lịch, màu mô phỏng màn thật (không làm xoay ảnh).
- `calendar.php?photo=<tên>.bin&format=png`: một ảnh cụ thể (link ở mỗi ảnh trong thư viện).
- `&date=2026-02-17`: xem một ngày khác.
- Header `X-Photo` của mỗi response cho biết ảnh nào vừa được chọn.
