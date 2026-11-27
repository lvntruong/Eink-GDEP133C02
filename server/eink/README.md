# Lịch vạn niên cho khung E Ink GDEP133C02

`calendar.php` lấy ảnh `.bin` đã dither (xuất từ `eink.html`) và vẽ đè một dải lịch 1200×320 vào phía dưới:
dương lịch, âm lịch, can chi, giờ hoàng đạo, ngày lễ / tiết khí, thời tiết hiện tại + dự báo 7 ngày (Open-Meteo, không cần key).
Firmware không cần sửa — thiết bị vẫn chỉ tải một file 960000 byte.

## Cài đặt
1. Chép cả thư mục `eink/` lên PHP server (cần PHP ≥ 8.0, extension GD có FreeType).
2. Cho phép ghi vào `eink/cache/` (cache thời tiết 30 phút; nếu không ghi được sẽ dùng thư mục temp của hệ thống).
3. Sửa `config.php` nếu cần: toạ độ thời tiết, sinh nhật / ngày giỗ gia đình.

## Chuẩn bị ảnh
Trong `eink.html` chọn **Khung ảnh → Chừa dải lịch**: ảnh được crop vào 1200×1280, 320px dưới để trống.
Xuất `.bin` và upload vào `eink/` (ví dụ `image1.bin`).

## version.json
Thay URL ảnh bằng URL của calendar.php:
```json
"images": ["https://nhap.24h.dev/eink/calendar.php?photo=image1.bin"]
```
Mỗi lần thiết bị vẽ lại ảnh, nó tải lại URL này nên ngày giờ và thời tiết luôn mới.
Muốn lịch đổi theo ngày mà không cần đổi ảnh, đặt `image_change_interval_sec` (ví dụ 3600).

## Xem trước / kiểm tra
- `calendar.php?photo=image1.bin&format=png`: ảnh PNG mô phỏng màu thật của màn.
- `&date=2026-02-17`: xem một ngày khác (Tết, Trung thu…).
- Không có `photo` (hoặc file sai kích thước) → nền trắng, chỉ có lịch.
