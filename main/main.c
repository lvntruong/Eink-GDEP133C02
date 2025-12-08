#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <dirent.h>
#include <sys/unistd.h>
#include <sys/stat.h>
#include <assert.h>
#include "esp_partition.h"
#include "esp_err.h"
#include "esp_log.h"
#include "esp_spiffs.h"
#include "freertos/FreeRTOS.h"
#include "freertos/task.h"
#include "esp_system.h"
#include "usbcdc.h"
#include "esp_vfs_fat.h"
#include "GDEP133C02.h"
#include "comm.h"
#include "pindefine.h"
#include "status.h"
// #include "image.h"
#include "wifi_provisioning.h"
#include "nvs_flash.h"
#include "updater.h"
void app_main(void)
{
    ESP_LOGI("MAIN", "Starting GDEP133C02 E-paper display with WiFi Provisioning");

    // Init NVS for version storage
    esp_err_t nvs_ret = nvs_flash_init();
    if (nvs_ret == ESP_ERR_NVS_NO_FREE_PAGES || nvs_ret == ESP_ERR_NVS_NEW_VERSION_FOUND) {
        ESP_ERROR_CHECK(nvs_flash_erase());
        ESP_ERROR_CHECK(nvs_flash_init());
    }

    //=============   WiFi Provisioning Initialization ========================
    ESP_LOGI("MAIN", "Initializing WiFi provisioning system...");
    if (wifi_provisioning_init() == ESP_OK) {
        ESP_LOGI("MAIN", "WiFi provisioning system initialized successfully");
    } else {
        ESP_LOGE("MAIN", "Failed to initialize WiFi provisioning system");
    }
    //===============================================================

//=============   EPD Initial ========================

   	//=============   Control Signal Setting ========================
	initialGpio();
	initialSpi();
	setGpioLevel(LOAD_SW,GPIO_HIGH);
    epdHardwareReset();
	setPinCsAll(GPIO_HIGH);
	//===============================================================

	//epdStatus = checkDriverICStatus();

    // initEPD();
	// epdDisplayColorBar();
	// delayms(2000);

	// initEPD();
	// pic_display_test(gImage);
	// delayms(2000);

	// initEPD();
	// draw_checkerboard();
	// delayms(2000);

	initEPD();
	epdDisplayColor(WHITE);
	delayms(2000);
//====================================================

    // Main loop with WiFi provisioning status monitoring
    while (1) {
        wifi_prov_status_t status = wifi_provisioning_get_status();
        switch (status) {
            case WIFI_PROV_AP_MODE:
                ESP_LOGI("MAIN", "🔧 WiFi: AP Mode - Connect to 'ESP32_Config' and visit http://192.168.4.1");
                break;
            case WIFI_PROV_STA_MODE: {
                char ip_address[16] = {0};
                char ssid[32] = {0};
                if (wifi_provisioning_get_ip_address(ip_address)) {
                    if (wifi_provisioning_get_current_ssid(ssid)) {
                        ESP_LOGI("MAIN", "✅ WiFi: Connected to '%s' with IP: %s", ssid, ip_address);
                    } else {
                        ESP_LOGI("MAIN", "✅ WiFi: Connected with IP: %s", ip_address);
                    }
                } else {
                    ESP_LOGI("MAIN", "✅ WiFi: Connected to STA");
                }
                static bool updater_started = false;
                if (!updater_started) {
                    updater_started = true;
                    // Start updater task to poll version.json every 5s
                    static const char* kVersionUrl = "http://lvntruong.synology.me/version.json";
                    // Increased stack to handle JSON parsing and HTTP work
                    xTaskCreate(updater_task, "updater", 12288, (void*)kVersionUrl, 5, NULL);
                }
                break;
            }
            case WIFI_PROV_CONNECTING:
                ESP_LOGI("MAIN", "🔄 WiFi: Connecting to STA...");
                break;
            case WIFI_PROV_FAILED:
                ESP_LOGE("MAIN", "❌ WiFi: Connection failed - AP mode will restart");
                break;
        }
        
        // Check for reset button press
        if (wifi_provisioning_check_reset_button()) {
            ESP_LOGI("MAIN", "🔄 WiFi credentials cleared, restarting system...");
            esp_restart();
        }
        
        vTaskDelay(pdMS_TO_TICKS(5000)); // Check every 5 seconds
    }
} 