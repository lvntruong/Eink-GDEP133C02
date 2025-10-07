# WiFi Integration for GDEP133C02 E-paper Display

## Tổng quan
Dự án này đã được tích hợp WiFi để có thể kết nối internet và tải dữ liệu từ web để hiển thị trên màn hình E-paper 13.3 inch.

## Cấu hình WiFi

### 1. Cập nhật thông tin WiFi
Trong file `main/wifi_manager.h`, thay đổi:
```c
#define WIFI_SSID      "YOUR_WIFI_SSID"      // Thay bằng tên WiFi của bạn
#define WIFI_PASS      "YOUR_WIFI_PASSWORD"  // Thay bằng mật khẩu WiFi
```

Hoặc trong `main.c`, sử dụng:
```c
wifi_set_credentials("TEN_WIFI_CUA_BAN", "MAT_KHAU_WIFI");
```

### 2. Build và Flash
```bash
# Build dự án
idf.py build

# Flash lên ESP32-S3
idf.py flash monitor
```

## Chức năng WiFi

### Kết nối WiFi
```c
// Khởi tạo WiFi
wifi_init();

// Kết nối
wifi_connect();

// Kiểm tra trạng thái
wifi_status_t status = wifi_get_status();
```

### Quét mạng WiFi
```c
wifi_scan_networks(); // Hiển thị danh sách mạng WiFi có sẵn
```

### HTTP Client
```c
// GET request
http_get_request("https://api.example.com/data");

// POST request
http_post_request("https://api.example.com/update", "{\"data\":\"value\"}");

// Download image
char image_buffer[1024];
http_download_image("https://example.com/image.jpg", image_buffer, sizeof(image_buffer));
```

## Ví dụ sử dụng

### 1. Hiển thị thông tin thời tiết
```c
// Tải dữ liệu thời tiết từ API
http_get_request("https://api.openweathermap.org/data/2.5/weather?q=Hanoi&appid=YOUR_API_KEY");
```

### 2. Tải và hiển thị hình ảnh
```c
char image_data[960000]; // Buffer cho hình ảnh E-paper
if (http_download_image("https://example.com/epaper_image.jpg", image_data, sizeof(image_data)) == ESP_OK) {
    // Hiển thị hình ảnh lên màn hình E-paper
    pic_display_test((const unsigned char*)image_data);
}
```

### 3. Cập nhật nội dung từ server
```c
// Gửi dữ liệu lên server
const char* json_data = "{\"display\":\"Hello World\",\"color\":\"black\"}";
http_post_request("https://your-server.com/update-display", json_data);
```

## Cấu trúc file

- `wifi_manager.h/c`: Quản lý kết nối WiFi
- `http_client.h/c`: HTTP client để giao tiếp với web
- `main.c`: File chính tích hợp WiFi với E-paper display

## Lưu ý

1. **Bảo mật**: Không hardcode thông tin WiFi trong code production
2. **Memory**: ESP32-S3 có đủ RAM để xử lý WiFi và E-paper display
3. **Power**: WiFi tiêu thụ nhiều năng lượng, cân nhắc sử dụng deep sleep
4. **Error handling**: Luôn kiểm tra lỗi khi kết nối WiFi

## Troubleshooting

### WiFi không kết nối được
- Kiểm tra SSID và password
- Đảm bảo ESP32-S3 trong tầm phủ sóng WiFi
- Kiểm tra log để xem lỗi chi tiết

### HTTP request thất bại
- Kiểm tra kết nối internet
- Verify URL và API endpoint
- Kiểm tra certificate SSL nếu dùng HTTPS

### Memory issues
- Giảm buffer size nếu cần
- Sử dụng streaming cho file lớn
- Monitor heap memory usage

