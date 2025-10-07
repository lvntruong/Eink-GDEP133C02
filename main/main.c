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
#include "image.h"
#include "wifi_manager.h"
void app_main(void)
{
    ESP_LOGI("MAIN", "Starting GDEP133C02 E-paper display with WiFi");

    //=============   WiFi Initialization ========================
    ESP_LOGI("MAIN", "Initializing WiFi...");
    if (wifi_init() == ESP_OK) {
        ESP_LOGI("MAIN", "WiFi initialized successfully");
        
        // Set your WiFi credentials here
        wifi_set_credentials("YOUR_WIFI_SSID", "YOUR_WIFI_PASSWORD");
        
        // Connect to WiFi
        if (wifi_connect() == ESP_OK) {
            ESP_LOGI("MAIN", "WiFi connected successfully");
            
            // Scan for available networks
            wifi_scan_networks();
        } else {
            ESP_LOGE("MAIN", "Failed to connect to WiFi");
        }
    } else {
        ESP_LOGE("MAIN", "Failed to initialize WiFi");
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

    initEPD();
	epdDisplayColorBar();
	delayms(2000);

	initEPD();
	pic_display_test(gImage);
	delayms(2000);

	initEPD();
	draw_checkerboard();
	delayms(2000);

	initEPD();
	epdDisplayColor(WHITE);
	delayms(2000);
//====================================================

    // Main loop with WiFi status monitoring
    while (1) {
        wifi_status_t status = wifi_get_status();
        switch (status) {
            case WIFI_CONNECTED:
                ESP_LOGI("MAIN", "WiFi: Connected");
                break;
            case WIFI_DISCONNECTED:
                ESP_LOGI("MAIN", "WiFi: Disconnected");
                break;
            case WIFI_CONNECTING:
                ESP_LOGI("MAIN", "WiFi: Connecting...");
                break;
            case WIFI_FAILED:
                ESP_LOGE("MAIN", "WiFi: Connection failed");
                break;
        }
        
        vTaskDelay(pdMS_TO_TICKS(5000)); // Check every 5 seconds
    }
} 