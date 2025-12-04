<?php
// File: admin_homework.php - نسخه کامل و توسعه یافته
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

ob_start();

// شروع session فقط اگر قبلاً شروع نشده
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require 'db_connect.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit;
}

$admin_id = $_SESSION['admin_id'];
$success_message = '';
$error_message = '';

// توابع کمکی - در صورت عدم وجود در db_connect.php
if (!function_exists('delete_homework')) {
    function delete_homework($homework_id) {
        $conn = get_db_connection();
        $stmt = $conn->prepare("DELETE FROM homeworks WHERE id = ?");
        $stmt->bind_param("i", $homework_id);
        $result = $stmt->execute();
        $stmt->close();
        $conn->close();
        return $result;
    }
}

// تابع بررسی وجود ستون status در جدول homeworks
function check_status_column_exists() {
    $conn = get_db_connection();
    $result = $conn->query("SHOW COLUMNS FROM homeworks LIKE 'status'");
    $exists = $result->num_rows > 0;
    $conn->close();
    return $exists;
}

// تابع اضافه کردن ستون status اگر وجود ندارد
function add_status_column_if_not_exists() {
    if (!check_status_column_exists()) {
        $conn = get_db_connection();
        $conn->query("ALTER TABLE homeworks ADD COLUMN status ENUM('active', 'inactive') DEFAULT 'active'");
        $conn->close();
        return true;
    }
    return false;
}

// اضافه کردن ستون status اگر لازم باشد
add_status_column_if_not_exists();

if (!function_exists('toggle_homework_status')) {
    function toggle_homework_status($homework_id, $new_status) {
        $conn = get_db_connection();
        $stmt = $conn->prepare("UPDATE homeworks SET status = ? WHERE id = ?");
        $stmt->bind_param("si", $new_status, $homework_id);
        $result = $stmt->execute();
        $stmt->close();
        $conn->close();
        return $result;
    }
}

if (!function_exists('update_homework')) {
    function update_homework($homework_id, $title, $description, $deadline_gregorian) {
        $conn = get_db_connection();
        $stmt = $conn->prepare("UPDATE homeworks SET title = ?, description = ?, deadline = ? WHERE id = ?");
        $stmt->bind_param("sssi", $title, $description, $deadline_gregorian, $homework_id);
        $result = $stmt->execute();
        $stmt->close();
        $conn->close();
        return $result;
    }
}

if (!function_exists('create_homework_for_all_students')) {
    function create_homework_for_all_students($title, $description, $deadline_gregorian, $admin_id) {
        $conn = get_db_connection();
        $success_count = 0;
        
        // دریافت تمام دانش‌آموزان
        $students = $conn->query("SELECT id FROM users WHERE role = 'student'");
        
        while ($student = $students->fetch_assoc()) {
            $stmt = $conn->prepare("INSERT INTO homeworks (title, description, deadline, student_id, created_by) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("sssii", $title, $description, $deadline_gregorian, $student['id'], $admin_id);
            if ($stmt->execute()) {
                $success_count++;
            }
            $stmt->close();
        }
        
        $conn->close();
        return $success_count;
    }
}

// تابع تبدیل تاریخ میلادی به شمسی
function convert_gregorian_to_jalali($gregorianDateTime) {
    if (empty($gregorianDateTime)) return '';
    
    try {
        $date = DateTime::createFromFormat('Y-m-d H:i:s', $gregorianDateTime);
        if (!$date) return $gregorianDateTime;
        
        $year = (int)$date->format('Y');
        $month = (int)$date->format('m');
        $day = (int)$date->format('d');
        $time = $date->format('H:i');
        
        $jalali = gregorian_to_jalali($year, $month, $day);
        if (!$jalali) {
            return $gregorianDateTime;
        }
        
        list($jYear, $jMonth, $jDay) = $jalali;
        
        return sprintf("%04d/%02d/%02d %s", $jYear, $jMonth, $jDay, $time);
    } catch (Exception $e) {
        return $gregorianDateTime;
    }
}

// تابع تبدیل تاریخ شمسی به میلادی
function convert_jalali_to_gregorian_admin($jalaliDateTime) {
    if (empty($jalaliDateTime)) return '';
    
    try {
        $parts = explode(' ', $jalaliDateTime);
        $datePart = $parts[0];
        $timePart = isset($parts[1]) ? $parts[1] : '00:00';
        
        // تبدیل اعداد فارسی به انگلیسی
        $datePart = str_replace(['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'], 
                               ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], $datePart);
        
        $dateParts = explode('/', $datePart);
        if (count($dateParts) !== 3) {
            return '';
        }
        
        $year = (int)$dateParts[0];
        $month = (int)$dateParts[1];
        $day = (int)$dateParts[2];
        
        $gregorian = jalali_to_gregorian($year, $month, $day);
        if (!$gregorian) {
            return '';
        }
        
        list($gYear, $gMonth, $gDay) = $gregorian;
        
        return sprintf("%04d-%02d-%02d %s:00", $gYear, $gMonth, $gDay, $timePart);
    } catch (Exception $e) {
        return '';
    }
}

// پردازش حذف تکلیف
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_homework'])) {
    $homework_id = intval($_POST['homework_id']);
    
    if (delete_homework($homework_id)) {
        log_activity($admin_id, "Deleted homework", "Homework ID: $homework_id");
        $_SESSION['success_message'] = 'تکلیف با موفقیت حذف شد.';
    } else {
        $_SESSION['error_message'] = 'خطا در حذف تکلیف. لطفاً مجدداً تلاش کنید.';
    }
    
    header("Location: admin_panel.php?tab=homework");
    exit;
}

// ایجاد تکلیف جدید - با پشتیبانی از همه دانش‌آموزان
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['create_homework'])) {
    $title = filter_input(INPUT_POST, 'title', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $description = filter_input(INPUT_POST, 'description', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $deadline_jalali = filter_input(INPUT_POST, 'deadline', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $student_selection = $_POST['student_id'];
    
    if (empty($title) || empty($description) || empty($deadline_jalali) || empty($student_selection)) {
        $error_message = 'لطفاً تمام فیلدها را پر کنید.';
    } else {
        $deadline_gregorian = convert_jalali_to_gregorian_admin($deadline_jalali);
        
        if (empty($deadline_gregorian)) {
            $error_message = 'تاریخ وارد شده معتبر نیست.';
        } else {
            if ($student_selection === 'all') {
                // ایجاد تکلیف برای همه دانش‌آموزان
                $success_count = create_homework_for_all_students($title, $description, $deadline_gregorian, $admin_id);
                
                if ($success_count > 0) {
                    log_activity($admin_id, "Created homework for all students", "Title: $title, Count: $success_count");
                    $_SESSION['success_message'] = "تکلیف برای $success_count دانش‌آموز ایجاد شد.";
                } else {
                    $_SESSION['error_message'] = 'خطا در ایجاد تکلیف برای دانش‌آموزان.';
                }
            } else {
                // ایجاد تکلیف برای یک دانش‌آموز
                $student_id = intval($student_selection);
                $conn = get_db_connection();
                $stmt = $conn->prepare("INSERT INTO homeworks (title, description, deadline, student_id, created_by) VALUES (?, ?, ?, ?, ?)");
                $stmt->bind_param("sssii", $title, $description, $deadline_gregorian, $student_id, $admin_id);
                
                if ($stmt->execute()) {
                    log_activity($admin_id, "Created homework", "Title: $title, Student ID: $student_id");
                    $_SESSION['success_message'] = 'تکلیف با موفقیت ایجاد شد.';
                } else {
                    $_SESSION['error_message'] = 'خطا در ایجاد تکلیف. لطفاً مجدداً تلاش کنید.';
                }
                $stmt->close();
                $conn->close();
            }
        }
    }
    
    header("Location: admin_panel.php?tab=homework");
    exit;
}

// ویرایش تکلیف
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_homework'])) {
    $homework_id = intval($_POST['homework_id']);
    $title = filter_input(INPUT_POST, 'title', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $description = filter_input(INPUT_POST, 'description', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $deadline_jalali = filter_input(INPUT_POST, 'deadline', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    
    if (empty($title) || empty($description) || empty($deadline_jalali)) {
        $error_message = 'لطفاً تمام فیلدها را پر کنید.';
    } else {
        $deadline_gregorian = convert_jalali_to_gregorian_admin($deadline_jalali);
        
        if (empty($deadline_gregorian)) {
            $error_message = 'تاریخ وارد شده معتبر نیست.';
        } else {
            if (update_homework($homework_id, $title, $description, $deadline_gregorian)) {
                log_activity($admin_id, "Edited homework", "Homework ID: $homework_id");
                $_SESSION['success_message'] = 'تکلیف با موفقیت ویرایش شد.';
            } else {
                $_SESSION['error_message'] = 'خطا در ویرایش تکلیف. لطفاً مجدداً تلاش کنید.';
            }
        }
    }
    
    header("Location: admin_panel.php?tab=homework");
    exit;
}

// تغییر وضعیت تکلیف
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['toggle_homework_status'])) {
    $homework_id = intval($_POST['homework_id']);
    $current_status = $_POST['current_status'];
    $new_status = ($current_status == 'active') ? 'inactive' : 'active';
    
    if (toggle_homework_status($homework_id, $new_status)) {
        log_activity($admin_id, "Changed homework status", "Homework ID: $homework_id, Status: $new_status");
        $_SESSION['success_message'] = 'وضعیت تکلیف با موفقیت تغییر کرد.';
    } else {
        $_SESSION['error_message'] = 'خطا در تغییر وضعیت تکلیف.';
    }
    
    header("Location: admin_panel.php?tab=homework");
    exit;
}

// ثبت نمره
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_grade'])) {
    $homework_id = intval($_POST['homework_id']);
    $grade = intval($_POST['grade']);
    $comment = filter_input(INPUT_POST, 'comment', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    
    $conn = get_db_connection();
    $stmt = $conn->prepare("UPDATE homeworks SET grade = ?, grade_comment = ?, graded_at = NOW() WHERE id = ?");
    $stmt->bind_param("isi", $grade, $comment, $homework_id);
    
    if ($stmt->execute()) {
        log_activity($admin_id, "Graded homework", "Homework ID: $homework_id, Grade: $grade");
        $_SESSION['success_message'] = 'نمره با موفقیت ثبت شد.';
    } else {
        $_SESSION['error_message'] = 'خطا در ثبت نمره.';
    }
    $stmt->close();
    $conn->close();
    
    header("Location: admin_panel.php?tab=homework");
    exit;
}

// دریافت پیام‌های session
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}

if (isset($_SESSION['error_message'])) {
    $error_message = $_SESSION['error_message'];
    unset($_SESSION['error_message']);
}

// دریافت لیست دانش‌آموزان
$conn = get_db_connection();
$students = $conn->query("SELECT id, name, code FROM users WHERE role = 'student' ORDER BY name");

// دریافت تکالیف با فیلتر - ابتدا هیچ داده‌ای نمایش داده نمی‌شود
$student_filter = isset($_GET['student_filter']) ? $_GET['student_filter'] : '';
$show_homeworks = false;

if ($student_filter === 'all') {
    // نمایش همه تکالیف
    $homeworks = $conn->query("
        SELECT h.*, u.name as student_name, u.code as student_code 
        FROM homeworks h 
        JOIN users u ON h.student_id = u.id 
        ORDER BY h.created_at DESC
    ");
    $show_homeworks = true;
} elseif (!empty($student_filter) && is_numeric($student_filter)) {
    $student_filter_id = intval($student_filter);
    $homeworks = $conn->query("
        SELECT h.*, u.name as student_name, u.code as student_code 
        FROM homeworks h 
        JOIN users u ON h.student_id = u.id 
        WHERE h.student_id = $student_filter_id
        ORDER BY h.created_at DESC
    ");
    $show_homeworks = true;
} else {
    // اگر فیلتری انتخاب نشده، هیچ داده‌ای نمایش داده نمی‌شود
    $homeworks = $conn->query("
        SELECT h.*, u.name as student_name, u.code as student_code 
        FROM homeworks h 
        JOIN users u ON h.student_id = u.id 
        WHERE 1=0
    ");
}

// آمار تکالیف
$total_homeworks = $conn->query("SELECT COUNT(*) as total FROM homeworks")->fetch_assoc()['total'];
$graded_homeworks = $conn->query("SELECT COUNT(*) as graded FROM homeworks WHERE grade IS NOT NULL")->fetch_assoc()['graded'];
$pending_homeworks = $total_homeworks - $graded_homeworks;
$active_homeworks = $conn->query("SELECT COUNT(*) as active FROM homeworks WHERE deadline > NOW() AND grade IS NULL")->fetch_assoc()['active'];
$expired_homeworks = $conn->query("SELECT COUNT(*) as expired FROM homeworks WHERE deadline < NOW() AND grade IS NULL")->fetch_assoc()['expired'];

$conn->close();

// آماده کردن داده‌های تکالیف برای JavaScript
$homeworks_data = [];
if ($show_homeworks && $homeworks->num_rows > 0) {
    $homeworks->data_seek(0);
    while ($homework = $homeworks->fetch_assoc()) {
        $deadline_jalali = convert_gregorian_to_jalali($homework['deadline']);
        $homeworks_data[$homework['id']] = [
            'title' => $homework['title'],
            'description' => $homework['description'],
            'deadline' => $deadline_jalali
        ];
    }
    $homeworks->data_seek(0); // reset pointer for later use
}
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مدیریت تکالیف - پنل مدیریت</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://unpkg.com/persian-datepicker@1.2.0/dist/css/persian-datepicker.min.css" rel="stylesheet">
    <style>
        body {
            font-family: 'Vazirmatn', sans-serif;
            background: #f8f9fa;
        }
        .homework-card {
            border: 1px solid #dee2e6;
            border-radius: 15px;
            margin-bottom: 20px;
            background: white;
            /* حذف تمام انیمیشن‌ها */
            transition: none !important;
            transform: none !important;
        }
        
        /* پاپ‌آپ فیکس سفارشی */
        .custom-popup-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.6);
            z-index: 9998;
            display: none;
        }
        
        .custom-popup-overlay.active {
            display: block;
        }
        
        .btn-action {
            /* حذف انیمیشن‌های دکمه */
            transition: none !important;
            position: relative;
            overflow: visible;
        }

        .btn-action:hover {
            /* حذف افکت hover */
            transform: none !important;
            box-shadow: none !important;
        }

        /* استایل برای دکمه‌های غیرفعال */
        .btn-action:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }
        
        .custom-popup {
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: white;
            border-radius: 15px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            z-index: 9999;
            width: 90%;
            max-width: 600px;
            max-height: 90vh;
            overflow-y: auto;
            display: none;
        }
        
        .custom-popup.active {
            display: block;
        }
        
        .custom-popup-header {
            background: linear-gradient(135deg, #ffc107, #ff8c00);
            color: white;
            padding: 20px;
            border-radius: 15px 15px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .custom-popup-body {
            padding: 25px;
        }
        
        .custom-popup-footer {
            padding: 20px;
            background: #f8f9fa;
            border-radius: 0 0 15px 15px;
            text-align: left;
        }
        
        .close-popup {
            background: none;
            border: none;
            color: white;
            font-size: 1.5rem;
            cursor: pointer;
            padding: 0;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
        }
        
        .progress-history {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            margin-top: 15px;
            border: 1px solid #e9ecef;
        }
        .progress-item {
            border-right: 3px solid #007bff;
            padding-right: 15px;
            margin-bottom: 15px;
            background: white;
            border-radius: 8px;
            padding: 12px;
            /* حذف انیمیشن */
            transition: none !important;
        }
        .homework-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-top: 15px;
        }
        
        /* استایل بهبود یافته برای آمار */
        .stats-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            text-align: center;
            margin-bottom: 20px;
            border: 1px solid #e9ecef;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
            /* حذف انیمیشن */
            transition: none !important;
        }
        
        .stats-number {
            font-size: 2.5rem;
            font-weight: bold;
            margin-bottom: 5px;
        }
        .stats-label {
            font-size: 0.9rem;
            font-weight: 500;
        }
        
        /* رنگ‌بندی بهبود یافته برای آمار */
        .stats-total { color: #2c3e50; }
        .stats-graded { color: #27ae60; }
        .stats-pending { color: #f39c12; }
        .stats-active { color: #3498db; }
        .stats-expired { color: #e74c3c; }
        
        .card-hover {
            /* حذف انیمیشن */
            transition: none !important;
        }
        
        .badge-status {
            font-size: 0.75rem;
            padding: 6px 12px;
            border-radius: 20px;
        }
        .form-control:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        }
        
        .stat-item {
            text-align: center;
            padding: 15px;
            border-radius: 10px;
            background: white;
            margin: 5px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        
        .delete-form {
            display: inline;
        }

        /* استایل برای دکمه‌های فرم */
        .homework-form-btn {
            cursor: pointer;
            border: none;
            padding: 6px 12px;
            border-radius: 4px;
            font-size: 0.875rem;
        }
    </style>
</head>
<body>
    <div class="container-fluid py-4">
        <div class="card shadow-lg border-0">
            <div class="card-header bg-primary text-white py-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="mb-1">📚 سیستم مدیریت تکالیف</h2>
                        <p class="mb-0 opacity-75">مدیریت کامل تکالیف دانش‌آموزان و پیگیری پیشرفت</p>
                    </div>
                    <a href="admin_panel.php" class="btn btn-light">
                        <i class="bi bi-arrow-right"></i> بازگشت به پنل
                    </a>
                </div>
            </div>

            <div class="card-body p-4">
                <!-- نمایش پیام‌های موفقیت/خطا -->
                <?php if ($success_message): ?>
                    <div class="alert alert-success alert-dismissible fade show d-flex align-items-center">
                        <i class="bi bi-check-circle-fill me-2"></i>
                        <div class="flex-grow-1"><?php echo $success_message; ?></div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <?php if ($error_message): ?>
                    <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i>
                        <div class="flex-grow-1"><?php echo $error_message; ?></div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <div class="row">
                    <!-- بخش ایجاد تکلیف -->
                    <div class="col-lg-4 mb-4">
                        <div class="card card-hover border-0 shadow-sm">
                            <div class="card-header bg-success text-white py-3">
                                <h5 class="mb-0"><i class="bi bi-plus-circle"></i> ایجاد تکلیف جدید</h5>
                            </div>
                            <div class="card-body">
                                <form method="post" id="createHomeworkForm">
                                    <div class="mb-3">
                                        <label for="homework_student_id" class="form-label">انتخاب دانش‌آموز</label>
                                        <select name="student_id" id="homework_student_id" class="form-select" required>
                                            <option value="">-- انتخاب دانش‌آموز --</option>
                                            <option value="all">همه دانش‌آموزان</option>
                                            <?php 
                                            $students->data_seek(0);
                                            while ($student = $students->fetch_assoc()): ?>
                                                <option value="<?php echo $student['id']; ?>">
                                                    <?php echo htmlspecialchars($student['name'] . ' (' . $student['code'] . ')'); ?>
                                                </option>
                                            <?php endwhile; ?>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label for="homework_title" class="form-label">عنوان تکلیف</label>
                                        <input type="text" name="title" id="homework_title" class="form-control" required 
                                               placeholder="عنوان تکلیف را وارد کنید">
                                    </div>
                                    <div class="mb-3">
                                        <label for="homework_description" class="form-label">توضیحات تکلیف</label>
                                        <textarea name="description" id="homework_description" class="form-control" rows="4" required 
                                                  placeholder="توضیحات تکلیف را وارد کنید..."></textarea>
                                    </div>
                                    <div class="mb-3">
                                        <label for="homework_deadline" class="form-label">مهلت تحویل</label>
                                        <input type="text" name="deadline" id="homework_deadline" class="form-control persian-datepicker" required 
                                               placeholder="برای انتخاب تاریخ کلیک کنید" readonly
                                               style="background-color: white; cursor: pointer;">
                                        <small class="form-text text-muted">تاریخ و زمان مهلت تحویل</small>
                                    </div>
                                    <button type="submit" name="create_homework" class="btn btn-success w-100 py-2 btn-action">
                                        <i class="bi bi-plus-circle"></i> ایجاد تکلیف
                                    </button>
                                </form>
                            </div>
                        </div>

                        <!-- آمار تکالیف -->
                        <div class="card border-0 shadow-sm mt-4">
                            <div class="card-header bg-info text-white py-3">
                                <h6 class="mb-0"><i class="bi bi-graph-up"></i> آمار تکالیف</h6>
                            </div>
                            <div class="card-body">
                                <div class="stats-card">
                                    <div class="stats-number stats-total"><?php echo $total_homeworks; ?></div>
                                    <div class="stats-label">کل تکالیف</div>
                                </div>
                                
                                <div class="row text-center">
                                    <div class="col-6 mb-3">
                                        <div class="stat-item">
                                            <div class="h4 mb-1 stats-graded"><?php echo $graded_homeworks; ?></div>
                                            <small class="stats-label">تصحیح شده</small>
                                        </div>
                                    </div>
                                    <div class="col-6 mb-3">
                                        <div class="stat-item">
                                            <div class="h4 mb-1 stats-pending"><?php echo $pending_homeworks; ?></div>
                                            <small class="stats-label">در انتظار</small>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="stat-item">
                                            <div class="h4 mb-1 stats-active"><?php echo $active_homeworks; ?></div>
                                            <small class="stats-label">فعال</small>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="stat-item">
                                            <div class="h4 mb-1 stats-expired"><?php echo $expired_homeworks; ?></div>
                                            <small class="stats-label">منقضی شده</small>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- بخش لیست تکالیف -->
                    <div class="col-lg-8">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-primary text-white py-3">
                                <h5 class="mb-0"><i class="bi bi-list-check"></i> لیست تکالیف</h5>
                            </div>
                            <div class="card-body">
                                <!-- فیلتر دانش‌آموز -->
                                <div class="card mb-4">
                                    <div class="card-header bg-info text-white">
                                        <h6 class="mb-0"><i class="bi bi-filter"></i> فیلتر بر اساس دانش‌آموز</h6>
                                    </div>
                                    <div class="card-body">
                                        <form method="get" class="row g-3" id="filterForm">
                                            <input type="hidden" name="tab" value="homework">
                                            <div class="col-md-8">
                                                <select name="student_filter" id="student_filter" class="form-select">
                                                    <option value="">-- لطفاً یک دانش‌آموز انتخاب کنید --</option>
                                                    <option value="all" <?php echo $student_filter === 'all' ? 'selected' : ''; ?>>همه دانش‌آموزان</option>
                                                    <?php
                                                    $conn = get_db_connection();
                                                    $all_students = $conn->query("SELECT id, name, code FROM users WHERE role = 'student' ORDER BY name");
                                                    while ($student = $all_students->fetch_assoc()):
                                                        $selected = ($student_filter == $student['id']) ? 'selected' : '';
                                                    ?>
                                                        <option value="<?php echo $student['id']; ?>" <?php echo $selected; ?>>
                                                            <?php echo htmlspecialchars($student['name'] . ' (' . $student['code'] . ')'); ?>
                                                        </option>
                                                    <?php endwhile; 
                                                    $conn->close();
                                                    ?>
                                                </select>
                                            </div>
                                            <div class="col-md-4">
                                                <button type="submit" class="btn btn-primary w-100">اعمال فیلتر</button>
                                            </div>
                                        </form>
                                        <?php if (!empty($student_filter)): ?>
                                            <div class="mt-3">
                                                <a href="?tab=homework" class="btn btn-outline-secondary btn-sm">حذف فیلتر</a>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <!-- لیست تکالیف -->
                                <div class="homeworks-list">
                                    <?php if (!$show_homeworks): ?>
                                        <div class="text-center py-5">
                                            <i class="bi bi-funnel display-1 text-muted"></i>
                                            <h5 class="text-muted mt-3">لطفاً دانش‌آموز مورد نظر را انتخاب کنید</h5>
                                            <p class="text-muted">برای مشاهده تکالیف، از فیلتر بالا استفاده کنید.</p>
                                        </div>
                                    <?php elseif ($homeworks->num_rows == 0): ?>
                                        <div class="text-center py-5">
                                            <i class="bi bi-journal-x display-1 text-muted"></i>
                                            <h5 class="text-muted mt-3">هیچ تکلیفی یافت نشد</h5>
                                            <p class="text-muted">برای این دانش‌آموز تکلیفی ایجاد نشده است.</p>
                                            <a href="#createHomeworkForm" class="btn btn-primary mt-3 btn-action">
                                                <i class="bi bi-plus-circle"></i> ایجاد تکلیف جدید
                                            </a>
                                        </div>
                                    <?php else: ?>
                                        <?php while ($homework = $homeworks->fetch_assoc()): 
                                            $deadline_jalali = convert_gregorian_to_jalali($homework['deadline']);
                                            $is_past_deadline = strtotime($homework['deadline']) < time();
                                            $has_grade = !is_null($homework['grade']);
                                            $progress_updates = !empty($homework['progress_updates']) ? json_decode($homework['progress_updates'], true) : [];
                                            $current_status = $homework['status'] ?? 'active';
                                        ?>
                                            <div class="homework-card card mb-4" id="homework-<?php echo $homework['id']; ?>">
                                                <div class="card-header d-flex justify-content-between align-items-center 
                                                    <?php echo $has_grade ? 'bg-success' : ($is_past_deadline ? 'bg-warning' : 'bg-info'); ?> text-white py-3">
                                                    <h6 class="mb-0">
                                                        <i class="bi bi-journal-text"></i>
                                                        <?php echo htmlspecialchars($homework['title']); ?>
                                                    </h6>
                                                    <span class="badge bg-light text-dark badge-status">
                                                        <?php echo $has_grade ? 'نمره داده شده' : ($is_past_deadline ? 'گذشته از مهلت' : 'فعال'); ?>
                                                        <?php if ($current_status === 'inactive'): ?>
                                                            <span class="badge bg-secondary ms-1">غیرفعال</span>
                                                        <?php endif; ?>
                                                    </span>
                                                </div>
                                                <div class="card-body">
                                                    <div class="row mb-3">
                                                        <div class="col-md-6">
                                                            <strong><i class="bi bi-person"></i> دانش‌آموز:</strong> 
                                                            <?php echo htmlspecialchars($homework['student_name'] . ' (' . $homework['student_code'] . ')'); ?>
                                                        </div>
                                                        <div class="col-md-6">
                                                            <strong><i class="bi bi-clock"></i> مهلت تحویل:</strong> 
                                                            <?php echo $deadline_jalali; ?>
                                                            <?php if ($is_past_deadline): ?>
                                                                <span class="badge bg-danger ms-2">منقضی شده</span>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                    
                                                    <p class="mb-3">
                                                        <strong><i class="bi bi-card-text"></i> توضیحات:</strong> 
                                                        <?php echo nl2br(htmlspecialchars($homework['description'])); ?>
                                                    </p>
                                                    
                                                    <!-- تاریخچه پیشرفت -->
                                                    <?php if (!empty($progress_updates)): ?>
                                                        <div class="progress-history">
                                                            <h6 class="text-primary mb-3">
                                                                <i class="bi bi-graph-up"></i> تاریخچه پیشرفت
                                                                <span class="badge bg-primary"><?php echo count($progress_updates); ?> گزارش</span>
                                                            </h6>
                                                            <?php foreach (array_slice($progress_updates, -3) as $index => $progress): ?>
                                                                <div class="progress-item">
                                                                    <div class="d-flex justify-content-between align-items-start">
                                                                        <small class="text-muted">
                                                                            <i class="bi bi-calendar"></i>
                                                                            <?php echo convert_gregorian_to_jalali($progress['timestamp']); ?>
                                                                        </small>
                                                                        <span class="badge bg-secondary">#<?php echo $index + 1; ?></span>
                                                                    </div>
                                                                    <div class="mt-2 p-2 bg-white rounded"><?php echo htmlspecialchars($progress['progress']); ?></div>
                                                                </div>
                                                            <?php endforeach; ?>
                                                            <?php if (count($progress_updates) > 3): ?>
                                                                <div class="text-center mt-3">
                                                                    <a href="get_homework_progress.php?homework_id=<?php echo $homework['id']; ?>" 
                                                                       target="_blank" class="btn btn-outline-primary btn-sm btn-action">
                                                                        <i class="bi bi-eye"></i> مشاهده تمام گزارش‌ها (<?php echo count($progress_updates); ?>)
                                                                    </a>
                                                                </div>
                                                            <?php endif; ?>
                                                        </div>
                                                    <?php endif; ?>
                                                    
                                                    <!-- فرم ثبت نمره -->
                                                    <?php if ($is_past_deadline && !$has_grade): ?>
                                                        <form method="post" class="mt-3 p-3 bg-light rounded border">
                                                            <input type="hidden" name="homework_id" value="<?php echo $homework['id']; ?>">
                                                            <h6 class="text-success mb-3">
                                                                <i class="bi bi-star"></i> ثبت نمره
                                                            </h6>
                                                            <div class="row g-2 align-items-end">
                                                                <div class="col-md-4">
                                                                    <label class="form-label">نمره (0-20)</label>
                                                                    <input type="number" name="grade" class="form-control" 
                                                                           min="0" max="20" placeholder="نمره" required>
                                                                </div>
                                                                <div class="col-md-6">
                                                                    <label class="form-label">نظر معلم</label>
                                                                    <input type="text" name="comment" class="form-control" 
                                                                           placeholder="نظر معلم (اختیاری)">
                                                                </div>
                                                                <div class="col-md-2">
                                                                    <button type="submit" name="submit_grade" class="btn btn-success w-100 h-100 homework-form-btn">
                                                                        <i class="bi bi-check-lg"></i> ثبت
                                                                    </button>
                                                                </div>
                                                            </div>
                                                        </form>
                                                    <?php elseif ($has_grade): ?>
                                                        <div class="alert alert-success mt-3">
                                                            <h6 class="mb-3">
                                                                <i class="bi bi-star-fill"></i> نمره ثبت شده
                                                            </h6>
                                                            <div class="d-flex justify-content-between align-items-center">
                                                                <div>
                                                                    <strong class="fs-5 text-success">نمره: <?php echo $homework['grade']; ?></strong>
                                                                    <?php if (!empty($homework['grade_comment'])): ?>
                                                                        <br><em class="text-muted mt-1 d-block"><?php echo htmlspecialchars($homework['grade_comment']); ?></em>
                                                                    <?php endif; ?>
                                                                </div>
                                                                <small class="text-muted">
                                                                    <i class="bi bi-clock"></i>
                                                                    <?php echo convert_gregorian_to_jalali($homework['graded_at']); ?>
                                                                </small>
                                                            </div>
                                                        </div>
                                                    <?php endif; ?>
                                                    
                                                    <!-- دکمه‌های عملیات -->
                                                    <div class="homework-actions">
                                                        <!-- دکمه ویرایش -->
                                                        <button type="button" class="btn btn-warning btn-sm homework-form-btn edit-btn" 
                                                                onclick="openEditPopup(<?php echo $homework['id']; ?>)">
                                                            <i class="bi bi-pencil"></i> ویرایش
                                                        </button>
                                                        
                                                        <!-- دکمه حذف -->
                                                        <form method="post" class="delete-form" onsubmit="return confirmDelete(<?php echo $homework['id']; ?>, '<?php echo addslashes($homework['title']); ?>')">
                                                            <input type="hidden" name="homework_id" value="<?php echo $homework['id']; ?>">
                                                            <button type="submit" name="delete_homework" class="btn btn-danger btn-sm homework-form-btn">
                                                                <i class="bi bi-trash"></i> حذف
                                                            </button>
                                                        </form>
                                                        
                                                        <!-- دکمه فعال/غیرفعال -->
                                                        <form method="post" class="delete-form">
                                                            <input type="hidden" name="homework_id" value="<?php echo $homework['id']; ?>">
                                                            <input type="hidden" name="current_status" value="<?php echo $current_status; ?>">
                                                            <button type="submit" name="toggle_homework_status" class="btn btn-<?php echo $current_status == 'active' ? 'secondary' : 'success'; ?> btn-sm homework-form-btn">
                                                                <i class="bi bi-<?php echo $current_status == 'active' ? 'pause' : 'play'; ?>"></i>
                                                                <?php echo $current_status == 'active' ? 'غیرفعال' : 'فعال'; ?>
                                                            </button>
                                                        </form>
                                                        
                                                        <!-- سایر دکمه‌ها -->
                                                        <a href="homework_progress.php?student_id=<?php echo $homework['student_id']; ?>" 
                                                           class="btn btn-info btn-sm homework-form-btn">
                                                            <i class="bi bi-graph-up"></i> پیگیری پیشرفت
                                                        </a>
                                                        
                                                        <?php if (!empty($progress_updates)): ?>
                                                            <a href="get_homework_progress.php?homework_id=<?php echo $homework['id']; ?>" 
                                                               target="_blank" class="btn btn-secondary btn-sm homework-form-btn">
                                                                <i class="bi bi-eye"></i> مشاهده جزئیات
                                                            </a>
                                                        <?php endif; ?>
                                                        
                                                        <a href="admin_messages.php?student_id=<?php echo $homework['student_id']; ?>" 
                                                           class="btn btn-outline-primary btn-sm homework-form-btn">
                                                            <i class="bi bi-chat"></i> ارسال پیام
                                                        </a>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endwhile; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- پاپ‌آپ فیکس برای ویرایش تکلیف -->
    <div class="custom-popup-overlay" id="editPopupOverlay" onclick="closeEditPopup()"></div>
    
    <div class="custom-popup" id="editPopup">
        <div class="custom-popup-header">
            <h5 class="mb-0">
                <i class="bi bi-pencil"></i> ویرایش تکلیف
            </h5>
            <button type="button" class="close-popup" onclick="closeEditPopup()">
                <i class="bi bi-x"></i>
            </button>
        </div>
        <div class="custom-popup-body">
            <form method="post" id="editHomeworkForm">
                <input type="hidden" name="homework_id" id="popupHomeworkId">
                <div class="mb-3">
                    <label class="form-label">عنوان تکلیف</label>
                    <input type="text" name="title" id="popupTitle" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">توضیحات تکلیف</label>
                    <textarea name="description" id="popupDescription" class="form-control" rows="5" required></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label">مهلت تحویل</label>
                    <input type="text" name="deadline" id="popupDeadline" 
                           class="form-control persian-datepicker-edit" 
                           required readonly
                           style="background-color: white; cursor: pointer;">
                    <small class="form-text text-muted">برای تغییر تاریخ کلیک کنید</small>
                </div>
            </form>
        </div>
        <div class="custom-popup-footer">
            <button type="button" class="btn btn-secondary me-2" onclick="closeEditPopup()">
                <i class="bi bi-x-circle"></i> انصراف
            </button>
            <button type="submit" form="editHomeworkForm" name="edit_homework" class="btn btn-primary">
                <i class="bi bi-check-lg"></i> ذخیره تغییرات
            </button>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://unpkg.com/persian-date@1.1.0/dist/persian-date.min.js"></script>
    <script src="https://unpkg.com/persian-datepicker@1.2.0/dist/js/persian-datepicker.min.js"></script>
    
    <script>
    // داده‌های تکالیف برای پاپ‌آپ
    const homeworkData = <?php echo json_encode($homeworks_data, JSON_UNESCAPED_UNICODE); ?>;

    // تابع باز کردن پاپ‌آپ ویرایش
    function openEditPopup(homeworkId) {
        console.log('Opening edit popup for homework:', homeworkId);
        const data = homeworkData[homeworkId];
        if (!data) {
            alert('داده‌های تکلیف یافت نشد!');
            return;
        }

        // پر کردن فرم با داده‌ها
        document.getElementById('popupHomeworkId').value = homeworkId;
        document.getElementById('popupTitle').value = data.title;
        document.getElementById('popupDescription').value = data.description;
        document.getElementById('popupDeadline').value = data.deadline;

        // نمایش پاپ‌آپ
        document.getElementById('editPopupOverlay').classList.add('active');
        document.getElementById('editPopup').classList.add('active');
        
        // غیرفعال کردن اسکرول body
        document.body.style.overflow = 'hidden';
        
        // فعال کردن تقویم برای فیلد تاریخ
        initDatepicker();
    }

    function closeEditPopup() {
        document.getElementById('editPopupOverlay').classList.remove('active');
        document.getElementById('editPopup').classList.remove('active');
        document.body.style.overflow = 'auto';
    }

    // تابع تأیید حذف
    function confirmDelete(homeworkId, title) {
        return confirm(`آیا از حذف تکلیف "${title}" مطمئن هستید؟`);
    }

    function initDatepicker() {
        // غیرفعال کردن قبلی‌ها
        if ($.fn.pDatepicker) {
            $(".persian-datepicker-edit").pDatepicker('destroy');
        }
        
        // فعال کردن تقویم جدید
        $(".persian-datepicker-edit").pDatepicker({
            format: 'YYYY/MM/DD HH:mm',
            timePicker: {
                enabled: true,
                meridiem: {
                    enabled: true
                }
            },
            initialValue: false,
            toolbox: {
                calendarSwitch: {
                    enabled: false
                }
            },
            onSelect: function() {
                console.log('تاریخ ویرایش انتخاب شد:', $(this).val());
            }
        });
    }

    $(document).ready(function() {
        // فعال کردن تقویم شمسی برای ایجاد تکلیف
        $("#homework_deadline").pDatepicker({
            format: 'YYYY/MM/DD HH:mm',
            timePicker: {
                enabled: true,
                meridiem: {
                    enabled: true
                }
            },
            initialValue: false,
            toolbox: {
                calendarSwitch: {
                    enabled: false
                }
            },
            onSelect: function() {
                console.log('تاریخ ایجاد انتخاب شد:', $(this).val());
                validateDate($(this).val());
            }
        });

        // فعال کردن کلیک روی inputهای تاریخ
        $('.persian-datepicker').on('click', function() {
            $(this).pDatepicker('show');
        });

        // اعتبارسنجی فرم ایجاد تکلیف
        $('#createHomeworkForm').on('submit', function(e) {
            const deadline = $('#homework_deadline').val();
            if (!deadline) {
                e.preventDefault();
                showAlert('لطفاً تاریخ مهلت تحویل را انتخاب کنید.', 'warning');
                $('#homework_deadline').focus();
                return;
            }
            
            if (!validateDate(deadline)) {
                e.preventDefault();
                showAlert('تاریخ انتخاب شده معتبر نیست. لطفاً از تقویم استفاده کنید.', 'error');
                $('#homework_deadline').focus();
            }
        });

        // اسکرول به فرم ایجاد تکلیف
        $('a[href="#createHomeworkForm"]').on('click', function(e) {
            e.preventDefault();
            $('html, body').animate({
                scrollTop: $('#createHomeworkForm').offset().top - 100
            }, 500);
        });

        // بهبود فیلتر
        $('#student_filter').on('change', function() {
            if (this.value) {
                $('#filterForm').submit();
            }
        });
    });

    // تابع اعتبارسنجی تاریخ
    function validateDate(dateString) {
        if (!dateString) return false;
        
        const englishDate = dateString.replace(/[۰-۹]/g, function(d) {
            return String.fromCharCode(d.charCodeAt(0) - 1728);
        });
        
        const patterns = [
            /^\d{4}\/\d{2}\/\d{2} \d{2}:\d{2}$/,
            /^\d{4}\/\d{1,2}\/\d{1,2} \d{1,2}:\d{2}$/,
            /^\d{4}\/\d{2}\/\d{2}$/,
            /^\d{4}\/\d{1,2}\/\d{1,2}$/
        ];
        
        for (let pattern of patterns) {
            if (pattern.test(englishDate)) {
                return true;
            }
        }
        
        return false;
    }

    // تابع برای نمایش هشدارهای زیبا
    function showAlert(message, type = 'info') {
        const alertClass = {
            'success': 'alert-success',
            'error': 'alert-danger',
            'warning': 'alert-warning',
            'info': 'alert-info'
        }[type] || 'alert-info';

        const iconClass = {
            'success': 'check-circle',
            'error': 'exclamation-triangle',
            'warning': 'exclamation-triangle',
            'info': 'info-circle'
        }[type] || 'info-circle';

        const alertHTML = `
            <div class="alert ${alertClass} alert-dismissible fade show d-flex align-items-center">
                <i class="bi bi-${iconClass}-fill me-2"></i>
                <div class="flex-grow-1">${message}</div>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        `;
        
        $('.card-body').prepend(alertHTML);
        
        setTimeout(() => {
            $('.alert').alert('close');
        }, 5000);
    }
    </script>
</body>
</html>
<?php ob_end_flush(); ?>