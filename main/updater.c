#include "updater.h"
#include "http_client.h"
#include "esp_log.h"
#include "nvs_flash.h"
#include "nvs.h"
#include "freertos/FreeRTOS.h"
#include "freertos/task.h"
#include "GDEP133C02.h"
#include <string.h>
#include <stdlib.h>

static const char* TAG = "UPDATER";

#define NVS_NAMESPACE "eink"
#define NVS_KEY_VERSION "img_ver"

// Avoid large stack allocations for image URL list
static char s_image_urls[8][256];

static int load_stored_version(void)
{
    nvs_handle_t h;
    esp_err_t err = nvs_open(NVS_NAMESPACE, NVS_READONLY, &h);
    if (err != ESP_OK) return -1;
    int32_t v = -1;
    err = nvs_get_i32(h, NVS_KEY_VERSION, &v);
    nvs_close(h);
    if (err != ESP_OK) return -1;
    return (int)v;
}

static void store_version(int version)
{
    nvs_handle_t h;
    if (nvs_open(NVS_NAMESPACE, NVS_READWRITE, &h) != ESP_OK) return;
    nvs_set_i32(h, NVS_KEY_VERSION, version);
    nvs_commit(h);
    nvs_close(h);
}

// Decode rowMajorXFlip packed 4bpp and send to panel using pic_display_test
static void render_packed_rowMajorXFlip(const uint8_t* data, int len)
{
    const int W = 1200;
    const int H = 1600;
    const int expected = (W * H) / 2; // 2 pixels per byte
    if (len < expected) {
        ESP_LOGE(TAG, "Image too small: %d < %d", len, expected);
        return;
    }

    // The firmware's pic_display_test expects a buffer laid out as row-major with X flipped already:
    // eink.html exporter already outputs rowMajorXFlip → the packed order matches what pic_display_test packs/reads.
    // So we can pass the packed bytes directly after expanding to controller's expected format per row halves.

    // However, pic_display_test expects a contiguous byte-per-two-pixels array with the same packing. We can pass data as is.
    // But we need a writable buffer because pic_display_test uses indices; allocate and copy for safety.
    unsigned char* buf = (unsigned char*)malloc(expected);
    if (!buf) {
        ESP_LOGE(TAG, "No memory for image buffer");
        return;
    }
    memcpy(buf, data, expected);

    initEPD();
    pic_display_test(buf);
    free(buf);
}

void updater_task(void* pv)
{
    const char* version_url = (const char*)pv;
    http_client_init();
    int stored_version = load_stored_version();
    int current_version = stored_version;
    int interval_sec = 30;
    int image_count = 0;
    memset(s_image_urls, 0, sizeof(s_image_urls));
    int image_index = 0;
    TickType_t last_check = xTaskGetTickCount();

    for(;;){
        TickType_t now = xTaskGetTickCount();
        if ((now - last_check) >= pdMS_TO_TICKS(5000)) {
            version_info_t info = {0};
            if (http_fetch_version_info(version_url, &info) == ESP_OK && info.image_count > 0) {
                interval_sec = (info.interval_sec > 0) ? info.interval_sec : interval_sec;
                if (current_version != info.version || image_count == 0) {
                    ESP_LOGI(TAG, "Content update detected: new version %d (current %d), images=%d, interval=%ds",
                             info.version, current_version, info.image_count, interval_sec);
                    current_version = info.version;
                    image_count = info.image_count;
                    memset(s_image_urls, 0, sizeof(s_image_urls));
                    for (int i = 0; i < image_count; ++i) {
                        strncpy(s_image_urls[i], info.image_urls[i], sizeof(s_image_urls[i]) - 1);
                    }
                    image_index = 0;
                    store_version(current_version);
                } else {
                    ESP_LOGI(TAG, "Version unchanged (%d); refreshing interval to %ds", current_version, interval_sec);
                }
            } else {
                ESP_LOGW(TAG, "Failed to fetch image metadata");
            }
            last_check = now;
        }

        if (image_count == 0) {
            vTaskDelay(pdMS_TO_TICKS(1000));
            continue;
        }

        const int MAX_IMAGE = (1200*1600)/2;
        const char* img_url = s_image_urls[image_index];
        ESP_LOGI(TAG, "Displaying image %d/%d from %s", image_index + 1, image_count, img_url);
        uint8_t* image = (uint8_t*)malloc(MAX_IMAGE);
        if (image) {
            int read = 0;
            if (http_download_binary(img_url, image, MAX_IMAGE, &read) == ESP_OK) {
                ESP_LOGI(TAG, "Downloaded image size: %d", read);
                render_packed_rowMajorXFlip(image, read);
            } else {
                ESP_LOGE(TAG, "Failed to download image %s", img_url);
            }
            free(image);
        } else {
            ESP_LOGE(TAG, "No memory for image download");
        }

        image_index = (image_index + 1) % image_count;
        vTaskDelay(pdMS_TO_TICKS(interval_sec * 1000));
    }
}

