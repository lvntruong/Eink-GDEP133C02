#include "updater.h"
#include "http_client.h"
#include "esp_log.h"
#include "nvs_flash.h"
#include "nvs.h"
#include "freertos/FreeRTOS.h"
#include "freertos/task.h"
#include "GDEP133C02.h"

static const char* TAG = "UPDATER";

#define NVS_NAMESPACE "eink"
#define NVS_KEY_VERSION "img_ver"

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
    for(;;){
        version_info_t info = {0};
        if (http_fetch_version_info(version_url, &info) == ESP_OK) {
            int current = load_stored_version();
            if (current != info.version) {
                ESP_LOGI(TAG, "New version detected: %d (current %d)", info.version, current);
                // Allocate max expected size 960000 bytes (1200*1600/2)
                const int MAX_IMAGE = (1200*1600)/2;
                uint8_t* image = (uint8_t*)malloc(MAX_IMAGE);
                if (image) {
                    int read = 0;
                    if (http_download_binary(info.url, image, MAX_IMAGE, &read) == ESP_OK) {
                        ESP_LOGI(TAG, "Downloaded image size: %d", read);
                        render_packed_rowMajorXFlip(image, read);
                        store_version(info.version);
                    } else {
                        ESP_LOGE(TAG, "Failed to download image");
                    }
                    free(image);
                } else {
                    ESP_LOGE(TAG, "No memory for image download");
                }
            } else {
                ESP_LOGI(TAG, "Version unchanged: %d", current);
            }
        } else {
            ESP_LOGW(TAG, "Failed to fetch version info");
        }
        vTaskDelay(pdMS_TO_TICKS(5000));
    }
}

