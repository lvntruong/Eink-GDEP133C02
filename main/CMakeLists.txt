idf_component_register(SRCS "GDEP133C02.c"
                            "usbcdc.c"                            
                            "main.c"
                            "wifi_manager.c"
                            "wifi_provisioning.c"
                            "comm.c"
                            "http_client.c"
                            "updater.c"
                         INCLUDE_DIRS "."
                         REQUIRES esp_tinyusb esp_wifi esp_event esp_netif lwip spiffs esp_http_server esp_http_client nvs_flash json
                         PRIV_REQUIRES nvs_flash
                         EMBED_TXTFILES howsmyssl_com_root_cert.pem
                         postman_root_cert.pem)

