#ifndef WIFI_PROVISIONING_H
#define WIFI_PROVISIONING_H

#include "esp_err.h"
#include "esp_wifi.h"

#ifdef __cplusplus
extern "C" {
#endif

/**
 * @brief WiFi provisioning status
 */
typedef enum {
    WIFI_PROV_AP_MODE,      // AP mode for provisioning
    WIFI_PROV_STA_MODE,     // STA mode connected
    WIFI_PROV_CONNECTING,   // Connecting to STA
    WIFI_PROV_FAILED        // Connection failed
} wifi_prov_status_t;

/**
 * @brief Initialize WiFi provisioning system
 * 
 * This function will:
 * 1. Try to load saved credentials from NVS
 * 2. If credentials exist, try to connect to STA
 * 3. If no credentials or connection fails, start AP mode for provisioning
 * 
 * @return ESP_OK on success, ESP_FAIL on error
 */
esp_err_t wifi_provisioning_init(void);

/**
 * @brief Start AP mode for WiFi provisioning
 * 
 * Creates an open AP with SSID "ESP32_Config" and starts HTTP server
 * for WiFi configuration
 * 
 * @return ESP_OK on success, ESP_FAIL on error
 */
esp_err_t wifi_provisioning_start_ap(void);

/**
 * @brief Try to connect to WiFi using provided credentials
 * 
 * @param ssid WiFi SSID
 * @param password WiFi password
 * @param keep_ap Whether to keep AP running alongside STA
 * @return ESP_OK on success, ESP_FAIL on error
 */
esp_err_t wifi_provisioning_connect_sta(const char* ssid, const char* password, bool keep_ap);

/**
 * @brief Save WiFi credentials to NVS
 * 
 * @param ssid WiFi SSID
 * @param password WiFi password
 * @return ESP_OK on success, ESP_FAIL on error
 */
esp_err_t wifi_provisioning_save_credentials(const char* ssid, const char* password);

/**
 * @brief Load WiFi credentials from NVS
 * 
 * @param ssid Buffer to store SSID (must be at least 32 bytes)
 * @param password Buffer to store password (must be at least 64 bytes)
 * @return true if credentials were loaded, false otherwise
 */
bool wifi_provisioning_load_credentials(char* ssid, char* password);

/**
 * @brief Clear saved WiFi credentials from NVS
 * 
 * @return ESP_OK on success, ESP_FAIL on error
 */
esp_err_t wifi_provisioning_clear_credentials(void);

/**
 * @brief Get current WiFi provisioning status
 * 
 * @return Current status
 */
wifi_prov_status_t wifi_provisioning_get_status(void);

/**
 * @brief Check if reset button is pressed for 5 seconds
 * 
 * This function should be called periodically to check for WiFi reset
 * If button is held for 5 seconds, it will clear credentials and restart
 * 
 * @return true if reset was triggered, false otherwise
 */
bool wifi_provisioning_check_reset_button(void);

/**
 * @brief Get current IP address as string
 * 
 * @param ip_buffer Buffer to store IP address string (must be at least 16 bytes)
 * @return true if IP is available, false otherwise
 */
bool wifi_provisioning_get_ip_address(char* ip_buffer);

/**
 * @brief Get current WiFi SSID
 * 
 * @param ssid_buffer Buffer to store SSID string (must be at least 32 bytes)
 * @return true if SSID is available, false otherwise
 */
bool wifi_provisioning_get_current_ssid(char* ssid_buffer);

#ifdef __cplusplus
}
#endif

#endif // WIFI_PROVISIONING_H
