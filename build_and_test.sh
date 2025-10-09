#!/bin/bash

# Build and Test Script for WiFi Provisioning System
# This script builds the project and provides testing instructions

echo "ESP32 WiFi Provisioning Build and Test Script"
echo "=============================================="

# Check if we're in the right directory
if [ ! -f "CMakeLists.txt" ]; then
    echo "❌ Error: Not in project root directory"
    echo "Please run this script from the project root directory"
    exit 1
fi

# Check if ESP-IDF is sourced
if [ -z "$IDF_PATH" ]; then
    echo "⚠️  Warning: ESP-IDF environment not detected"
    echo "Please run: source \$HOME/esp/esp-idf/export.sh"
    echo "Or set IDF_PATH environment variable"
    echo ""
    echo "Continuing anyway..."
fi

echo "🔨 Building project..."
echo ""

# Clean and build
echo "Cleaning previous build..."
idf.py fullclean

echo "Configuring project..."
idf.py reconfigure

echo "Building project..."
if idf.py build; then
    echo ""
    echo "✅ Build successful!"
    echo ""
    echo "📋 Next steps:"
    echo "1. Flash the firmware:"
    echo "   idf.py flash monitor"
    echo ""
    echo "2. Test WiFi Provisioning:"
    echo "   a) Wait for ESP32 to start AP mode"
    echo "   b) Connect to WiFi network 'ESP32_Config'"
    echo "   c) Open browser and go to http://192.168.4.1"
    echo "   d) Enter your WiFi credentials"
    echo "   e) Click 'Connect to WiFi'"
    echo ""
    echo "3. Test with Python script (optional):"
    echo "   python3 test_wifi_provisioning.py [SSID] [PASSWORD]"
    echo ""
    echo "4. Reset WiFi credentials:"
    echo "   - Hold BOOT button for 5 seconds"
    echo "   - ESP32 will restart and return to AP mode"
    echo ""
    echo "📖 For detailed instructions, see WIFI_PROVISIONING_README.md"
    
else
    echo ""
    echo "❌ Build failed!"
    echo "Please check the error messages above"
    echo ""
    echo "Common issues:"
    echo "- ESP-IDF not properly installed or sourced"
    echo "- Missing dependencies"
    echo "- Configuration errors"
    echo ""
    echo "Try running:"
    echo "  idf.py clean"
    echo "  idf.py reconfigure"
    echo "  idf.py build"
    exit 1
fi
