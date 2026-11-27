#include "http_client.h"
#include "esp_log.h"
#include "string.h"
#include "stdlib.h"
#include "cJSON.h"
#include "esp_crt_bundle.h"

static const char *TAG = "HTTP_CLIENT";

// HTTP event handler
static esp_err_t http_event_handler(esp_http_client_event_t *evt)
{
    switch (evt->event_id) {
        case HTTP_EVENT_ERROR:
            ESP_LOGD(TAG, "HTTP_EVENT_ERROR");
            break;
        case HTTP_EVENT_ON_CONNECTED:
            ESP_LOGD(TAG, "HTTP_EVENT_ON_CONNECTED");
            break;
        case HTTP_EVENT_HEADER_SENT:
            ESP_LOGD(TAG, "HTTP_EVENT_HEADER_SENT");
            break;
        case HTTP_EVENT_ON_HEADER:
            ESP_LOGD(TAG, "HTTP_EVENT_ON_HEADER, key=%s, value=%s", evt->header_key, evt->header_value);
            break;
        case HTTP_EVENT_ON_DATA:
            ESP_LOGD(TAG, "HTTP_EVENT_ON_DATA, len=%d", evt->data_len);
            if (!esp_http_client_is_chunked_response(evt->client)) {
                // Print the data
                printf("%.*s", evt->data_len, (char*)evt->data);
            }
            break;
        case HTTP_EVENT_ON_FINISH:
            ESP_LOGD(TAG, "HTTP_EVENT_ON_FINISH");
            break;
        case HTTP_EVENT_DISCONNECTED:
            ESP_LOGI(TAG, "HTTP_EVENT_DISCONNECTED");
            break;
        default:
            break;
    }
    return ESP_OK;
}

void http_client_init(void)
{
    ESP_LOGI(TAG, "HTTP client initialized");
}

esp_err_t http_get_request(const char* url)
{
    ESP_LOGI(TAG, "Making GET request to: %s", url);
    
    esp_http_client_config_t config = {
        .url = url,
        .crt_bundle_attach = esp_crt_bundle_attach,
        .event_handler = http_event_handler,
        .buffer_size = HTTP_CLIENT_MAX_HTTP_RECV_BUFFER,
        .buffer_size_tx = HTTP_CLIENT_MAX_HTTP_OUTPUT_BUFFER,
    };
    
    esp_http_client_handle_t client = esp_http_client_init(&config);
    if (client == NULL) {
        ESP_LOGE(TAG, "Failed to initialize HTTP client");
        return ESP_FAIL;
    }
    
    esp_err_t err = esp_http_client_perform(client);
    if (err == ESP_OK) {
        ESP_LOGI(TAG, "HTTP GET Status = %d, content_length = %"PRId64,
                esp_http_client_get_status_code(client),
                esp_http_client_get_content_length(client));
    } else {
        ESP_LOGE(TAG, "HTTP GET request failed: %s", esp_err_to_name(err));
    }
    
    esp_http_client_cleanup(client);
    return err;
}

esp_err_t http_post_request(const char* url, const char* data)
{
    ESP_LOGI(TAG, "Making POST request to: %s", url);
    
    esp_http_client_config_t config = {
        .url = url,
        .crt_bundle_attach = esp_crt_bundle_attach,
        .event_handler = http_event_handler,
        .method = HTTP_METHOD_POST,
        .buffer_size = HTTP_CLIENT_MAX_HTTP_RECV_BUFFER,
        .buffer_size_tx = HTTP_CLIENT_MAX_HTTP_OUTPUT_BUFFER,
    };
    
    esp_http_client_handle_t client = esp_http_client_init(&config);
    if (client == NULL) {
        ESP_LOGE(TAG, "Failed to initialize HTTP client");
        return ESP_FAIL;
    }
    
    // Set content type
    esp_http_client_set_header(client, "Content-Type", "application/json");
    
    // Set post data
    esp_http_client_set_post_field(client, data, strlen(data));
    
    esp_err_t err = esp_http_client_perform(client);
    if (err == ESP_OK) {
        ESP_LOGI(TAG, "HTTP POST Status = %d, content_length = %"PRId64,
                esp_http_client_get_status_code(client),
                esp_http_client_get_content_length(client));
    } else {
        ESP_LOGE(TAG, "HTTP POST request failed: %s", esp_err_to_name(err));
    }
    
    esp_http_client_cleanup(client);
    return err;
}

esp_err_t http_download_image(const char* url, char* buffer, size_t buffer_size)
{
    ESP_LOGI(TAG, "Downloading image from: %s", url);
    
    esp_http_client_config_t config = {
        .url = url,
        .crt_bundle_attach = esp_crt_bundle_attach,
        .event_handler = http_event_handler,
        .buffer_size = HTTP_CLIENT_MAX_HTTP_RECV_BUFFER,
    };
    
    esp_http_client_handle_t client = esp_http_client_init(&config);
    if (client == NULL) {
        ESP_LOGE(TAG, "Failed to initialize HTTP client");
        return ESP_FAIL;
    }
    
    esp_err_t err = esp_http_client_perform(client);
    if (err == ESP_OK) {
        int status_code = esp_http_client_get_status_code(client);
        int content_length = esp_http_client_get_content_length(client);
        
        ESP_LOGI(TAG, "HTTP Status = %d, content_length = %d", status_code, content_length);
        
        if (status_code == 200 && content_length > 0) {
            if (content_length <= buffer_size) {
                int data_read = esp_http_client_read_response(client, buffer, buffer_size);
                ESP_LOGI(TAG, "Downloaded %d bytes", data_read);
            } else {
                ESP_LOGE(TAG, "Content too large for buffer (%d > %d)", content_length, buffer_size);
                err = ESP_ERR_NO_MEM;
            }
        } else {
            ESP_LOGE(TAG, "HTTP request failed with status %d", status_code);
            err = ESP_FAIL;
        }
    } else {
        ESP_LOGE(TAG, "HTTP request failed: %s", esp_err_to_name(err));
    }
    
    esp_http_client_cleanup(client);
    return err;
}

// Simple HTTPS GET and copy body into out buffer
esp_err_t http_get_json(const char* url, char* out_json, size_t out_size)
{
    if (!out_json || out_size == 0) return ESP_ERR_INVALID_ARG;
    out_json[0] = '\0';
    
    // Custom event handler to capture JSON data
    static char* json_buffer = NULL;
    static size_t json_buffer_size = 0;
    static size_t json_data_len = 0;
    
    json_buffer = out_json;
    json_buffer_size = out_size;
    json_data_len = 0;
    
    esp_err_t http_event_handler_json(esp_http_client_event_t *evt) {
        switch (evt->event_id) {
            case HTTP_EVENT_ON_DATA:
                // ON_DATA delivers de-chunked body bytes, so chunked responses are copied too
                if (json_buffer && json_data_len < json_buffer_size - 1) {
                    size_t copy_len = evt->data_len;
                    if (json_data_len + copy_len >= json_buffer_size) {
                        copy_len = json_buffer_size - json_data_len - 1;
                    }
                    memcpy(json_buffer + json_data_len, evt->data, copy_len);
                    json_data_len += copy_len;
                }
                break;
            case HTTP_EVENT_ON_FINISH:
                if (json_buffer) {
                    json_buffer[json_data_len] = '\0';
                }
                break;
            default:
                break;
        }
        return ESP_OK;
    }
    
    esp_http_client_config_t config = {
        .url = url,
        .crt_bundle_attach = esp_crt_bundle_attach,
        .event_handler = http_event_handler_json,
        .buffer_size = HTTP_CLIENT_MAX_HTTP_RECV_BUFFER,
        .buffer_size_tx = HTTP_CLIENT_MAX_HTTP_OUTPUT_BUFFER,
        .timeout_ms = 10000,
    };
    
    esp_http_client_handle_t client = esp_http_client_init(&config);
    if (client == NULL) {
        ESP_LOGE(TAG, "Failed to init client");
        return ESP_FAIL;
    }
    
    esp_err_t err = esp_http_client_perform(client);
    if (err == ESP_OK) {
        int status = esp_http_client_get_status_code(client);
        if (status == 200 && json_data_len > 0) {
            ESP_LOGI(TAG, "JSON received: %s", out_json);
            err = ESP_OK;
        } else {
            ESP_LOGE(TAG, "HTTP status %d, data_len %d", status, (int)json_data_len);
            err = ESP_FAIL;
        }
    } else {
        ESP_LOGE(TAG, "perform failed: %s", esp_err_to_name(err));
    }
    
    esp_http_client_cleanup(client);
    return err;
}

esp_err_t http_fetch_version_info(const char* url, version_info_t* out_info)
{
    if (!out_info) return ESP_ERR_INVALID_ARG;
    memset(out_info, 0, sizeof(*out_info));
    out_info->interval_sec = 30; // default fallback

    static char buf[2048];
    esp_err_t err = http_get_json(url, buf, sizeof(buf));
    if (err != ESP_OK) return err;

    cJSON* root = cJSON_Parse(buf);
    if (!root) {
        ESP_LOGE(TAG, "Failed to parse JSON");
        return ESP_FAIL;
    }

    cJSON* settings = cJSON_GetObjectItemCaseSensitive(root, "settings");
    if (!cJSON_IsObject(settings)) {
        ESP_LOGE(TAG, "settings missing in JSON");
        cJSON_Delete(root);
        return ESP_FAIL;
    }

    cJSON* ver_item = cJSON_GetObjectItemCaseSensitive(settings, "current_version");
    if (!cJSON_IsNumber(ver_item)) {
        ESP_LOGE(TAG, "current_version missing");
        cJSON_Delete(root);
        return ESP_FAIL;
    }
    out_info->version = ver_item->valueint;

    cJSON* interval_item = cJSON_GetObjectItemCaseSensitive(settings, "image_change_interval_sec");
    if (cJSON_IsNumber(interval_item) && interval_item->valueint > 0) {
        out_info->interval_sec = interval_item->valueint;
    }

    cJSON* images = cJSON_GetObjectItemCaseSensitive(root, "images");
    if (!cJSON_IsArray(images)) {
        ESP_LOGE(TAG, "images array missing");
        cJSON_Delete(root);
        return ESP_FAIL;
    }

    int count = 0;
    cJSON* img = NULL;
    cJSON_ArrayForEach(img, images) {
        if (!cJSON_IsObject(img)) continue;
        cJSON* url_item = cJSON_GetObjectItemCaseSensitive(img, "url");
        if (cJSON_IsString(url_item) && url_item->valuestring) {
            strncpy(out_info->image_urls[count], url_item->valuestring, sizeof(out_info->image_urls[0]) - 1);
            out_info->image_urls[count][sizeof(out_info->image_urls[0]) - 1] = '\0';
            count++;
            if (count >= (int)(sizeof(out_info->image_urls)/sizeof(out_info->image_urls[0]))) break;
        }
    }

    out_info->image_count = count;
    if (out_info->image_count > 0) {
        strncpy(out_info->url, out_info->image_urls[0], sizeof(out_info->url) - 1);
    } else {
        ESP_LOGE(TAG, "No image URLs found");
        cJSON_Delete(root);
        return ESP_FAIL;
    }

    ESP_LOGI(TAG, "version.json -> version=%d interval=%ds images=%d", 
             out_info->version, out_info->interval_sec, out_info->image_count);
    cJSON_Delete(root);
    return ESP_OK;
}

esp_err_t http_download_binary(const char* url, uint8_t* buffer, size_t max_len, int* out_len)
{
    if (!buffer || max_len == 0) return ESP_ERR_INVALID_ARG;
    if (out_len) *out_len = 0;
    
    // Custom event handler to capture binary data
    static uint8_t* binary_buffer = NULL;
    static size_t binary_buffer_size = 0;
    static size_t binary_data_len = 0;
    
    binary_buffer = buffer;
    binary_buffer_size = max_len;
    binary_data_len = 0;
    
    esp_err_t http_event_handler_binary(esp_http_client_event_t *evt) {
        switch (evt->event_id) {
            case HTTP_EVENT_ON_DATA:
                // ON_DATA delivers de-chunked body bytes, so chunked responses are copied too
                if (binary_buffer && binary_data_len < binary_buffer_size) {
                    size_t copy_len = evt->data_len;
                    if (binary_data_len + copy_len > binary_buffer_size) {
                        copy_len = binary_buffer_size - binary_data_len;
                    }
                    memcpy(binary_buffer + binary_data_len, evt->data, copy_len);
                    binary_data_len += copy_len;
                }
                break;
            default:
                break;
        }
        return ESP_OK;
    }
    
    esp_http_client_config_t config = {
        .url = url,
        .crt_bundle_attach = esp_crt_bundle_attach,
        .event_handler = http_event_handler_binary,
        .buffer_size = HTTP_CLIENT_BINARY_RECV_BUFFER,
        .timeout_ms = 20000,
    };
    
    esp_http_client_handle_t client = esp_http_client_init(&config);
    if (!client) return ESP_FAIL;
    
    esp_err_t err = esp_http_client_perform(client);
    if (err == ESP_OK) {
        int status = esp_http_client_get_status_code(client);
        int content_length = esp_http_client_get_content_length(client);
        ESP_LOGI(TAG, "Binary download - Status: %d, Content-Length: %d, Downloaded: %d", 
                 status, content_length, (int)binary_data_len);
        
        if (status == 200 && binary_data_len > 0) {
            if (out_len) *out_len = (int)binary_data_len;
            err = ESP_OK;
        } else if (content_length > (int)max_len) {
            ESP_LOGE(TAG, "Binary too large: %d > %u", content_length, (unsigned)max_len);
            err = ESP_ERR_NO_MEM;
        } else {
            ESP_LOGE(TAG, "Download failed - Status: %d, Downloaded: %d", status, (int)binary_data_len);
            err = ESP_FAIL;
        }
    } else {
        ESP_LOGE(TAG, "HTTP perform failed: %s", esp_err_to_name(err));
    }
    
    esp_http_client_cleanup(client);
    return err;
}

