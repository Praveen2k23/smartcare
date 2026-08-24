<?php

// Auto-load 
if (!defined('DB_HOST')) {
    require_once __DIR__ . '/db.php';   
}

// ESP32 shared secret 
define('ESP32_API_KEY', getenv('SC_ESP32_API_KEY') ?: 'smartcare_esp32');
