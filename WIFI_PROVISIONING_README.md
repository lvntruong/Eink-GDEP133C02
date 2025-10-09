# WiFi Provisioning System for GDEP133C02

## Tổng quan

Hệ thống WiFi provisioning này cho phép cấu hình WiFi một cách dễ dàng thông qua web interface mà không cần hardcode credentials trong code.

## Cách hoạt động

### 1. Khởi động lần đầu
- Khi thiết bị khởi động, hệ thống sẽ kiểm tra NVS để tìm WiFi credentials đã lưu
- Nếu không tìm thấy credentials, thiết bị sẽ tự động chuyển sang chế độ AP (Access Point)

### 2. Chế độ AP (Provisioning)
- Thiết bị tạo một WiFi network mở với tên "ESP32_Config"
- Khởi động HTTP server trên địa chỉ `192.168.4.1`
- Người dùng có thể kết nối vào network này và truy cập web interface

### 3. Cấu hình WiFi
- Mở trình duyệt và truy cập `http://192.168.4.1`
- Nhập SSID và password của WiFi network muốn kết nối
- Nhấn "Connect to WiFi"
- Thiết bị sẽ lưu credentials vào NVS và thử kết nối

### 4. Kết nối thành công
- Nếu kết nối thành công, thiết bị sẽ chuyển sang chế độ STA
- AP sẽ được tắt để tiết kiệm năng lượng
- Thiết bị sẽ duy trì kết nối WiFi

### 5. Kết nối thất bại
- Nếu kết nối thất bại, thiết bị sẽ quay lại chế độ AP
- Người dùng có thể thử cấu hình lại

## Reset WiFi Credentials

### Cách 1: Sử dụng nút BOOT
- Giữ nút BOOT (GPIO 0) trong 5 giây
- Thiết bị sẽ xóa WiFi credentials và restart
- Sau khi restart, thiết bị sẽ quay lại chế độ AP

### Cách 2: Sử dụng API
```c
wifi_provisioning_clear_credentials();
esp_restart();
```

## API Functions

### Khởi tạo
```c
esp_err_t wifi_provisioning_init(void);
```

### Quản lý AP mode
```c
esp_err_t wifi_provisioning_start_ap(void);
```

### Kết nối STA
```c
esp_err_t wifi_provisioning_connect_sta(const char* ssid, const char* password, bool keep_ap);
```

### Quản lý credentials
```c
esp_err_t wifi_provisioning_save_credentials(const char* ssid, const char* password);
bool wifi_provisioning_load_credentials(char* ssid, char* password);
esp_err_t wifi_provisioning_clear_credentials(void);
```

### Kiểm tra trạng thái
```c
wifi_prov_status_t wifi_provisioning_get_status(void);
bool wifi_provisioning_check_reset_button(void);
```

## Trạng thái WiFi

- `WIFI_PROV_AP_MODE`: Đang ở chế độ AP, chờ cấu hình
- `WIFI_PROV_STA_MODE`: Đã kết nối thành công với WiFi
- `WIFI_PROV_CONNECTING`: Đang thử kết nối với WiFi
- `WIFI_PROV_FAILED`: Kết nối thất bại

## Cấu hình

### GPIO Reset Button
- Mặc định sử dụng GPIO 0 (nút BOOT)
- Có thể thay đổi bằng cách sửa `RESET_BUTTON_GPIO` trong `wifi_provisioning.c`

### AP Configuration
- SSID: "ESP32_Config"
- Password: Không có (open network)
- Channel: 1
- Max connections: 4

### HTTP Server
- Port: 80
- Endpoints:
  - `GET /`: Trang cấu hình WiFi
  - `POST /save`: Lưu WiFi credentials

## Build và Flash

1. Đảm bảo ESP-IDF đã được cài đặt
2. Build project:
   ```bash
   idf.py build
   ```
3. Flash và monitor:
   ```bash
   idf.py flash monitor
   ```

## Troubleshooting

### Không thể kết nối vào AP
- Kiểm tra xem thiết bị có đang ở chế độ AP không
- Thử reset thiết bị
- Kiểm tra log để xem lỗi

### Web interface không load
- Đảm bảo đã kết nối vào network "ESP32_Config"
- Thử truy cập `http://192.168.4.1` thay vì `https://`
- Kiểm tra firewall/antivirus

### Không thể kết nối WiFi
- Kiểm tra SSID và password
- Đảm bảo WiFi network có thể truy cập được
- Kiểm tra khoảng cách và tín hiệu

### Reset button không hoạt động
- Kiểm tra GPIO configuration
- Đảm bảo giữ nút đủ 5 giây
- Kiểm tra pull-up resistor

## Security Notes

- AP network là mở (không có password) để dễ dàng cấu hình
- Credentials được lưu trong NVS với encryption
- Nên tắt AP sau khi kết nối thành công để bảo mật
- Có thể thêm authentication cho web interface nếu cần

## Customization

### Thay đổi AP SSID
Sửa trong `wifi_provisioning.c`:
```c
.ap = {
    .ssid = "Your_Custom_SSID",
    // ...
}
```

### Thêm authentication cho AP
```c
.ap = {
    .ssid = "ESP32_Config",
    .password = "your_password",
    .authmode = WIFI_AUTH_WPA2_PSK,
    // ...
}
```

### Customize web interface
Sửa HTML trong `config_get_handler()` function trong `wifi_provisioning.c`
