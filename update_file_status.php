<?php
// ============================================================
// فایل: update_file_status.php
// بروزرسانی خودکار وضعیت فایل‌ها
// ============================================================

session_start();
require_once 'db_connect.php';

// فقط از طریق AJAX قابل دسترسی
if (empty($_SERVER['HTTP_X_REQUESTED_WITH']) || 
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) != 'xmlhttprequest') {
    header('HTTP/1.0 403 Forbidden');
    exit();
}

$conn = get_db_connection();
$now = date('Y-m-d H:i:s');
$updated = false;

// فایل‌های در انتظاری که زمانشان رسیده
$stmt = $conn->prepare("
    UPDATE exam_files 
    SET status = 'active',
        updated_at = NOW()
    WHERE status = 'pending' 
    AND download_schedule IS NOT NULL 
    AND download_schedule <= ?
");
$stmt->bind_param("s", $now);
$stmt->execute();
$updated = $updated || ($stmt->affected_rows > 0);
$stmt->close();

// فایل‌های فعالی که زمانشان گذشته
$stmt = $conn->prepare("
    UPDATE exam_files 
    SET status = 'expired',
        updated_at = NOW()
    WHERE status = 'active'
    AND download_end_date IS NOT NULL 
    AND download_end_date < ?
");
$stmt->bind_param("s", $now);
$stmt->execute();
$updated = $updated || ($stmt->affected_rows > 0);
$stmt->close();

$conn->close();

echo json_encode(['updated' => $updated]);