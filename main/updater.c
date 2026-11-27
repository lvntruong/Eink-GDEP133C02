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
#include <stdbool.h>

static const char* TAG = "UPDATER";

#define NVS_NAMESPACE "eink"
#define NVS_KEY_VERSION "img_ver"

// Panel datasheet (ESP32-133C02 §7.2): keep at least 180s between refreshes.
// TEST MODE: set to 0 to follow the server's image_change_interval_sec as-is
// (fast testing). Set back to 1 for normal use — frequent refreshes wear the panel.
#define ENFORCE_PANEL_MIN_REFRESH 1   // keep >= 180s between refreshes (datasheet 7.2)
#define PANEL_MIN_REFRESH_SEC 180
#define MIN_REFRESH_INTERVAL_SEC (ENFORCE_PANEL_MIN_REFRESH ? PANEL_MIN_REFRESH_SEC : 0)
// Used when the server sends no (or an invalid) interval.
#define DEFAULT_REFRESH_INTERVAL_SEC PANEL_MIN_REFRESH_SEC

// How often to poll version.json (cheap: small JSON, no panel refresh).
#define VERSION_CHECK_INTERVAL_SEC 30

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

// Decode rowMajorXFlip packed 4bpp (server format) and send to panel using pic_display_test
static void render_packed_rowMajorXFlip(const uint8_t* data, int len)
{
    const int W = 1200;
    const int H = 1600;
    const int expected = (W * H) / 2; // 2 pixels per byte
    if (len < expected) {
        ESP_LOGE(TAG, "Image too small: %d < %d", len, expected);
        return;
    }

    // Files from the server store each row mirrored (x' = W-1-x, server/eink
    // PANEL_MIRROR_X = true). pic_display_test sends bytes in natural left→right
    // order, so un-mirror every row: reverse its bytes and swap the two pixels
    // inside each byte.
    unsigned char* buf = (unsigned char*)malloc(expected);
    if (!buf) {
        ESP_LOGE(TAG, "No memory for image buffer");
        return;
    }
    const int row_bytes = W / 2;
    for (int y = 0; y < H; ++y) {
        const uint8_t* src = data + y * row_bytes;
        unsigned char* dst = buf + y * row_bytes;
        for (int i = 0; i < row_bytes; ++i) {
            uint8_t v = src[row_bytes - 1 - i];
            dst[i] = (unsigned char)((v << 4) | (v >> 4));
        }
    }

    initEPD();
    pic_display_test(buf);
    free(buf);
}

// Fetch one image and push it to the panel. Blocks ~20s during refresh.
static void display_image(const char* img_url, int index, int count)
{
    const int MAX_IMAGE = (1200*1600)/2;
    ESP_LOGI(TAG, "Displaying image %d/%d from %s", index + 1, count, img_url);
    uint8_t* image = (uint8_t*)malloc(MAX_IMAGE);
    if (!image) {
        ESP_LOGE(TAG, "No memory for image download");
        return;
    }
    int read = 0;
    if (http_download_binary(img_url, image, MAX_IMAGE, &read) == ESP_OK) {
        ESP_LOGI(TAG, "Downloaded image size: %d", read);
        render_packed_rowMajorXFlip(image, read);
    } else {
        ESP_LOGE(TAG, "Failed to download image %s", img_url);
    }
    free(image);
}

void updater_task(void* pv)
{
    const char* version_url = (const char*)pv;
    http_client_init();
    int current_version = load_stored_version();
    int interval_sec = DEFAULT_REFRESH_INTERVAL_SEC;
    int server_interval = -1;           // last value seen, to avoid repeating the clamp warning
    int image_count = 0;
    memset(s_image_urls, 0, sizeof(s_image_urls));
    int image_index = 0;

    // Version polling and screen refresh run on separate timers: polling is a
    // small JSON GET every VERSION_CHECK_INTERVAL_SEC, while refreshes stay
    // at least MIN_REFRESH_INTERVAL_SEC apart to protect the panel.
    TickType_t last_check = 0;
    bool checked_once = false;
#if !ENFORCE_PANEL_MIN_REFRESH
    ESP_LOGW(TAG, "TEST MODE: panel minimum refresh gap (%ds) is NOT enforced", PANEL_MIN_REFRESH_SEC);
#endif
    TickType_t last_display = 0;
    bool displayed_once = false;
    bool pending_update = false;        // new version arrived; show it as soon as allowed

    for (;;) {
        TickType_t now = xTaskGetTickCount();

        if (!checked_once || (now - last_check) >= pdMS_TO_TICKS(VERSION_CHECK_INTERVAL_SEC * 1000)) {
            version_info_t info = {0};
            if (http_fetch_version_info(version_url, &info) == ESP_OK && info.image_count > 0) {
                int requested = (info.interval_sec > 0) ? info.interval_sec : DEFAULT_REFRESH_INTERVAL_SEC;
                if (requested < MIN_REFRESH_INTERVAL_SEC) {
                    if (requested != server_interval) {
                        ESP_LOGW(TAG, "Server interval %ds below panel minimum; using %ds",
                                 requested, MIN_REFRESH_INTERVAL_SEC);
                    }
                    interval_sec = MIN_REFRESH_INTERVAL_SEC;
                } else {
                    interval_sec = requested;
                }
                server_interval = requested;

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
                    pending_update = true;
                } else {
                    ESP_LOGD(TAG, "Version unchanged (%d)", current_version);
                }
            } else {
                ESP_LOGW(TAG, "Failed to fetch image metadata");
            }
            // Re-read the clock: the fetch itself can take a few seconds.
            last_check = xTaskGetTickCount();
            checked_once = true;
            now = last_check;
        }

        if (image_count > 0) {
            TickType_t since_display = now - last_display;
            bool min_gap_ok = !displayed_once || since_display >= pdMS_TO_TICKS(MIN_REFRESH_INTERVAL_SEC * 1000);
            bool interval_due = !displayed_once || since_display >= pdMS_TO_TICKS(interval_sec * 1000);

            if (interval_due || (pending_update && min_gap_ok)) {
                if (pending_update && displayed_once && !interval_due) {
                    ESP_LOGI(TAG, "Showing new version %d early", current_version);
                }
                display_image(s_image_urls[image_index], image_index, image_count);
                image_index = (image_index + 1) % image_count;
                pending_update = false;
                // Count the gap from the end of the refresh, as before.
                last_display = xTaskGetTickCount();
                displayed_once = true;
            }
        }

        vTaskDelay(pdMS_TO_TICKS(1000));
    }
}
