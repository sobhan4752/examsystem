<?php
// File: db_connect.php

// بررسی اگر توابع قبلاً تعریف نشده باشند
if (!function_exists('get_db_connection')) {
    function get_db_connection() {
        $servername = "localhost";
        $username = "xsmdyryt_fa3";
        $password = "F]T[TJyWpWqdeXES";
        $dbname = "xsmdyryt_fa6";

        $conn = new mysqli($servername, $username, $password, $dbname);
        if ($conn->connect_error) {
            die("Connection failed: " . $conn->connect_error);
        }
        $conn->set_charset("utf8mb4");
        return $conn;
    }
}

if (!function_exists('gregorian_to_jalali')) {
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
}

if (!function_exists('jalali_to_gregorian')) {
    function jalali_to_gregorian($jy, $jm, $jd) {
    // اطمینان از نوع integer
    $jy = (int)$jy;
    $jm = (int)$jm;
    $jd = (int)$jd;
    
    // بررسی مقادیر معتبر
    if ($jy < 0 || $jm < 1 || $jm > 12 || $jd < 1 || $jd > 31) {
        return false;
    }
    
    $gy = ($jy <= 979) ? 621 : 1600;
    $jy -= ($jy <= 979) ? 0 : 979;
    
    // 🔥 استفاده از intval برای جلوگیری از خطای precision
    $days = (365 * $jy) + (intval($jy / 33) * 8) + (intval(($jy % 33) + 3) / 4) + 78 + $jd;
    $days += ($jm < 7) ? ($jm - 1) * 31 : (($jm - 7) * 30) + 186;
    
    $gy += 400 * intval($days / 146097);
    $days %= 146097;
    
    if ($days > 36524) {
        $gy += 100 * intval(--$days / 36524);
        $days %= 36524;
        if ($days >= 365) $days++;
    }
    
    $gy += 4 * intval($days / 1461);
    $days %= 1461;
    $gy += intval(($days - 1) / 365);
    
    if ($days > 365) $days = ($days - 1) % 365;
    $gd = $days + 1;
    
    $sal_a = [0, 31, (($gy % 4 == 0 && $gy % 100 != 0) || ($gy % 400 == 0)) ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    
    for ($gm = 0; $gm < 13; $gm++) {
        $v = $sal_a[$gm];
        if ($gd <= $v) break;
        $gd -= $v;
    }
    
    return [$gy, $gm, $gd];
}
}

if (!function_exists('get_jalali_date')) {
    function get_jalali_date() {
        $now = getdate();
        $jalali = gregorian_to_jalali($now['year'], $now['mon'], $now['mday']);
        return sprintf("%04d/%02d/%02d", $jalali[0], $jalali[1], $jalali[2]);
    }
}

if (!function_exists('log_activity')) {
    function log_activity($user_id, $action, $details = '') {
        $conn = get_db_connection();
        $ip = $_SERVER['REMOTE_ADDR'];
        $stmt = $conn->prepare("INSERT INTO logs (user_id, action, details, ip) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("isss", $user_id, $action, $details, $ip);
        $stmt->execute();
        $stmt->close();
        $conn->close();
    }
}

if (!function_exists('generate_csrf_token')) {
    function generate_csrf_token() {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('validate_csrf_token')) {
    function validate_csrf_token($token) {
        return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }
}

if (!function_exists('calculate_traz_with_coefficient')) {
    function calculate_traz_with_coefficient($percent, $coefficient) {
        $base_traz = $percent * 100;
        $weighted_traz = $base_traz * $coefficient;
        return max(0, min(10000, $weighted_traz));
    }
}

if (!function_exists('calculate_overall_traz')) {
    function calculate_overall_traz($scores) {
        if (empty($scores)) return 0;
        
        $total_weighted_traz = 0;
        $total_coefficient = 0;
        
        foreach ($scores as $score) {
            $total_weighted_traz += $score['traz'];
            $total_coefficient += $score['coefficient'];
        }
        
        return $total_coefficient > 0 ? round($total_weighted_traz / $total_coefficient, 0) : 0;
    }
}

// توابع سیستم پیام‌رسانی
if (!function_exists('send_message')) {
    function send_message($sender_id, $receiver_id, $subject, $message) {
        $conn = get_db_connection();
        $stmt = $conn->prepare("INSERT INTO messages (sender_id, receiver_id, subject, message) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("iiss", $sender_id, $receiver_id, $subject, $message);
        $result = $stmt->execute();
        $stmt->close();
        $conn->close();
        return $result;
    }
}

if (!function_exists('get_user_messages')) {
    function get_user_messages($user_id, $limit = 50) {
        $conn = get_db_connection();
        $stmt = $conn->prepare("
            SELECT m.*, 
                   u_sender.name as sender_name,
                   u_receiver.name as receiver_name
            FROM messages m
            LEFT JOIN users u_sender ON m.sender_id = u_sender.id
            LEFT JOIN users u_receiver ON m.receiver_id = u_receiver.id
            WHERE m.sender_id = ? OR m.receiver_id = ?
            ORDER BY m.created_at DESC
            LIMIT ?
        ");
        $stmt->bind_param("iii", $user_id, $user_id, $limit);
        $stmt->execute();
        $result = $stmt->get_result();
        $messages = [];
        while ($row = $result->fetch_assoc()) {
            $messages[] = $row;
        }
        $stmt->close();
        $conn->close();
        return $messages;
    }
}

if (!function_exists('mark_message_as_read')) {
    function mark_message_as_read($message_id) {
        $conn = get_db_connection();
        $stmt = $conn->prepare("UPDATE messages SET is_read = TRUE WHERE id = ?");
        $stmt->bind_param("i", $message_id);
        $result = $stmt->execute();
        $stmt->close();
        $conn->close();
        return $result;
    }
}

if (!function_exists('count_unread_messages')) {
    function count_unread_messages($user_id) {
        $conn = get_db_connection();
        $stmt = $conn->prepare("SELECT COUNT(*) as unread_count FROM messages WHERE receiver_id = ? AND is_read = FALSE");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $count = $result->fetch_assoc()['unread_count'];
        $stmt->close();
        $conn->close();
        return $count;
    }
}

// توابع سیستم تکالیف
if (!function_exists('get_student_homeworks')) {
    function get_student_homeworks($student_id) {
        $conn = get_db_connection();
        $stmt = $conn->prepare("
            SELECT h.*, u.name as teacher_name
            FROM homeworks h 
            JOIN users u ON h.created_by = u.id 
            WHERE h.student_id = ? 
            ORDER BY h.deadline ASC
        ");
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $homeworks = [];
        while ($row = $result->fetch_assoc()) {
            $homeworks[] = $row;
        }
        $stmt->close();
        $conn->close();
        return $homeworks;
    }
}

if (!function_exists('get_teacher_homeworks')) {
    function get_teacher_homeworks($teacher_id) {
        $conn = get_db_connection();
        $stmt = $conn->prepare("
            SELECT h.*, u.name as student_name, u.code as student_code
            FROM homeworks h 
            JOIN users u ON h.student_id = u.id 
            WHERE h.created_by = ? 
            ORDER BY h.created_at DESC
        ");
        $stmt->bind_param("i", $teacher_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $homeworks = [];
        while ($row = $result->fetch_assoc()) {
            $homeworks[] = $row;
        }
        $stmt->close();
        $conn->close();
        return $homeworks;
    }
}





if (!function_exists('update_homework_progress')) {
    function update_homework_progress($homework_id, $student_id, $progress) {
        $conn = get_db_connection();
        
        // دریافت پیشرفت‌های موجود
        $stmt = $conn->prepare("SELECT progress_updates FROM homeworks WHERE id = ? AND student_id = ?");
        $stmt->bind_param("ii", $homework_id, $student_id);
        $stmt->execute();
        $stmt->bind_result($existing_progress);
        $stmt->fetch();
        $stmt->close();
        
        // آماده‌سازی داده‌های پیشرفت
        $progress_data = [];
        if (!empty($existing_progress)) {
            $progress_data = json_decode($existing_progress, true);
        }
        
        // اضافه کردن پیشرفت جدید
        $progress_data[] = [
            'timestamp' => date('Y-m-d H:i:s'),
            'progress' => $progress
        ];
        
        $progress_json = json_encode($progress_data, JSON_UNESCAPED_UNICODE);
        
        $update_stmt = $conn->prepare("UPDATE homeworks SET progress_updates = ? WHERE id = ? AND student_id = ?");
        $update_stmt->bind_param("sii", $progress_json, $homework_id, $student_id);
        $result = $update_stmt->execute();
        $update_stmt->close();
        $conn->close();
        
        return $result;
    }
}

if (!function_exists('can_edit_homework')) {
    function can_edit_homework($homework_id, $student_id) {
        $conn = get_db_connection();
        $stmt = $conn->prepare("SELECT edit_requested, progress_updates FROM homeworks WHERE id = ? AND student_id = ?");
        $stmt->bind_param("ii", $homework_id, $student_id);
        $stmt->execute();
        $stmt->bind_result($edit_requested, $progress_updates);
        $stmt->fetch();
        $stmt->close();
        $conn->close();
        
        return $edit_requested || empty($progress_updates);
    }
}

if (!function_exists('request_homework_edit')) {
    function request_homework_edit($homework_id, $student_id) {
        $conn = get_db_connection();
        $stmt = $conn->prepare("UPDATE homeworks SET edit_requested = 1 WHERE id = ? AND student_id = ?");
        $stmt->bind_param("ii", $homework_id, $student_id);
        $result = $stmt->execute();
        $stmt->close();
        $conn->close();
        return $result;
    }
}

// توابع تحلیل پیشرفت
if (!function_exists('analyze_progress_trend')) {
    function analyze_progress_trend($percentages) {
        $valid_percentages = array_filter($percentages, function($p) { return !is_null($p); });
        
        if (count($valid_percentages) < 2) {
            return ['type' => 'not_enough_data', 'message' => 'داده کافی برای تحلیل موجود نیست'];
        }
        
        $changes = [];
        $prev = null;
        foreach ($percentages as $p) {
            if (!is_null($p)) {
                if (!is_null($prev)) {
                    $changes[] = $p - $prev;
                }
                $prev = $p;
            }
        }
        
        $total_change = end($valid_percentages) - reset($valid_percentages);
        
        if ($total_change > 5) {
            return [
                'type' => 'improving',
                'message' => '🎉 پیشرفت عالی دارید! روند صعودی ادامه دار باشد.',
                'change' => $total_change
            ];
        } elseif ($total_change > 2) {
            return [
                'type' => 'slightly_improving', 
                'message' => '📈 خوبه! کمی پیشرفت داشتید.',
                'change' => $total_change
            ];
        } elseif ($total_change >= -2) {
            return [
                'type' => 'stable',
                'message' => '⚖️ وضعیت پایدار است. نیاز به تلاش بیشتر.',
                'change' => $total_change
            ];
        } elseif ($total_change >= -5) {
            return [
                'type' => 'slightly_declining',
                'message' => '📉 کمی افت داشتید. نیاز به بررسی دارد.',
                'change' => $total_change
            ];
        } else {
            return [
                'type' => 'declining',
                'message' => '⚠️ افت محسوس! نیاز به تمرین و پیگیری فوری.',
                'change' => $total_change
            ];
        }
    }
}
// در انتهای فایل db_connect.php اضافه کنید:

// ============================================================
// توابع سیستم فایل آزمون
// ============================================================

if (!function_exists('format_file_size')) {
    function format_file_size($bytes) {
        if ($bytes == 0) return "0 بایت";
        
        $k = 1024;
        $sizes = ["بایت", "کیلوبایت", "مگابایت", "گیگابایت"];
        $i = floor(log($bytes) / log($k));
        
        return number_format($bytes / pow($k, $i), 2) . " " . $sizes[$i];
    }
}


if (!function_exists('validate_exam_file')) {
    function validate_exam_file($file_path) {
        if (!file_exists($file_path)) {
            return false;
        }
        
        $allowed_mimes = [
            'application/pdf',
            'application/zip',
            'application/x-rar-compressed',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'text/plain',
            'application/vnd.ms-powerpoint',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        ];
        
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime_type = finfo_file($finfo, $file_path);
        finfo_close($finfo);
        
        return in_array($mime_type, $allowed_mimes);
    }
}
/**
 * تبدیل تاریخ میلادی به رشته تاریخ شمسی
 */
if (!function_exists('gregorian_to_jalali_string')) {
    function gregorian_to_jalali_string($gregorian_date, $format = 'Y/m/d H:i:s') {
        if (empty($gregorian_date) || $gregorian_date == '0000-00-00 00:00:00') {
            return '';
        }
        
        $timestamp = strtotime($gregorian_date);
        if ($timestamp === false) {
            return '';
        }
        
        $g_year = date('Y', $timestamp);
        $g_month = date('m', $timestamp);
        $g_day = date('d', $timestamp);
        $g_hour = date('H', $timestamp);
        $g_minute = date('i', $timestamp);
        $g_second = date('s', $timestamp);
        
        // تبدیل به شمسی
        $j_date = gregorian_to_jalali($g_year, $g_month, $g_day);
        
        if (!$j_date) {
            return '';
        }
        
        list($j_year, $j_month, $j_day) = $j_date;
        
        // ایجاد رشته بر اساس فرمت مورد نظر
        $result = str_replace(
            ['Y', 'm', 'd', 'H', 'i', 's'],
            [
                sprintf('%04d', $j_year),
                sprintf('%02d', $j_month),
                sprintf('%02d', $j_day),
                $g_hour,
                $g_minute,
                $g_second
            ],
            $format
        );
        
        return $result;
    }
}

/**
 * تبدیل اعداد انگلیسی به فارسی
 */
if (!function_exists('english_to_persian')) {
    function english_to_persian($string) {
        $english = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        return str_replace($english, $persian, $string);
    }
}

/**
 * تبدیل اعداد فارسی به انگلیسی
 */
if (!function_exists('persian_to_english')) {
    function persian_to_english($string) {
        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $english = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        return str_replace($persian, $english, $string);
    }
}
?>