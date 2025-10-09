#include "wifi_provisioning.h"
#include "esp_log.h"
#include "esp_wifi.h"
#include "esp_netif.h"
#include "esp_event.h"
#include "esp_http_server.h"
#include "nvs_flash.h"
#include "nvs.h"
#include "freertos/FreeRTOS.h"
#include "freertos/task.h"
#include "freertos/event_groups.h"
#include "lwip/err.h"
#include "lwip/sys.h"
#include <string.h>
#include <sys/param.h>
#include "driver/gpio.h"

static const char *TAG = "WIFI_PROVISIONING";

// WiFi provisioning status
static wifi_prov_status_t current_status = WIFI_PROV_AP_MODE;

// Event group for WiFi events
#define WIFI_CONNECTED_BIT BIT0
#define WIFI_FAIL_BIT      BIT1
static EventGroupHandle_t s_wifi_event_group;

// HTTP server handle
static httpd_handle_t server = NULL;

// Reset button configuration (GPIO 0 - BOOT button on most ESP32 boards)
#define RESET_BUTTON_GPIO    GPIO_NUM_0
#define RESET_HOLD_TIME_MS   5000

// WiFi event handler
static void wifi_event_handler(void* arg, esp_event_base_t event_base,
                              int32_t event_id, void* event_data)
{
    if (event_base == WIFI_EVENT && event_id == WIFI_EVENT_STA_START) {
        ESP_LOGI(TAG, "WiFi station started, connecting...");
        current_status = WIFI_PROV_CONNECTING;
        esp_wifi_connect();
    } else if (event_base == WIFI_EVENT && event_id == WIFI_EVENT_STA_DISCONNECTED) {
        ESP_LOGI(TAG, "WiFi disconnected");
        current_status = WIFI_PROV_FAILED;
        xEventGroupSetBits(s_wifi_event_group, WIFI_FAIL_BIT);
    } else if (event_base == IP_EVENT && event_id == IP_EVENT_STA_GOT_IP) {
        ip_event_got_ip_t* event = (ip_event_got_ip_t*) event_data;
        ESP_LOGI(TAG, "🎉 WiFi Connected Successfully!");
        ESP_LOGI(TAG, "📡 IP Address: " IPSTR, IP2STR(&event->ip_info.ip));
        ESP_LOGI(TAG, "🌐 Gateway: " IPSTR, IP2STR(&event->ip_info.gw));
        ESP_LOGI(TAG, "🔧 Netmask: " IPSTR, IP2STR(&event->ip_info.netmask));
        ESP_LOGI(TAG, "✅ WiFi connection established and ready!");
        xEventGroupSetBits(s_wifi_event_group, WIFI_CONNECTED_BIT);
        current_status = WIFI_PROV_STA_MODE;
    }
}

// HTTP GET handler for configuration page
static esp_err_t config_get_handler(httpd_req_t *req)
{
    const char* html_page = 
        "<!DOCTYPE html>"
        "<html>"
        "<head>"
        "<meta charset='UTF-8'>"
        "<meta name='viewport' content='width=device-width, initial-scale=1.0'>"
        "<title>ESP32 WiFi Configuration</title>"
        "<style>"
        "body { font-family: Arial, sans-serif; max-width: 400px; margin: 50px auto; padding: 20px; }"
        "h1 { color: #333; text-align: center; }"
        "form { background: #f9f9f9; padding: 20px; border-radius: 8px; }"
        "label { display: block; margin-bottom: 5px; font-weight: bold; }"
        "input[type='text'], input[type='password'] { width: 100%; padding: 10px; margin-bottom: 15px; border: 1px solid #ddd; border-radius: 4px; box-sizing: border-box; }"
        "button { background: #007bff; color: white; padding: 12px 20px; border: none; border-radius: 4px; cursor: pointer; width: 100%; font-size: 16px; }"
        "button:hover { background: #0056b3; }"
        ".status { margin-top: 20px; padding: 10px; border-radius: 4px; }"
        ".success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }"
        ".error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }"
        "</style>"
        "</head>"
        "<body>"
        "<h1>ESP32 WiFi Configuration</h1>"
        "<form method='POST' action='/save'>"
        "<label for='ssid'>WiFi SSID:</label>"
        "<input type='text' id='ssid' name='ssid' required>"
        "<label for='password'>WiFi Password:</label>"
        "<input type='password' id='password' name='password'>"
        "<button type='submit'>Connect to WiFi</button>"
        "</form>"
        "<div class='status'>"
        "<p><strong>Instructions:</strong></p>"
        "<p>1. Enter your WiFi network name (SSID)</p>"
        "<p>2. Enter your WiFi password (if required)</p>"
        "<p>3. Click 'Connect to WiFi'</p>"
        "<p>4. The device will attempt to connect and restart</p>"
        "</div>"
        "<div style='text-align: center; margin-top: 20px;'>"
        "<a href='/status' style='background: #28a745;'>Check WiFi Status</a>"
        "</div>"
        "</body>"
        "</html>";

    httpd_resp_set_type(req, "text/html");
    return httpd_resp_send(req, html_page, HTTPD_RESP_USE_STRLEN);
}

// HTTP POST handler for saving WiFi credentials
static esp_err_t config_post_handler(httpd_req_t *req)
{
    char content[1024];
    size_t recv_size = sizeof(content);
    
    // Read POST data
    int ret = httpd_req_recv(req, content, recv_size);
    if (ret <= 0) {
        if (ret == HTTPD_SOCK_ERR_TIMEOUT) {
            httpd_resp_send_408(req);
        }
        return ESP_FAIL;
    }
    
    content[ret] = '\0';
    ESP_LOGI(TAG, "Received POST data: %s", content);
    
    // Parse form data
    char ssid[32] = {0};
    char password[64] = {0};
    
    // Simple form parsing
    char *ssid_start = strstr(content, "ssid=");
    char *password_start = strstr(content, "password=");
    
    if (ssid_start) {
        ssid_start += 5; // Skip "ssid="
        char *ssid_end = strchr(ssid_start, '&');
        if (ssid_end) {
            size_t ssid_len = ssid_end - ssid_start;
            if (ssid_len < sizeof(ssid)) {
                strncpy(ssid, ssid_start, ssid_len);
                ssid[ssid_len] = '\0';
            }
        } else {
            strncpy(ssid, ssid_start, sizeof(ssid) - 1);
        }
    }
    
    if (password_start) {
        password_start += 9; // Skip "password="
        char *password_end = strchr(password_start, '&');
        if (password_end) {
            size_t password_len = password_end - password_start;
            if (password_len < sizeof(password)) {
                strncpy(password, password_start, password_len);
                password[password_len] = '\0';
            }
        } else {
            strncpy(password, password_start, sizeof(password) - 1);
        }
    }
    
    // URL decode - improved version
    // Decode SSID
    char *src = ssid, *dst = ssid;
    while (*src) {
        if (*src == '+') {
            *dst++ = ' ';
            src++;
        } else if (*src == '%' && src[1] && src[2]) {
            char hex[3] = {src[1], src[2], '\0'};
            char *endptr;
            long val = strtol(hex, &endptr, 16);
            if (endptr == hex + 2) {
                *dst++ = (char)val;
                src += 3;
            } else {
                *dst++ = *src++;
            }
        } else {
            *dst++ = *src++;
        }
    }
    *dst = '\0';
    
    // Decode Password
    src = password;
    dst = password;
    while (*src) {
        if (*src == '+') {
            *dst++ = ' ';
            src++;
        } else if (*src == '%' && src[1] && src[2]) {
            char hex[3] = {src[1], src[2], '\0'};
            char *endptr;
            long val = strtol(hex, &endptr, 16);
            if (endptr == hex + 2) {
                *dst++ = (char)val;
                src += 3;
            } else {
                *dst++ = *src++;
            }
        } else {
            *dst++ = *src++;
        }
    }
    *dst = '\0';
    
    ESP_LOGI(TAG, "Parsed SSID: '%s', Password: '%s'", ssid, password);
    
    if (strlen(ssid) == 0) {
        const char* error_page = 
            "<!DOCTYPE html>"
            "<html><head><title>Error</title></head><body>"
            "<h1>Error</h1><p>SSID cannot be empty!</p>"
            "<a href='/'>Go back</a>"
            "</body></html>";
        httpd_resp_set_type(req, "text/html");
        return httpd_resp_send(req, error_page, HTTPD_RESP_USE_STRLEN);
    }
    
    // Save credentials to NVS
    if (wifi_provisioning_save_credentials(ssid, password) == ESP_OK) {
        ESP_LOGI(TAG, "Credentials saved successfully");
        
        // Send success page
        const char* success_page = 
            "<!DOCTYPE html>"
            "<html><head><title>Success</title></head><body>"
            "<h1>WiFi Configuration Saved</h1>"
            "<p>Credentials have been saved. The device will now attempt to connect to your WiFi network.</p>"
            "<p>If connection is successful, this AP will be turned off.</p>"
            "<p>If connection fails, this AP will remain active for reconfiguration.</p>"
            "</body></html>";
        httpd_resp_set_type(req, "text/html");
        httpd_resp_send(req, success_page, HTTPD_RESP_USE_STRLEN);
        
        // Try to connect to WiFi
        vTaskDelay(pdMS_TO_TICKS(2000)); // Give time for response to be sent
        wifi_provisioning_connect_sta(ssid, password, false);
        
    } else {
        const char* error_page = 
            "<!DOCTYPE html>"
            "<html><head><title>Error</title></head><body>"
            "<h1>Error</h1><p>Failed to save credentials!</p>"
            "<a href='/'>Go back</a>"
            "</body></html>";
        httpd_resp_set_type(req, "text/html");
        return httpd_resp_send(req, error_page, HTTPD_RESP_USE_STRLEN);
    }
    
    return ESP_OK;
}

// HTTP GET handler for status page
static esp_err_t status_get_handler(httpd_req_t *req)
{
    wifi_prov_status_t status = wifi_provisioning_get_status();
    char ip_address[16] = {0};
    char ssid[32] = {0};
    bool has_ip = wifi_provisioning_get_ip_address(ip_address);
    bool has_ssid = wifi_provisioning_get_current_ssid(ssid);
    
    const char* status_text = "";
    const char* status_color = "";
    const char* status_icon = "";
    
    switch (status) {
        case WIFI_PROV_AP_MODE:
            status_text = "AP Mode - Waiting for configuration";
            status_color = "#ff9800";
            status_icon = "🔧";
            break;
        case WIFI_PROV_STA_MODE:
            status_text = "Connected to WiFi";
            status_color = "#4caf50";
            status_icon = "✅";
            break;
        case WIFI_PROV_CONNECTING:
            status_text = "Connecting to WiFi...";
            status_color = "#2196f3";
            status_icon = "🔄";
            break;
        case WIFI_PROV_FAILED:
            status_text = "Connection failed";
            status_color = "#f44336";
            status_icon = "❌";
            break;
    }
    
    char html_page[2048];
    char ip_section[256] = "";
    char ssid_section[256] = "";
    char mode_text[64] = "";
    
    // Build IP section
    if (has_ip) {
        snprintf(ip_section, sizeof(ip_section), 
            "<div class='status-info'><span class='status-label'>IP Address:</span> <span class='status-value'>%s</span></div>", 
            ip_address);
    }
    
    // Build SSID section
    if (has_ssid) {
        snprintf(ssid_section, sizeof(ssid_section), 
            "<div class='status-info'><span class='status-label'>WiFi Network:</span> <span class='status-value'>%s</span></div>", 
            ssid);
    }
    
    // Build mode text
    switch (status) {
        case WIFI_PROV_STA_MODE:
            strcpy(mode_text, "STA (Station)");
            break;
        case WIFI_PROV_AP_MODE:
            strcpy(mode_text, "AP (Access Point)");
            break;
        case WIFI_PROV_CONNECTING:
            strcpy(mode_text, "STA (Connecting)");
            break;
        case WIFI_PROV_FAILED:
            strcpy(mode_text, "STA (Failed)");
            break;
    }
    
    snprintf(html_page, sizeof(html_page),
        "<!DOCTYPE html>"
        "<html>"
        "<head>"
        "<meta charset='UTF-8'>"
        "<meta name='viewport' content='width=device-width, initial-scale=1.0'>"
        "<title>ESP32 WiFi Status</title>"
        "<style>"
        "body { font-family: Arial, sans-serif; max-width: 500px; margin: 50px auto; padding: 20px; }"
        "h1 { color: #333; text-align: center; }"
        ".status-card { background: #f9f9f9; padding: 20px; border-radius: 8px; margin: 20px 0; }"
        ".status-header { font-size: 18px; font-weight: bold; margin-bottom: 10px; }"
        ".status-info { margin: 10px 0; }"
        ".status-label { font-weight: bold; color: #666; }"
        ".status-value { color: #333; }"
        "a { display: inline-block; background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 4px; margin: 10px 5px; }"
        "a:hover { background: #0056b3; }"
        ".refresh { background: #28a745; }"
        ".refresh:hover { background: #1e7e34; }"
        "</style>"
        "<script>"
        "function refreshPage() { location.reload(); }"
        "setTimeout(refreshPage, 5000);"
        "</script>"
        "</head>"
        "<body>"
        "<h1>%s ESP32 WiFi Status</h1>"
        "<div class='status-card'>"
        "<div class='status-header' style='color: %s;'>%s %s</div>"
        "%s"
        "%s"
        "<div class='status-info'><span class='status-label'>Mode:</span> <span class='status-value'>%s</span></div>"
        "</div>"
        "<div style='text-align: center;'>"
        "<a href='/'>Configure WiFi</a>"
        "<a href='/status' class='refresh'>Refresh Status</a>"
        "</div>"
        "</body>"
        "</html>",
        status_icon,
        status_color,
        status_icon,
        status_text,
        ip_section,
        ssid_section,
        mode_text
    );
    
    httpd_resp_set_type(req, "text/html");
    return httpd_resp_send(req, html_page, HTTPD_RESP_USE_STRLEN);
}

// Start HTTP server for WiFi configuration
static esp_err_t start_webserver(void)
{
    httpd_config_t config = HTTPD_DEFAULT_CONFIG();
    config.lru_purge_enable = true;
    config.max_uri_handlers = 8;
    config.max_resp_headers = 8;
    config.max_open_sockets = 7;
    config.backlog_conn = 5;
    config.close_fn = NULL;
    config.uri_match_fn = httpd_uri_match_wildcard;

    ESP_LOGI(TAG, "Starting server on port: '%d'", config.server_port);
    esp_err_t ret = httpd_start(&server, &config);
    if (ret == ESP_OK) {
        ESP_LOGI(TAG, "Registering URI handlers");
        
        httpd_uri_t config_get = {
            .uri       = "/",
            .method    = HTTP_GET,
            .handler   = config_get_handler,
            .user_ctx  = NULL
        };
        if (httpd_register_uri_handler(server, &config_get) != ESP_OK) {
            ESP_LOGE(TAG, "Failed to register GET handler");
            httpd_stop(server);
            server = NULL;
            return ESP_FAIL;
        }
        
        httpd_uri_t config_post = {
            .uri       = "/save",
            .method    = HTTP_POST,
            .handler   = config_post_handler,
            .user_ctx  = NULL
        };
        if (httpd_register_uri_handler(server, &config_post) != ESP_OK) {
            ESP_LOGE(TAG, "Failed to register POST handler");
            httpd_stop(server);
            server = NULL;
            return ESP_FAIL;
        }
        
        httpd_uri_t status_get = {
            .uri       = "/status",
            .method    = HTTP_GET,
            .handler   = status_get_handler,
            .user_ctx  = NULL
        };
        if (httpd_register_uri_handler(server, &status_get) != ESP_OK) {
            ESP_LOGE(TAG, "Failed to register STATUS handler");
            httpd_stop(server);
            server = NULL;
            return ESP_FAIL;
        }
        
        ESP_LOGI(TAG, "HTTP server started successfully");
        return ESP_OK;
    }
    
    ESP_LOGE(TAG, "Error starting server: %s", esp_err_to_name(ret));
    return ESP_FAIL;
}

// Stop HTTP server
static void stop_webserver(void)
{
    if (server) {
        httpd_stop(server);
        server = NULL;
    }
}

esp_err_t wifi_provisioning_save_credentials(const char* ssid, const char* password)
{
    nvs_handle_t nvs_handle;
    esp_err_t err;
    
    err = nvs_open("wifi", NVS_READWRITE, &nvs_handle);
    if (err != ESP_OK) {
        ESP_LOGE(TAG, "Error opening NVS handle: %s", esp_err_to_name(err));
        return err;
    }
    
    err = nvs_set_str(nvs_handle, "sta_ssid", ssid);
    if (err != ESP_OK) {
        ESP_LOGE(TAG, "Error setting SSID: %s", esp_err_to_name(err));
        nvs_close(nvs_handle);
        return err;
    }
    
    err = nvs_set_str(nvs_handle, "sta_pass", password);
    if (err != ESP_OK) {
        ESP_LOGE(TAG, "Error setting password: %s", esp_err_to_name(err));
        nvs_close(nvs_handle);
        return err;
    }
    
    err = nvs_commit(nvs_handle);
    if (err != ESP_OK) {
        ESP_LOGE(TAG, "Error committing NVS: %s", esp_err_to_name(err));
    }
    
    nvs_close(nvs_handle);
    ESP_LOGI(TAG, "WiFi credentials saved to NVS");
    return err;
}

bool wifi_provisioning_load_credentials(char* ssid, char* password)
{
    nvs_handle_t nvs_handle;
    esp_err_t err;
    size_t ssid_len = 32;
    size_t password_len = 64;
    
    err = nvs_open("wifi", NVS_READONLY, &nvs_handle);
    if (err != ESP_OK) {
        ESP_LOGI(TAG, "No WiFi credentials found in NVS");
        return false;
    }
    
    esp_err_t err1 = nvs_get_str(nvs_handle, "sta_ssid", ssid, &ssid_len);
    esp_err_t err2 = nvs_get_str(nvs_handle, "sta_pass", password, &password_len);
    
    nvs_close(nvs_handle);
    
    if (err1 == ESP_OK && err2 == ESP_OK) {
        ESP_LOGI(TAG, "Loaded WiFi credentials from NVS: SSID=%s", ssid);
        return true;
    }
    
    ESP_LOGI(TAG, "Failed to load WiFi credentials from NVS");
    return false;
}

esp_err_t wifi_provisioning_clear_credentials(void)
{
    nvs_handle_t nvs_handle;
    esp_err_t err;
    
    err = nvs_open("wifi", NVS_READWRITE, &nvs_handle);
    if (err != ESP_OK) {
        ESP_LOGE(TAG, "Error opening NVS handle: %s", esp_err_to_name(err));
        return err;
    }
    
    err = nvs_erase_key(nvs_handle, "sta_ssid");
    if (err != ESP_OK && err != ESP_ERR_NVS_NOT_FOUND) {
        ESP_LOGE(TAG, "Error erasing SSID: %s", esp_err_to_name(err));
    }
    
    err = nvs_erase_key(nvs_handle, "sta_pass");
    if (err != ESP_OK && err != ESP_ERR_NVS_NOT_FOUND) {
        ESP_LOGE(TAG, "Error erasing password: %s", esp_err_to_name(err));
    }
    
    err = nvs_commit(nvs_handle);
    if (err != ESP_OK) {
        ESP_LOGE(TAG, "Error committing NVS: %s", esp_err_to_name(err));
    }
    
    nvs_close(nvs_handle);
    ESP_LOGI(TAG, "WiFi credentials cleared from NVS");
    return ESP_OK;
}

esp_err_t wifi_provisioning_start_ap(void)
{
    ESP_LOGI(TAG, "Starting WiFi AP mode for provisioning");
    
    // Stop WiFi if running
    esp_wifi_stop();
    
    // Configure AP
    wifi_config_t ap_config = {
        .ap = {
            .ssid = "ESP32_Config",
            .ssid_len = 0,
            .channel = 1,
            .password = "",
            .max_connection = 4,
            .authmode = WIFI_AUTH_OPEN
        }
    };
    
    esp_err_t ret = esp_wifi_set_mode(WIFI_MODE_AP);
    if (ret != ESP_OK) {
        ESP_LOGE(TAG, "Failed to set WiFi mode: %s", esp_err_to_name(ret));
        return ret;
    }
    
    ret = esp_wifi_set_config(WIFI_IF_AP, &ap_config);
    if (ret != ESP_OK) {
        ESP_LOGE(TAG, "Failed to set AP config: %s", esp_err_to_name(ret));
        return ret;
    }
    
    ret = esp_wifi_start();
    if (ret != ESP_OK) {
        ESP_LOGE(TAG, "Failed to start WiFi: %s", esp_err_to_name(ret));
        return ret;
    }
    
    // Start HTTP server
    ret = start_webserver();
    if (ret != ESP_OK) {
        ESP_LOGE(TAG, "Failed to start HTTP server: %s", esp_err_to_name(ret));
        return ret;
    }
    
    current_status = WIFI_PROV_AP_MODE;
    ESP_LOGI(TAG, "WiFi AP started successfully. Connect to 'ESP32_Config' and visit http://192.168.4.1");
    return ESP_OK;
}

esp_err_t wifi_provisioning_connect_sta(const char* ssid, const char* password, bool keep_ap)
{
    ESP_LOGI(TAG, "Connecting to WiFi: %s", ssid);
    
    // Stop HTTP server
    stop_webserver();
    
    // Configure STA
    wifi_config_t sta_config = {0};
    strlcpy((char*)sta_config.sta.ssid, ssid, sizeof(sta_config.sta.ssid));
    strlcpy((char*)sta_config.sta.password, password, sizeof(sta_config.sta.password));
    
    esp_err_t ret = esp_wifi_set_storage(WIFI_STORAGE_FLASH);
    if (ret != ESP_OK) {
        ESP_LOGE(TAG, "Failed to set WiFi storage: %s", esp_err_to_name(ret));
        return ret;
    }
    
    if (keep_ap) {
        ret = esp_wifi_set_mode(WIFI_MODE_APSTA);
    } else {
        ret = esp_wifi_set_mode(WIFI_MODE_STA);
    }
    
    if (ret != ESP_OK) {
        ESP_LOGE(TAG, "Failed to set WiFi mode: %s", esp_err_to_name(ret));
        return ret;
    }
    
    ret = esp_wifi_set_config(WIFI_IF_STA, &sta_config);
    if (ret != ESP_OK) {
        ESP_LOGE(TAG, "Failed to set STA config: %s", esp_err_to_name(ret));
        return ret;
    }
    
    ret = esp_wifi_start();
    if (ret != ESP_OK) {
        ESP_LOGE(TAG, "Failed to start WiFi: %s", esp_err_to_name(ret));
        return ret;
    }
    
    current_status = WIFI_PROV_CONNECTING;
    
    // Wait for connection result
    EventBits_t bits = xEventGroupWaitBits(s_wifi_event_group,
            WIFI_CONNECTED_BIT | WIFI_FAIL_BIT,
            pdFALSE,
            pdFALSE,
            pdMS_TO_TICKS(10000)); // 10 second timeout
    
    if (bits & WIFI_CONNECTED_BIT) {
        ESP_LOGI(TAG, "Connected to WiFi successfully");
        if (!keep_ap) {
            // Stop AP mode after successful connection
            esp_wifi_set_mode(WIFI_MODE_STA);
        }
        return ESP_OK;
    } else if (bits & WIFI_FAIL_BIT) {
        ESP_LOGE(TAG, "Failed to connect to WiFi");
        // Restart AP mode for reconfiguration
        wifi_provisioning_start_ap();
        return ESP_FAIL;
    } else {
        ESP_LOGE(TAG, "Connection timeout");
        // Restart AP mode for reconfiguration
        wifi_provisioning_start_ap();
        return ESP_FAIL;
    }
}

wifi_prov_status_t wifi_provisioning_get_status(void)
{
    return current_status;
}

bool wifi_provisioning_check_reset_button(void)
{
    static uint32_t button_press_start = 0;
    static bool button_was_pressed = false;
    
    bool button_pressed = (gpio_get_level(RESET_BUTTON_GPIO) == 0);
    
    if (button_pressed && !button_was_pressed) {
        // Button just pressed
        button_press_start = xTaskGetTickCount();
        button_was_pressed = true;
    } else if (!button_pressed && button_was_pressed) {
        // Button released
        button_was_pressed = false;
    } else if (button_pressed && button_was_pressed) {
        // Button still pressed, check if held for 5 seconds
        uint32_t press_duration = xTaskGetTickCount() - button_press_start;
        if (press_duration >= pdMS_TO_TICKS(RESET_HOLD_TIME_MS)) {
            ESP_LOGI(TAG, "Reset button held for 5 seconds - clearing WiFi credentials");
            wifi_provisioning_clear_credentials();
            button_was_pressed = false;
            return true;
        }
    }
    
    return false;
}

esp_err_t wifi_provisioning_init(void)
{
    ESP_LOGI(TAG, "Initializing WiFi provisioning system");
    
    // Initialize NVS
    esp_err_t nvs_ret = nvs_flash_init();
    if (nvs_ret == ESP_ERR_NVS_NO_FREE_PAGES || nvs_ret == ESP_ERR_NVS_NEW_VERSION_FOUND) {
        ESP_ERROR_CHECK(nvs_flash_erase());
        nvs_ret = nvs_flash_init();
    }
    ESP_ERROR_CHECK(nvs_ret);
    
    // Initialize TCP/IP adapter
    ESP_ERROR_CHECK(esp_netif_init());
    ESP_ERROR_CHECK(esp_event_loop_create_default());
    esp_netif_create_default_wifi_ap();
    esp_netif_create_default_wifi_sta();
    
    // Create event group
    s_wifi_event_group = xEventGroupCreate();
    if (s_wifi_event_group == NULL) {
        ESP_LOGE(TAG, "Failed to create event group");
        return ESP_FAIL;
    }
    
    // Initialize WiFi
    wifi_init_config_t cfg = WIFI_INIT_CONFIG_DEFAULT();
    ESP_ERROR_CHECK(esp_wifi_init(&cfg));
    
    // Register event handlers
    esp_event_handler_instance_t instance_any_id;
    esp_event_handler_instance_t instance_got_ip;
    ESP_ERROR_CHECK(esp_event_handler_instance_register(WIFI_EVENT,
                                                        ESP_EVENT_ANY_ID,
                                                        &wifi_event_handler,
                                                        NULL,
                                                        &instance_any_id));
    ESP_ERROR_CHECK(esp_event_handler_instance_register(IP_EVENT,
                                                        IP_EVENT_STA_GOT_IP,
                                                        &wifi_event_handler,
                                                        NULL,
                                                        &instance_got_ip));
    
    // Configure reset button
    gpio_config_t io_conf = {
        .intr_type = GPIO_INTR_DISABLE,
        .mode = GPIO_MODE_INPUT,
        .pin_bit_mask = (1ULL << RESET_BUTTON_GPIO),
        .pull_down_en = 0,
        .pull_up_en = 1
    };
    gpio_config(&io_conf);
    
    // Try to load saved credentials
    char saved_ssid[32] = {0};
    char saved_password[64] = {0};
    
    if (wifi_provisioning_load_credentials(saved_ssid, saved_password)) {
        ESP_LOGI(TAG, "Found saved credentials, attempting to connect");
        if (wifi_provisioning_connect_sta(saved_ssid, saved_password, false) == ESP_OK) {
            ESP_LOGI(TAG, "Successfully connected using saved credentials");
            return ESP_OK;
        } else {
            ESP_LOGI(TAG, "Failed to connect with saved credentials, starting AP mode");
        }
    } else {
        ESP_LOGI(TAG, "No saved credentials found, starting AP mode");
    }
    
    // Start AP mode for provisioning
    return wifi_provisioning_start_ap();
}

bool wifi_provisioning_get_ip_address(char* ip_buffer)
{
    if (current_status != WIFI_PROV_STA_MODE) {
        return false;
    }
    
    esp_netif_t *netif = esp_netif_get_handle_from_ifkey("WIFI_STA_DEF");
    if (netif == NULL) {
        return false;
    }
    
    esp_netif_ip_info_t ip_info;
    if (esp_netif_get_ip_info(netif, &ip_info) != ESP_OK) {
        return false;
    }
    
    snprintf(ip_buffer, 16, IPSTR, IP2STR(&ip_info.ip));
    return true;
}

bool wifi_provisioning_get_current_ssid(char* ssid_buffer)
{
    if (current_status != WIFI_PROV_STA_MODE) {
        return false;
    }
    
    wifi_ap_record_t ap_info;
    if (esp_wifi_sta_get_ap_info(&ap_info) != ESP_OK) {
        return false;
    }
    
    strncpy(ssid_buffer, (char*)ap_info.ssid, 32);
    ssid_buffer[31] = '\0';
    return true;
}
