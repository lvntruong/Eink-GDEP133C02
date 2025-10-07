#ifndef __WIFI_MANAGER_H__
#define __WIFI_MANAGER_H__

#include "esp_err.h"
#include "esp_wifi.h"
#include "esp_event.h"

// WiFi configuration
#define WIFI_SSID      "YOUR_WIFI_SSID"
#define WIFI_PASS      "YOUR_WIFI_PASSWORD"
#define WIFI_MAXIMUM_RETRY  5

// WiFi status
typedef enum {
    WIFI_CONNECTED = 0,
    WIFI_DISCONNECTED,
    WIFI_CONNECTING,
    WIFI_FAILED
} wifi_status_t;

// Function declarations
esp_err_t wifi_init(void);
esp_err_t wifi_connect(void);
esp_err_t wifi_disconnect(void);
wifi_status_t wifi_get_status(void);
void wifi_set_credentials(const char* ssid, const char* password);
void wifi_scan_networks(void);

#endif // __WIFI_MANAGER_H__
