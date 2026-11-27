#ifndef __HTTP_CLIENT_H__
#define __HTTP_CLIENT_H__

#include "esp_err.h"
#include "esp_http_client.h"

// HTTP client configuration
#define HTTP_CLIENT_MAX_HTTP_RECV_BUFFER 1024
#define HTTP_CLIENT_MAX_HTTP_OUTPUT_BUFFER 2048
// Image downloads: one full TLS record (16KB) per read
#define HTTP_CLIENT_BINARY_RECV_BUFFER 16384

// Function declarations
esp_err_t http_get_request(const char* url);
esp_err_t http_post_request(const char* url, const char* data);
esp_err_t http_download_image(const char* url, char* buffer, size_t buffer_size);
void http_client_init(void);

typedef struct {
    char url[256];
    int version;
    int interval_sec;
    int image_count;
    char image_urls[8][256];
} version_info_t;

// Fetch plain JSON content into out_json (null-terminated)
esp_err_t http_get_json(const char* url, char* out_json, size_t out_size);

// Parse version.json expected schema: { "url": "...", "version": N }
esp_err_t http_fetch_version_info(const char* url, version_info_t* out_info);

// Download binary into provided buffer; returns bytes written via out_len
esp_err_t http_download_binary(const char* url, uint8_t* buffer, size_t max_len, int* out_len);

#endif // __HTTP_CLIENT_H__
