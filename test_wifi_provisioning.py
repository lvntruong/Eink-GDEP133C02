#!/usr/bin/env python3
"""
Test script for WiFi Provisioning System
This script helps test the WiFi provisioning functionality
"""

import requests
import time
import sys

def test_ap_connection():
    """Test connection to ESP32 AP"""
    print("Testing AP connection...")
    try:
        # Try to connect to the AP
        response = requests.get("http://192.168.4.1", timeout=5)
        if response.status_code == 200:
            print("✓ Successfully connected to ESP32 AP")
            return True
        else:
            print(f"✗ HTTP error: {response.status_code}")
            return False
    except requests.exceptions.RequestException as e:
        print(f"✗ Connection failed: {e}")
        return False

def test_config_form():
    """Test the configuration form"""
    print("Testing configuration form...")
    try:
        response = requests.get("http://192.168.4.1", timeout=5)
        if response.status_code == 200:
            content = response.text
            if "WiFi SSID" in content and "WiFi Password" in content:
                print("✓ Configuration form loaded correctly")
                return True
            else:
                print("✗ Configuration form missing required fields")
                return False
        else:
            print(f"✗ HTTP error: {response.status_code}")
            return False
    except requests.exceptions.RequestException as e:
        print(f"✗ Request failed: {e}")
        return False

def test_wifi_config(ssid, password):
    """Test WiFi configuration submission"""
    print(f"Testing WiFi configuration with SSID: {ssid}")
    try:
        data = {
            'ssid': ssid,
            'password': password
        }
        response = requests.post("http://192.168.4.1/save", data=data, timeout=10)
        if response.status_code == 200:
            content = response.text
            if "Configuration Saved" in content or "Success" in content:
                print("✓ WiFi configuration submitted successfully")
                return True
            else:
                print("✗ Configuration submission failed")
                print(f"Response: {content[:200]}...")
                return False
        else:
            print(f"✗ HTTP error: {response.status_code}")
            return False
    except requests.exceptions.RequestException as e:
        print(f"✗ Request failed: {e}")
        return False

def test_status_page():
    """Test the status page"""
    print("Testing status page...")
    try:
        response = requests.get("http://192.168.4.1/status", timeout=5)
        if response.status_code == 200:
            content = response.text
            if "ESP32 WiFi Status" in content and "status-card" in content:
                print("✓ Status page loaded correctly")
                return True
            else:
                print("✗ Status page missing required elements")
                return False
        else:
            print(f"✗ HTTP error: {response.status_code}")
            return False
    except requests.exceptions.RequestException as e:
        print(f"✗ Request failed: {e}")
        return False

def main():
    print("ESP32 WiFi Provisioning Test Script")
    print("=" * 40)
    
    # Test 1: AP Connection
    if not test_ap_connection():
        print("\n❌ AP connection test failed!")
        print("Make sure:")
        print("1. ESP32 is running and in AP mode")
        print("2. You are connected to 'ESP32_Config' network")
        print("3. No firewall is blocking the connection")
        return 1
    
    # Test 2: Configuration Form
    if not test_config_form():
        print("\n❌ Configuration form test failed!")
        return 1
    
    # Test 3: Status Page
    if not test_status_page():
        print("\n❌ Status page test failed!")
        return 1
    
    # Test 4: WiFi Configuration (optional)
    if len(sys.argv) >= 3:
        ssid = sys.argv[1]
        password = sys.argv[2]
        print(f"\nTesting WiFi configuration...")
        if test_wifi_config(ssid, password):
            print("✓ WiFi configuration test passed!")
            print("The ESP32 should now attempt to connect to your WiFi network.")
            print("Check the status page at http://192.168.4.1/status to see connection progress.")
        else:
            print("❌ WiFi configuration test failed!")
            return 1
    else:
        print("\n⚠️  Skipping WiFi configuration test")
        print("To test WiFi configuration, run:")
        print(f"python3 {sys.argv[0]} <SSID> <PASSWORD>")
    
    print("\n✅ All tests passed!")
    return 0

if __name__ == "__main__":
    sys.exit(main())
