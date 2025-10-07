#ifndef __HTTP_CLIENT_H__
#define __HTTP_CLIENT_H__

#include "esp_err.h"
#include "esp_http_client.h"

// HTTP client configuration
#define HTTP_CLIENT_MAX_HTTP_RECV_BUFFER 1024
#define HTTP_CLIENT_MAX_HTTP_OUTPUT_BUFFER 2048

// Function declarations
esp_err_t http_get_request(const char* url);
esp_err_t http_post_request(const char* url, const char* data);
esp_err_t http_download_image(const char* url, char* buffer, size_t buffer_size);
void http_client_init(void);

#endif // __HTTP_CLIENT_H__
