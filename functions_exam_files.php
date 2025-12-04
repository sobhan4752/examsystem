<?php
// ============================================================
// فایل: functions_exam_files.php
// توابع کمکی سیستم فایل آزمون
// ============================================================

if (!function_exists('get_file_icon')) {
    /**
     * دریافت آیکون مناسب برای نوع فایل
     */
    function get_file_icon($file_type) {
        $icons = [
            'pdf' => 'file-earmark-pdf',
            'doc' => 'file-earmark-word',
            'docx' => 'file-earmark-word',
            'txt' => 'file-earmark-text',
            'zip' => 'file-earmark-zip',
            'rar' => 'file-earmark-zip',
            'pptx' => 'file-earmark-ppt',
            'xlsx' => 'file-earmark-excel',
        ];
        
        return $icons[strtolower($file_type)] ?? 'file-earmark';
    }
}

if (!function_exists('format_duration')) {
    /**
     * فرمت کردن مدت زمان به فارسی
     */
    function format_duration($seconds) {
        if ($seconds < 60) {
            return $seconds . ' ثانیه';
        } elseif ($seconds < 3600) {
            $minutes = floor($seconds / 60);
            $seconds = $seconds % 60;
            return $minutes . ' دقیقه و ' . $seconds . ' ثانیه';
        } elseif ($seconds < 86400) {
            $hours = floor($seconds / 3600);
            $minutes = floor(($seconds % 3600) / 60);
            return $hours . ' ساعت و ' . $minutes . ' دقیقه';
        } else {
            $days = floor($seconds / 86400);
            $hours = floor(($seconds % 86400) / 3600);
            return $days . ' روز و ' . $hours . ' ساعت';
        }
    }
}

if (!function_exists('get_file_status')) {
    /**
     * دریافت وضعیت فایل
     */
    function get_file_status($file) {
        $now = new DateTime();
        $schedule = $file['download_schedule'] ? new DateTime($file['download_schedule']) : null;
        $end_date = $file['download_end_date'] ? new DateTime($file['download_end_date']) : null;
        
        if (!$file['is_active']) {
            return ['class' => 'secondary', 'text' => 'غیرفعال'];
        }
        
        if ($schedule && $now < $schedule) {
            return ['class' => 'warning', 'text' => 'در انتظار'];
        }
        
        if ($end_date && $now > $end_date) {
            return ['class' => 'danger', 'text' => 'منقضی شده'];
        }
        
        return ['class' => 'success', 'text' => 'فعال'];
    }
}

if (!function_exists('get_download_stats')) {
    /**
     * دریافت آمار دانلود
     */
    function get_download_stats() {
        $conn = get_db_connection();
        
        $stats = $conn->query("
            SELECT 
                COUNT(*) as total_files,
                SUM(download_count) as total_downloads,
                AVG(download_count) as avg_downloads,
                MAX(download_count) as max_downloads
            FROM exam_files
        ")->fetch_assoc();
        
        $conn->close();
        
        return $stats;
    }
}

if (!function_exists('cleanup_old_files')) {
    /**
     * پاکسازی فایل‌های قدیمی
     */
    function cleanup_old_files($days_old = 30) {
        $conn = get_db_connection();
        $cutoff_date = date('Y-m-d H:i:s', strtotime("-$days_old days"));
        
        // دریافت فایل‌های قدیمی
        $stmt = $conn->prepare("
            SELECT id, file_path 
            FROM exam_files 
            WHERE created_at < ? 
            AND status = 'expired'
        ");
        $stmt->bind_param("s", $cutoff_date);
        $stmt->execute();
        $result = $stmt->get_result();
        $stmt->close();
        
        $deleted_count = 0;
        while ($file = $result->fetch_assoc()) {
            // حذف فایل فیزیکی
            if (file_exists($file['file_path'])) {
                @unlink($file['file_path']);
            }
            
            // حذف از دیتابیس
            $stmt = $conn->prepare("DELETE FROM exam_files WHERE id = ?");
            $stmt->bind_param("i", $file['id']);
            $stmt->execute();
            $stmt->close();
            
            $deleted_count++;
        }
        
        $conn->close();
        
        return $deleted_count;
    }
}