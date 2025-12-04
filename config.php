<?php
// اطلاعات دیتابیس
define('DB_HOST', 'localhost');
define('DB_USERNAME', 'xsmdyryt_fa3');
define('DB_PASSWORD', 'F]T[TJyWpWqdeXES');
define('DB_NAME', 'xsmdyryt_fa6');
define('DB_CHARSET', 'utf8mb4');

// تنظیمات سیستم
define('SITE_NAME', 'سیستم آزمون دبیرستان فرهنگ جیرفت');
define('SITE_URL', 'https://schfarhang.ir/fa3');
define('VERSION', '2.0.0');
define('INSTALLED', true);

// توابع پایه
function get_db_connection() {
    $conn = new mysqli(DB_HOST, DB_USERNAME, DB_PASSWORD, DB_NAME);
    if ($conn->connect_error) {
        die('Connection failed: ' . $conn->connect_error);
    }
    $conn->set_charset(DB_CHARSET);
    return $conn;
}

function generate_csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validate_csrf_token($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function log_activity($user_id, $action, $details = '') {
    $conn = get_db_connection();
    $ip = $_SERVER['REMOTE_ADDR'];
    $stmt = $conn->prepare("INSERT INTO logs (user_id, action, details, ip) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("isss", $user_id, $action, $details, $ip);
    $stmt->execute();
    $stmt->close();
    $conn->close();
}

function calculate_traz_with_coefficient($percent, $coefficient) {
    $base_traz = $percent * 100;
    $weighted_traz = $base_traz * $coefficient;
    return max(0, min(10000, $weighted_traz));
}

// توابع تاریخ شمسی
function gregorian_to_jalali($gy, $gm, $gd) {
    $g_d_m = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    $jy = ($gy <= 1600) ? 0 : 979;
    $gy -= ($gy <= 1600) ? 621 : 1600;
    $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
    $days = (365 * $gy) + ((int)(($gy2 + 3) / 4)) - ((int)(($gy2 + 99) / 100)) + ((int)(($gy2 + 399) / 400)) - 80 + $gd + (($gm != 0) ? $g_d_m[$gm - 1] : 0);
    $jy += 33 * ((int)($days / 12053));
    $days %= 12053;
    $jy += 4 * ((int)($days / 1461));
    $days %= 1461;
    $jy += (int)(($days - 1) / 365);
    if ($days > 365) $days = ($days - 1) % 365;
    $jm = ($days < 186) ? 1 + (int)($days / 31) : 7 + (int)(($days - 186) / 30);
    $jd = 1 + (($days < 186) ? ($days % 31) : (($days - 186) % 30));
    return [$jy, $jm, $jd];
}

function get_jalali_date() {
    $now = getdate();
    $jalali = gregorian_to_jalali($now['year'], $now['mon'], $now['mday']);
    return sprintf("%04d/%02d/%02d", $jalali[0], $jalali[1], $jalali[2]);
}

session_start();
?>