<?php

// local development 
$_envFile = dirname(__DIR__) . '/.env';
if (is_readable($_envFile)) {
    foreach (file($_envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $_line) {
        $_line = trim($_line);
        if ($_line === '' || $_line[0] === '#') continue;
        if (strpos($_line, '=') === false) continue;
        [$_k, $_v] = explode('=', $_line, 2);
        $_k = trim($_k); $_v = trim($_v);
        if (!isset($_ENV[$_k]) && !getenv($_k)) {
            putenv("$_k=$_v");
            $_ENV[$_k] = $_v;
        }
    }
}

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'Production_SmartCare');

// DB connection 
function getDB(): mysqli {
    static $conn = null;
    if ($conn !== null) return $conn;

    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

    if ($conn->connect_error) {
        http_response_code(500);
        die(json_encode([
            'status'  => 'error',
            'message' => 'DB connection failed: ' . $conn->connect_error,
        ]));
    }

    $conn->set_charset('utf8mb4');
    return $conn;
}