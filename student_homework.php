<?php
// File: student_homework.php - نسخه نهایی با نمایش تمام پیشرفت‌ها
ob_start();
session_start();
require 'db_connect.php';

if (!isset($_SESSION['student_id'])) {
    header("Location: student_login.php");
    exit;
}

$student_id = $_SESSION['student_id'];
$student_name = $_SESSION['student_name'] ?? 'دانش‌آموز';
$success_message = '';
$error_message = '';
$warning_message = '';

// ============================================================================
// بخش 1: پردازش درخواست‌ها
// ============================================================================

// ثبت پیشرفت
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_progress'])) {
    $homework_id = intval($_POST['homework_id']);
    $progress = filter_input(INPUT_POST, 'progress', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    
    if (empty($progress) || strlen(trim($progress)) < 10) {
        $error_message = 'لطفاً حداقل 10 کاراکتر برای پیشرفت خود وارد کنید.';
    } else {
        $conn = get_db_connection();
        $check_stmt = $conn->prepare("
            SELECT h.id, h.deadline, h.grade, h.status
            FROM homeworks h 
            WHERE h.id = ? AND h.student_id = ?
        ");
        $check_stmt->bind_param("ii", $homework_id, $student_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows === 0) {
            $error_message = 'تکلیف مورد نظر یافت نشد.';
        } else {
            $homework_data = $check_result->fetch_assoc();
            
            if ($homework_data['status'] !== 'active') {
                $error_message = 'این تکلیف غیرفعال است.';
            } elseif (strtotime($homework_data['deadline']) < time()) {
                $error_message = 'مهلت تحویل این تکلیف به پایان رسیده است.';
            } elseif (!is_null($homework_data['grade'])) {
                $error_message = 'این تکلیف قبلاً تصحیح شده و نمی‌توانید پیشرفت جدیدی ثبت کنید.';
            } else {
                // استفاده از تابع موجود در db_connect.php
                if (function_exists('update_homework_progress')) {
                    $result = update_homework_progress($homework_id, $student_id, trim($progress));
                    
                    if ($result) {
                        if (function_exists('log_activity')) {
                            log_activity($student_id, "ثبت پیشرفت تکلیف", "کد تکلیف: $homework_id");
                        }
                        $success_message = '✅ پیشرفت شما با موفقیت ثبت شد.';
                    } else {
                        $error_message = 'خطا در ثبت پیشرفت. لطفاً مجدداً تلاش کنید.';
                    }
                } else {
                    // دریافت پیشرفت‌های موجود
                    $get_stmt = $conn->prepare("SELECT progress_updates FROM homeworks WHERE id = ?");
                    $get_stmt->bind_param("i", $homework_id);
                    $get_stmt->execute();
                    $get_stmt->bind_result($existing_progress);
                    $get_stmt->fetch();
                    $get_stmt->close();
                    
                    // آماده‌سازی داده‌ها
                    $progress_data = [];
                    if (!empty($existing_progress)) {
                        $progress_data = json_decode($existing_progress, true);
                        if (!is_array($progress_data)) {
                            $progress_data = [];
                        }
                    }
                    
                    // اضافه کردن پیشرفت جدید
                    $progress_data[] = [
                        'timestamp' => date('Y-m-d H:i:s'),
                        'progress' => trim($progress)
                    ];
                    
                    $progress_json = json_encode($progress_data, JSON_UNESCAPED_UNICODE);
                    
                    $update_stmt = $conn->prepare("UPDATE homeworks SET progress_updates = ? WHERE id = ?");
                    $update_stmt->bind_param("si", $progress_json, $homework_id);
                    
                    if ($update_stmt->execute()) {
                        if (function_exists('log_activity')) {
                            log_activity($student_id, "ثبت پیشرفت تکلیف", "کد تکلیف: $homework_id");
                        }
                        $success_message = '✅ پیشرفت شما با موفقیت ثبت شد.';
                    } else {
                        $error_message = 'خطا در ثبت پیشرفت. لطفاً مجدداً تلاش کنید.';
                    }
                    $update_stmt->close();
                }
            }
        }
        
        $check_stmt->close();
        $conn->close();
    }
}

// ============================================================================
// بخش 2: دریافت داده‌ها
// ============================================================================

// دریافت تکالیف با فیلترها
$filter_status = isset($_GET['status']) ? $_GET['status'] : 'all';
$filter_query = "";

switch ($filter_status) {
    case 'active':
        $filter_query = "AND h.deadline > NOW() AND h.grade IS NULL AND h.status = 'active'";
        break;
    case 'pending':
        $filter_query = "AND h.deadline < NOW() AND h.grade IS NULL AND h.status = 'active'";
        break;
    case 'graded':
        $filter_query = "AND h.grade IS NOT NULL AND h.status = 'active'";
        break;
    case 'inactive':
        $filter_query = "AND h.status = 'inactive'";
        break;
    default:
        $filter_query = "AND h.status = 'active'";
}

$conn = get_db_connection();

// دریافت تکالیف
$homeworks_query = "
    SELECT 
        h.*,
        u.name as teacher_name,
        TIMESTAMPDIFF(HOUR, NOW(), h.deadline) as hours_remaining,
        CASE 
            WHEN h.deadline < NOW() THEN 'expired'
            WHEN h.grade IS NOT NULL THEN 'graded'
            WHEN TIMESTAMPDIFF(HOUR, NOW(), h.deadline) <= 24 THEN 'urgent'
            ELSE 'active'
        END as status_label
    FROM homeworks h
    LEFT JOIN users u ON h.created_by = u.id
    WHERE h.student_id = ? $filter_query
    ORDER BY 
        CASE 
            WHEN status_label = 'urgent' THEN 1
            WHEN status_label = 'active' THEN 2
            WHEN status_label = 'expired' THEN 3
            WHEN status_label = 'graded' THEN 4
            ELSE 5
        END,
        h.deadline ASC
";

$homeworks_stmt = $conn->prepare($homeworks_query);
$homeworks_stmt->bind_param("i", $student_id);
$homeworks_stmt->execute();
$homeworks_result = $homeworks_stmt->get_result();

// پردازش تکالیف
$homeworks_data = [];
$stats = [
    'total' => 0,
    'active' => 0,
    'pending' => 0,
    'graded' => 0,
    'urgent' => 0,
    'with_progress' => 0
];

// تابع تبدیل تاریخ و زمان به جلالی
function convert_datetime_to_jalali($datetime, $show_time = true) {
    if (empty($datetime) || $datetime == '0000-00-00 00:00:00') return '';
    
    $date = new DateTime($datetime);
    $year = (int)$date->format('Y');
    $month = (int)$date->format('m');
    $day = (int)$date->format('d');
    $hour = $date->format('H');
    $minute = $date->format('i');
    
    if (function_exists('gregorian_to_jalali')) {
        $jalali = gregorian_to_jalali($year, $month, $day);
        
        if ($show_time) {
            return sprintf("%04d/%02d/%02d %s:%s", $jalali[0], $jalali[1], $jalali[2], $hour, $minute);
        } else {
            return sprintf("%04d/%02d/%02d", $jalali[0], $jalali[1], $jalali[2]);
        }
    } else {
        if ($show_time) {
            return $date->format('Y/m/d H:i');
        } else {
            return $date->format('Y/m/d');
        }
    }
}

// تابع نمایش تعداد کاراکتر محدود
function limit_text($text, $limit = 100) {
    if (mb_strlen($text) > $limit) {
        return mb_substr($text, 0, $limit) . '...';
    }
    return $text;
}

while ($hw = $homeworks_result->fetch_assoc()) {
    // پردازش پیشرفت‌ها
    $progress_updates = [];
    $progress_count = 0;
    $last_progress = null;
    
    if (!empty($hw['progress_updates'])) {
        $progress_updates = json_decode($hw['progress_updates'], true);
        if (is_array($progress_updates)) {
            $progress_count = count($progress_updates);
            if ($progress_count > 0) {
                $last_progress = end($progress_updates);
                $stats['with_progress']++;
                
                // تبدیل تاریخ‌های پیشرفت‌ها به جلالی
                foreach ($progress_updates as &$progress) {
                    $progress['jalali_timestamp'] = convert_datetime_to_jalali($progress['timestamp']);
                    $progress['short_progress'] = limit_text($progress['progress'], 100);
                }
            }
        }
    }
    
    // تعیین وضعیت تکلیف
    $has_grade = !is_null($hw['grade']);
    $is_past_deadline = strtotime($hw['deadline']) < time();
    $is_urgent = $hw['hours_remaining'] > 0 && $hw['hours_remaining'] <= 24;
    
    // آپدیت آمار
    $stats['total']++;
    if ($has_grade) {
        $stats['graded']++;
    } elseif ($is_past_deadline) {
        $stats['pending']++;
    } elseif ($is_urgent) {
        $stats['urgent']++;
        $stats['active']++;
    } else {
        $stats['active']++;
    }
    
    // تبدیل تاریخ‌ها به جلالی
    $hw['jalali_deadline'] = convert_datetime_to_jalali($hw['deadline']);
    $hw['jalali_created_at'] = convert_datetime_to_jalali($hw['created_at'], false);
    
    if (!empty($hw['graded_at'])) {
        $hw['jalali_graded_at'] = convert_datetime_to_jalali($hw['graded_at'], false);
    }
    
    // ساختار داده نهایی
    $homeworks_data[] = [
        'data' => $hw,
        'progress_updates' => $progress_updates,
        'progress_count' => $progress_count,
        'last_progress' => $last_progress,
        'has_grade' => $has_grade,
        'is_past_deadline' => $is_past_deadline,
        'is_urgent' => $is_urgent,
        'status_label' => $hw['status_label'],
        'show_all_progress' => isset($_GET['view_progress']) && $_GET['view_progress'] == $hw['id']
    ];
}

$homeworks_stmt->close();
$conn->close();
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>📚 سیستم مدیریت تکالیف - <?php echo htmlspecialchars($student_name); ?></title>
    
    <!-- استایل‌ها -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --primary-color: #4361ee;
            --success-color: #06d6a0;
            --warning-color: #ffd166;
            --danger-color: #ef476f;
            --info-color: #118ab2;
        }
        
        body {
            font-family: 'Vazirmatn', sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
        }
        
        /* کارت تکلیف */
        .homework-card {
            border: none;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.1);
            overflow: hidden;
            background: white;
            margin-bottom: 25px;
        }
        
        .homework-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15);
        }
        
        .homework-card.urgent {
            border-right: 5px solid var(--danger-color);
            animation: pulse 2s infinite;
        }
        
        .homework-card.expired {
            border-right: 5px solid #6c757d;
            opacity: 0.9;
        }
        
        .homework-card.graded {
            border-right: 5px solid var(--success-color);
        }
        
        .homework-card.active {
            border-right: 5px solid var(--primary-color);
        }
        
        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(239, 71, 111, 0.4); }
            70% { box-shadow: 0 0 0 10px rgba(239, 71, 111, 0); }
            100% { box-shadow: 0 0 0 0 rgba(239, 71, 111, 0); }
        }
        
        /* هدر کارت */
        .card-header-custom {
            background: linear-gradient(135deg, var(--primary-color) 0%, #3a56d4 100%);
            color: white;
            padding: 20px;
            border-radius: 20px 20px 0 0 !important;
        }
        
        /* پیشرفت */
        .progress-container {
            background: #f8f9fa;
            border-radius: 15px;
            padding: 20px;
            margin: 15px 0;
        }
        
        .progress-item {
            border-right: 3px solid var(--info-color);
            padding-right: 15px;
            margin-bottom: 12px;
            background: white;
            border-radius: 10px;
            padding: 15px;
            transition: all 0.3s;
        }
        
        .progress-item:hover {
            transform: translateX(-5px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
        }
        
        /* بخش نمایش تمام پیشرفت‌ها */
        .all-progress-section {
            background: #f8f9fa;
            border-radius: 15px;
            padding: 25px;
            margin: 20px 0;
            border: 2px solid var(--primary-color);
            display: none;
        }
        
        .all-progress-section.show {
            display: block;
            animation: slideDown 0.3s ease-out;
        }
        
        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .progress-header {
            background: linear-gradient(135deg, var(--primary-color) 0%, #3a56d4 100%);
            color: white;
            padding: 15px 20px;
            border-radius: 12px 12px 0 0;
            margin: -25px -25px 25px -25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        /* دکمه‌ها */
        .btn-custom {
            border-radius: 12px;
            padding: 12px 24px;
            font-weight: 600;
            transition: all 0.3s;
            border: none;
        }
        
        .btn-custom-primary {
            background: linear-gradient(135deg, var(--primary-color) 0%, #3a56d4 100%);
            color: white;
        }
        
        .btn-custom-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(67, 97, 238, 0.3);
        }
        
        /* آمار */
        .stats-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
            transition: all 0.3s;
            height: 100%;
        }
        
        .stats-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.12);
        }
        
        .stats-number {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        /* فیلترها */
        .filter-badge {
            cursor: pointer;
            transition: all 0.3s;
            padding: 8px 16px;
            border-radius: 10px;
            text-decoration: none;
            display: inline-block;
        }
        
        .filter-badge:hover {
            transform: scale(1.05);
        }
        
        /* هدر */
        .navbar-brand {
            font-weight: 700;
            font-size: 1.5rem;
        }
        
        /* پیام‌های خالی */
        .empty-state {
            padding: 60px 20px;
            text-align: center;
            color: #6c757d;
        }
        
        .empty-state i {
            font-size: 4rem;
            margin-bottom: 20px;
            opacity: 0.5;
        }
        
        /* نمایشگر زمان */
        .time-display {
            font-family: monospace;
            background: #f8f9fa;
            border-radius: 10px;
            padding: 10px 15px;
            border: 1px solid #e9ecef;
            direction: ltr;
            text-align: center;
        }
        
        /* تاریخ جلالی */
        .jalali-date {
            font-family: 'Vazirmatn', monospace;
            font-weight: 600;
        }
        
        /* دکمه بازگشت */
        .back-to-top {
            position: fixed;
            bottom: 30px;
            left: 30px;
            z-index: 1000;
            background: var(--primary-color);
            color: white;
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            box-shadow: 0 4px 15px rgba(67, 97, 238, 0.3);
            transition: all 0.3s;
        }
        
        .back-to-top:hover {
            transform: translateY(-5px);
            color: white;
            box-shadow: 0 6px 20px rgba(67, 97, 238, 0.4);
        }
        
        /* برچسب وضعیت */
        .status-indicator {
            display: inline-block;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            margin-left: 8px;
            vertical-align: middle;
        }
        
        .status-active { background-color: var(--success-color); }
        .status-urgent { background-color: var(--danger-color); animation: blink 1s infinite; }
        .status-expired { background-color: #6c757d; }
        .status-graded { background-color: var(--info-color); }
        
        @keyframes blink {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.5; }
        }
        
        /* جداکننده */
        .divider {
            height: 1px;
            background: linear-gradient(90deg, transparent, var(--primary-color), transparent);
            margin: 20px 0;
        }
    </style>
</head>
<body>
    <!-- نوار هدر -->
    <nav class="navbar navbar-expand-lg navbar-dark" style="background: linear-gradient(135deg, var(--primary-color) 0%, #3a56d4 100%);">
        <div class="container-fluid">
            <a class="navbar-brand d-flex align-items-center" href="#">
                <i class="bi bi-journal-bookmark-fill fs-3 me-2"></i>
                <span class="fw-bold">سیستم تکالیف</span>
            </a>
            
            <div class="d-flex align-items-center">
                <span class="text-white me-3">
                    <i class="bi bi-person-circle me-1"></i>
                    <?php echo htmlspecialchars($student_name); ?>
                </span>
                <a href="student_login.php" class="btn btn-light btn-sm">
                    <i class="bi bi-house-door"></i> پنل دانش‌آموز
                </a>
            </div>
        </div>
    </nav>

    <!-- محتوای اصلی -->
    <div class="container-fluid py-4">
        <!-- پیام‌ها -->
        <div class="row mb-4">
            <div class="col-12">
                <?php if ($success_message): ?>
                    <div class="alert alert-success alert-dismissible fade show d-flex align-items-center shadow-sm">
                        <i class="bi bi-check-circle-fill fs-4 me-3"></i>
                        <div class="flex-grow-1"><?php echo $success_message; ?></div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <?php if ($error_message): ?>
                    <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center shadow-sm">
                        <i class="bi bi-exclamation-triangle-fill fs-4 me-3"></i>
                        <div class="flex-grow-1"><?php echo $error_message; ?></div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- آمار و فیلترها -->
        <div class="row mb-4">
            <!-- آمار -->
            <div class="col-lg-8 mb-4">
                <div class="row">
                    <div class="col-6 col-md-3 mb-3">
                        <div class="stats-card">
                            <div class="stats-number text-primary"><?php echo $stats['total']; ?></div>
                            <div class="text-muted">کل تکالیف</div>
                            <i class="bi bi-journal-text mt-2 text-primary opacity-25 fs-1"></i>
                        </div>
                    </div>
                    <div class="col-6 col-md-3 mb-3">
                        <div class="stats-card">
                            <div class="stats-number text-success"><?php echo $stats['active']; ?></div>
                            <div class="text-muted">فعال</div>
                            <i class="bi bi-clock mt-2 text-success opacity-25 fs-1"></i>
                        </div>
                    </div>
                    <div class="col-6 col-md-3 mb-3">
                        <div class="stats-card">
                            <div class="stats-number text-warning"><?php echo $stats['urgent']; ?></div>
                            <div class="text-muted">فوری</div>
                            <i class="bi bi-exclamation-triangle mt-2 text-warning opacity-25 fs-1"></i>
                        </div>
                    </div>
                    <div class="col-6 col-md-3 mb-3">
                        <div class="stats-card">
                            <div class="stats-number text-info"><?php echo $stats['with_progress']; ?></div>
                            <div class="text-muted">پیشرفت ثبت شده</div>
                            <i class="bi bi-check-circle mt-2 text-info opacity-25 fs-1"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- فیلترها -->
            <div class="col-lg-4 mb-4">
                <div class="card h-100">
                    <div class="card-header bg-light">
                        <h6 class="mb-0"><i class="bi bi-funnel"></i> فیلتر تکالیف</h6>
                    </div>
                    <div class="card-body">
                        <div class="d-flex flex-wrap gap-2">
                            <a href="?status=all" class="filter-badge <?php echo $filter_status == 'all' ? 'bg-primary text-white' : 'bg-light text-dark'; ?>">
                                همه (<?php echo $stats['total']; ?>)
                            </a>
                            <a href="?status=active" class="filter-badge <?php echo $filter_status == 'active' ? 'bg-success text-white' : 'bg-light text-dark'; ?>">
                                فعال (<?php echo $stats['active']; ?>)
                            </a>
                            <a href="?status=pending" class="filter-badge <?php echo $filter_status == 'pending' ? 'bg-warning text-white' : 'bg-light text-dark'; ?>">
                                معوق (<?php echo $stats['pending']; ?>)
                            </a>
                            <a href="?status=graded" class="filter-badge <?php echo $filter_status == 'graded' ? 'bg-info text-white' : 'bg-light text-dark'; ?>">
                                تصحیح شده (<?php echo $stats['graded']; ?>)
                            </a>
                            <a href="?status=inactive" class="filter-badge <?php echo $filter_status == 'inactive' ? 'bg-secondary text-white' : 'bg-light text-dark'; ?>">
                                غیرفعال
                            </a>
                        </div>
                        
                        <div class="mt-3">
                            <small class="text-muted">
                                <i class="bi bi-info-circle me-1"></i>
                                آخرین به‌روزرسانی: <?php echo date('H:i'); ?>
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- لیست تکالیف -->
        <div class="row">
            <?php if (empty($homeworks_data)): ?>
                <div class="col-12">
                    <div class="card">
                        <div class="card-body empty-state">
                            <i class="bi bi-journal-x"></i>
                            <h4 class="text-muted mb-3">هیچ تکلیفی یافت نشد</h4>
                            <p class="text-muted mb-4">در حال حاضر هیچ تکلیفی برای شما تعریف نشده است.</p>
                            <a href="?status=all" class="btn btn-primary">
                                <i class="bi bi-arrow-clockwise"></i> بارگذاری مجدد
                            </a>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ($homeworks_data as $hw): 
                    $h = $hw['data'];
                    $card_class = $hw['status_label'];
                    $is_showing_all_progress = $hw['show_all_progress'];
                ?>
                    <div class="col-lg-6 col-xl-4 mb-4 fade-in">
                        <div class="homework-card <?php echo $card_class; ?>">
                            <!-- هدر کارت -->
                            <div class="card-header-custom">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h5 class="mb-1">
                                            <i class="bi bi-journal-text me-2"></i>
                                            <?php echo htmlspecialchars($h['title']); ?>
                                        </h5>
                                        <small class="opacity-75">
                                            <i class="bi bi-person-badge me-1"></i>
                                            <?php echo htmlspecialchars($h['teacher_name'] ?? 'مدیر سیستم'); ?>
                                        </small>
                                    </div>
                                    <span class="badge bg-light text-dark">
                                        <?php if ($hw['has_grade']): ?>
                                            <i class="bi bi-star-fill text-warning me-1"></i> تصحیح شده
                                        <?php elseif ($hw['is_past_deadline']): ?>
                                            <i class="bi bi-clock-history me-1"></i> گذشته
                                        <?php elseif ($hw['is_urgent']): ?>
                                            <i class="bi bi-exclamation-triangle-fill me-1"></i> فوری
                                        <?php else: ?>
                                            <i class="bi bi-clock me-1"></i> فعال
                                        <?php endif; ?>
                                    </span>
                                </div>
                            </div>
                            
                            <!-- بدنه کارت -->
                            <div class="card-body">
                                <!-- توضیحات -->
                                <?php if (!empty($h['description'])): ?>
                                    <p class="card-text text-secondary mb-3">
                                        <?php echo nl2br(htmlspecialchars($h['description'])); ?>
                                    </p>
                                    <div class="divider"></div>
                                <?php endif; ?>
                                
                                <!-- اطلاعات زمان -->
                                <div class="row mb-3">
                                    <div class="col-6">
                                        <small class="text-muted d-block">📅 مهلت تحویل:</small>
                                        <strong class="jalali-date time-display d-block mt-1">
                                            <?php echo $h['jalali_deadline']; ?>
                                        </strong>
                                    </div>
                                    <div class="col-6">
                                        <small class="text-muted d-block">🕒 وضعیت:</small>
                                        <div class="mt-1">
                                            <?php if ($hw['has_grade']): ?>
                                                <span class="text-success fw-bold">تصحیح شده</span>
                                                <span class="status-indicator status-graded"></span>
                                            <?php elseif ($hw['is_past_deadline']): ?>
                                                <span class="text-danger fw-bold">گذشته از مهلت</span>
                                                <span class="status-indicator status-expired"></span>
                                            <?php else: ?>
                                                <?php 
                                                    $remaining = strtotime($h['deadline']) - time();
                                                    $days = floor($remaining / (60 * 60 * 24));
                                                    $hours = floor(($remaining % (60 * 60 * 24)) / (60 * 60));
                                                    $minutes = floor(($remaining % (60 * 60)) / 60);
                                                ?>
                                                <?php if ($days > 0): ?>
                                                    <span class="text-success fw-bold"><?php echo $days; ?> روز باقی‌مانده</span>
                                                    <span class="status-indicator status-active"></span>
                                                <?php elseif ($hours > 0): ?>
                                                    <span class="text-warning fw-bold"><?php echo $hours; ?> ساعت باقی‌مانده</span>
                                                    <span class="status-indicator status-urgent"></span>
                                                <?php else: ?>
                                                    <span class="text-danger fw-bold"><?php echo $minutes; ?> دقیقه باقی‌مانده</span>
                                                    <span class="status-indicator status-urgent"></span>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- نمره -->
                                <?php if ($hw['has_grade']): ?>
                                    <div class="alert alert-success mb-3">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                <strong class="fs-5">🎯 نمره: <?php echo $h['grade']; ?>/20</strong>
                                                <?php if (!empty($h['grade_comment'])): ?>
                                                    <p class="mb-0 mt-1"><em>💬 <?php echo htmlspecialchars($h['grade_comment']); ?></em></p>
                                                <?php endif; ?>
                                            </div>
                                            <?php if (!empty($h['jalali_graded_at'])): ?>
                                                <small class="text-muted">
                                                    <i class="bi bi-clock-history me-1"></i>
                                                    <?php echo $h['jalali_graded_at']; ?>
                                                </small>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="divider"></div>
                                <?php endif; ?>
                                
                                <!-- پیشرفت‌های اخیر -->
                                <?php if (!empty($hw['progress_updates'])): ?>
                                    <div class="progress-container">
                                        <h6 class="text-primary mb-3">
                                            <i class="bi bi-graph-up-arrow me-2"></i>
                                            آخرین پیشرفت‌ها
                                            <span class="badge bg-primary"><?php echo $hw['progress_count']; ?> گزارش</span>
                                        </h6>
                                        
                                        <?php foreach (array_slice($hw['progress_updates'], -2) as $index => $progress): ?>
                                            <div class="progress-item">
                                                <div class="d-flex justify-content-between align-items-start mb-2">
                                                    <small class="text-muted">
                                                        <i class="bi bi-calendar3 me-1"></i>
                                                        <?php echo $progress['jalali_timestamp'] ?? $progress['timestamp']; ?>
                                                    </small>
                                                    <span class="badge bg-secondary">#<?php echo count($hw['progress_updates']) - 2 + $index + 1; ?></span>
                                                </div>
                                                <div class="bg-white p-2 rounded border">
                                                    <?php echo htmlspecialchars($progress['short_progress'] ?? $progress['progress']); ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                        
                                        <?php if (count($hw['progress_updates']) > 2): ?>
                                            <div class="text-center mt-3">
                                                <button type="button" class="btn btn-outline-primary btn-sm" 
                                                        onclick="toggleAllProgress(<?php echo $h['id']; ?>)">
                                                    <i class="bi bi-eye me-1"></i>
                                                    مشاهده تمام گزارش‌ها (<?php echo count($hw['progress_updates']); ?>)
                                                </button>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                
                                <!-- دکمه‌های عملیات -->
                                <div class="d-grid gap-2">
                                    <?php if (!$hw['has_grade']): ?>
                                        <?php if (!$hw['is_past_deadline']): ?>
                                            <!-- فرم ثبت پیشرفت -->
                                            <form method="post" class="mt-2" id="progressForm<?php echo $h['id']; ?>">
                                                <input type="hidden" name="homework_id" value="<?php echo $h['id']; ?>">
                                                <div class="mb-3">
                                                    <label class="form-label">
                                                        <i class="bi bi-pencil-square me-1"></i>
                                                        <?php echo empty($hw['progress_updates']) ? 'ثبت پیشرفت جدید:' : 'ثبت پیشرفت جدید:'; ?>
                                                    </label>
                                                    <textarea name="progress" class="form-control" rows="3" 
                                                              placeholder="پیشرفت خود را به طور کامل شرح دهید..." 
                                                              required></textarea>
                                                    <div class="form-text">حداقل 10 کاراکتر وارد کنید</div>
                                                </div>
                                                <button type="submit" name="submit_progress" 
                                                        class="btn btn-success w-100 btn-custom">
                                                    <i class="bi bi-check-lg me-2"></i>
                                                    ثبت پیشرفت
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <!-- مهلت گذشته -->
                                            <div class="alert alert-warning text-center py-3">
                                                <i class="bi bi-clock-history fs-4 d-block mb-2"></i>
                                                <p class="mb-0">مهلت تحویل این تکلیف به پایان رسیده است.</p>
                                            </div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <!-- تکلیف تصحیح شده -->
                                        <div class="alert alert-success text-center py-3">
                                            <i class="bi bi-check-circle fs-4 d-block mb-2"></i>
                                            <p class="mb-0">این تکلیف توسط معلم تصحیح شده است.</p>
                                            <?php if ($h['grade'] >= 10): ?>
                                                <p class="mb-0 mt-2 fw-bold">🎉 آفرین! نمره خوبی کسب کردید.</p>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <!-- فوتر کارت -->
                            <div class="card-footer bg-light d-flex justify-content-between">
                                <small class="text-muted">
                                    <i class="bi bi-calendar-plus me-1"></i>
                                    ایجاد: <?php echo $h['jalali_created_at']; ?>
                                </small>
                                <?php if ($hw['progress_count'] > 0): ?>
                                    <small class="text-info">
                                        <i class="bi bi-graph-up-arrow me-1"></i>
                                        <?php echo $hw['progress_count']; ?> گزارش
                                    </small>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- بخش نمایش تمام پیشرفت‌ها (در کارت بعدی یا زیر کارت) -->
                        <div id="allProgress<?php echo $h['id']; ?>" class="all-progress-section <?php echo $is_showing_all_progress ? 'show' : ''; ?>">
                            <div class="progress-header">
                                <h5 class="mb-0">
                                    <i class="bi bi-graph-up-arrow me-2"></i>
                                    تمام پیشرفت‌های تکلیف: <?php echo htmlspecialchars($h['title']); ?>
                                </h5>
                                <button type="button" class="btn-close btn-close-white" onclick="toggleAllProgress(<?php echo $h['id']; ?>)"></button>
                            </div>
                            
                            <?php if (!empty($hw['progress_updates'])): ?>
                                <div class="alert alert-info mb-3">
                                    <i class="bi bi-info-circle me-2"></i>
                                    تعداد کل گزارش‌ها: <strong><?php echo count($hw['progress_updates']); ?></strong>
                                </div>
                                
                                <?php foreach ($hw['progress_updates'] as $index => $progress): ?>
                                    <div class="progress-item mb-3">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <div>
                                                <small class="text-muted">
                                                    <i class="bi bi-calendar3 me-1"></i>
                                                    <?php echo $progress['jalali_timestamp'] ?? $progress['timestamp']; ?>
                                                </small>
                                                <span class="badge bg-secondary ms-2">گزارش #<?php echo $index + 1; ?></span>
                                            </div>
                                            <span class="badge bg-<?php echo ($index == count($hw['progress_updates']) - 1) ? 'success' : 'secondary'; ?>">
                                                <?php echo ($index == count($hw['progress_updates']) - 1) ? 'آخرین گزارش' : 'گزارش قدیمی'; ?>
                                            </span>
                                        </div>
                                        <div class="bg-white p-3 rounded border">
                                            <p class="mb-0"><?php echo nl2br(htmlspecialchars($progress['progress'])); ?></p>
                                        </div>
                                    </div>
                                    
                                    <?php if ($index < count($hw['progress_updates']) - 1): ?>
                                        <div class="divider"></div>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="alert alert-warning text-center py-4">
                                    <i class="bi bi-journal-x fs-1 d-block mb-3"></i>
                                    <p class="mb-0">هنوز هیچ پیشرفتی برای این تکلیف ثبت نشده است.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        
        <!-- پاورقی -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-body text-center py-3">
                        <p class="text-muted mb-0">
                            <i class="bi bi-info-circle me-1"></i>
                            سیستم مدیریت تکالیف - کلیه حقوق محفوظ است © <?php 
                                if (function_exists('get_jalali_date')) {
                                    echo get_jalali_date();
                                } else {
                                    echo date('Y');
                                }
                            ?>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- دکمه بازگشت به بالا -->
    <a href="#" class="back-to-top" id="backToTop" style="display: none;">
        <i class="bi bi-arrow-up"></i>
    </a>

    <!-- اسکریپت‌ها -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        // تابع نمایش/مخفی کردن تمام پیشرفت‌ها
        function toggleAllProgress(homeworkId) {
            const section = document.getElementById('allProgress' + homeworkId);
            if (section.classList.contains('show')) {
                section.classList.remove('show');
                // حذف پارامتر از URL اگر در آدرس هست
                if (window.location.search.includes('view_progress=' + homeworkId)) {
                    const url = new URL(window.location);
                    url.searchParams.delete('view_progress');
                    window.history.replaceState({}, '', url);
                }
            } else {
                // ابتدا تمام بخش‌های دیگر را ببند
                document.querySelectorAll('.all-progress-section').forEach(function(el) {
                    el.classList.remove('show');
                });
                // سپس این بخش را باز کن
                section.classList.add('show');
                // اسکرول به بخش
                section.scrollIntoView({ behavior: 'smooth', block: 'start' });
                // اضافه کردن پارامتر به URL
                const url = new URL(window.location);
                url.searchParams.set('view_progress', homeworkId);
                window.history.replaceState({}, '', url);
            }
        }
        
        // تایمر برای تکالیف فوری
        function updateCountdowns() {
            document.querySelectorAll('.homework-card').forEach(function(card) {
                const statusEl = card.querySelector('.text-success, .text-warning, .text-danger');
                if (statusEl && statusEl.textContent.includes('باقی‌مانده')) {
                    const timeText = statusEl.textContent;
                    const daysMatch = timeText.match(/(\d+)\s*روز/);
                    const hoursMatch = timeText.match(/(\d+)\s*ساعت/);
                    const minutesMatch = timeText.match(/(\d+)\s*دقیقه/);
                    
                    if (daysMatch) {
                        let days = parseInt(daysMatch[1]);
                        if (days > 0) {
                            days--;
                            if (days > 0) {
                                statusEl.textContent = days + ' روز باقی‌مانده';
                            } else {
                                statusEl.className = 'text-warning fw-bold';
                                statusEl.textContent = '24 ساعت باقی‌مانده';
                                // بروزرسانی نشانگر وضعیت
                                const indicator = card.querySelector('.status-indicator');
                                if (indicator) {
                                    indicator.className = 'status-indicator status-urgent';
                                }
                            }
                        }
                    } else if (hoursMatch) {
                        let hours = parseInt(hoursMatch[1]);
                        if (hours > 0) {
                            hours--;
                            if (hours > 0) {
                                statusEl.textContent = hours + ' ساعت باقی‌مانده';
                            } else {
                                statusEl.className = 'text-danger fw-bold';
                                statusEl.textContent = '60 دقیقه باقی‌مانده';
                            }
                        }
                    } else if (minutesMatch) {
                        let minutes = parseInt(minutesMatch[1]);
                        if (minutes > 0) {
                            minutes--;
                            if (minutes > 0) {
                                statusEl.textContent = minutes + ' دقیقه باقی‌مانده';
                            } else {
                                statusEl.textContent = 'زمان به پایان رسید';
                                // تغییر وضعیت کارت
                                card.classList.remove('urgent', 'active');
                                card.classList.add('expired');
                            }
                        }
                    }
                }
            });
        }
        
        // به‌روزرسانی تایمر هر دقیقه
        setInterval(updateCountdowns, 60000);
        
        // دکمه بازگشت به بالا
        window.addEventListener('scroll', function() {
            const backToTop = document.getElementById('backToTop');
            if (window.scrollY > 300) {
                backToTop.style.display = 'flex';
            } else {
                backToTop.style.display = 'none';
            }
        });
        
        document.getElementById('backToTop').addEventListener('click', function(e) {
            e.preventDefault();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
        
        // انیمیشن برای کارت‌ها
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.homework-card').forEach(function(card, i) {
                card.style.animationDelay = (i * 0.1) + 's';
            });
            
            // اعتبارسنجی فرم‌ها
            document.querySelectorAll('form').forEach(function(form) {
                form.addEventListener('submit', function(e) {
                    const textarea = this.querySelector('textarea[name="progress"]');
                    if (textarea && textarea.value.trim().length < 10) {
                        e.preventDefault();
                        alert('لطفاً حداقل 10 کاراکتر برای پیشرفت خود وارد کنید.');
                        textarea.focus();
                    }
                });
            });
            
            // نمایش خودکار بخش پیشرفت اگر پارامتر URL وجود دارد
            const urlParams = new URLSearchParams(window.location.search);
            const viewProgress = urlParams.get('view_progress');
            if (viewProgress) {
                const section = document.getElementById('allProgress' + viewProgress);
                if (section) {
                    setTimeout(function() {
                        section.classList.add('show');
                        section.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }, 500);
                }
            }
        });
        
        // نمایش پیام تأیید برای ثبت پیشرفت
        document.addEventListener('click', function(e) {
            if (e.target && e.target.name === 'submit_progress') {
                const form = e.target.closest('form');
                const textarea = form.querySelector('textarea[name="progress"]');
                if (textarea && textarea.value.trim().length >= 10) {
                    if (!confirm('آیا از ثبت پیشرفت اطمینان دارید؟')) {
                        e.preventDefault();
                    }
                }
            }
        });
    </script>
</body>
</html>
<?php ob_end_flush(); ?>