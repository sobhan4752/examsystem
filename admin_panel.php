<?php
// File: admin_panel.php
ob_start();
session_start();

// بررسی اگر توابع قبلاً تعریف نشده باشند
if (!function_exists('get_db_connection')) {
    require 'db_connect.php';
}

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit;
}

// تعیین تب فعال
$active_tab = isset($_GET['tab']) ? $_GET['tab'] : 'dashboard';

// مدیریت افزودن دانش‌آموز
if (isset($_POST['add_student'])) {
    if (!validate_csrf_token($_POST['csrf_token'])) die("CSRF invalid");
    $code = filter_input(INPUT_POST, 'student_code', FILTER_SANITIZE_STRING);
    $name = filter_input(INPUT_POST, 'student_name', FILTER_SANITIZE_STRING);
    $password = password_hash(filter_input(INPUT_POST, 'student_pass', FILTER_SANITIZE_STRING), PASSWORD_BCRYPT);

    $conn = get_db_connection();
    $check = $conn->prepare("SELECT id FROM users WHERE code = ?");
    $check->bind_param("s", $code);
    $check->execute();
    if ($check->get_result()->num_rows > 0) {
        $_SESSION['error'] = 'کد دانش‌آموزی تکراری است';
    } else {
        $stmt = $conn->prepare("INSERT INTO users (code, password, name, role) VALUES (?, ?, ?, 'student')");
        $stmt->bind_param("sss", $code, $password, $name);
        $stmt->execute();
        log_activity($_SESSION['admin_id'], "Added student", "Code: $code");
        $_SESSION['success'] = 'دانش‌آموز با موفقیت اضافه شد';
        $stmt->close();
    }
    $check->close();
    $conn->close();
    header("Location: " . $_SERVER['PHP_SELF'] . "?tab=students");
    exit;
}

// مدیریت افزودن آزمون
if (isset($_POST['add_exam'])) {
    if (!validate_csrf_token($_POST['csrf_token'])) die("CSRF invalid");
    $name = filter_input(INPUT_POST, 'exam_name', FILTER_SANITIZE_STRING);
    $jalali_date = filter_input(INPUT_POST, 'jalali_date', FILTER_SANITIZE_STRING);
    
    // تبدیل اعداد فارسی به انگلیسی
    $jalali_date = str_replace(['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'], 
                               ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], $jalali_date);
    
    // الگوی بهبود یافته برای تاریخ شمسی
    if (!preg_match("/^\d{4}\/\d{1,2}\/\d{1,2}$/", $jalali_date)) {
        $_SESSION['error'] = 'فرمت تاریخ شمسی نامعتبر است. فرمت صحیح: 1403/01/15';
    } else {
        list($year, $month, $day) = explode('/', $jalali_date);
        
        // بررسی معتبر بودن تاریخ
        if ($year < 1300 || $year > 1500 || $month < 1 || $month > 12 || $day < 1 || $day > 31) {
            $_SESSION['error'] = 'تاریخ شمسی وارد شده معتبر نیست.';
        } else {
            $conn = get_db_connection();
            $stmt = $conn->prepare("INSERT INTO exams (name, jalali_date) VALUES (?, ?)");
            $stmt->bind_param("ss", $name, $jalali_date);
            if ($stmt->execute()) {
                log_activity($_SESSION['admin_id'], "Added exam", "Name: $name");
                $_SESSION['success'] = 'آزمون با موفقیت اضافه شد';
            } else {
                $_SESSION['error'] = 'خطا در افزودن آزمون: ' . $stmt->error;
            }
            $stmt->close();
            $conn->close();
        }
    }
    header("Location: " . $_SERVER['PHP_SELF'] . "?tab=exams");
    exit;
}

// مدیریت افزودن درس
if (isset($_POST['add_lesson'])) {
    if (!validate_csrf_token($_POST['csrf_token'])) die("CSRF invalid");
    $name = filter_input(INPUT_POST, 'lesson_name', FILTER_SANITIZE_STRING);
    $total = intval($_POST['total_questions']);

    $conn = get_db_connection();
    $stmt = $conn->prepare("INSERT INTO lessons (name, total_questions) VALUES (?, ?)");
    $stmt->bind_param("si", $name, $total);
    $stmt->execute();
    log_activity($_SESSION['admin_id'], "Added lesson", "Name: $name");
    $_SESSION['success'] = 'درس با موفقیت اضافه شد';
    $stmt->close();
    $conn->close();
    header("Location: " . $_SERVER['PHP_SELF'] . "?tab=lessons");
    exit;
}

// مدیریت ویرایش درس
if (isset($_POST['edit_lesson'])) {
    if (!validate_csrf_token($_POST['csrf_token'])) die("CSRF invalid");
    $id = intval($_POST['lesson_id']);
    $total = intval($_POST['total_questions']);
    
    $conn = get_db_connection();
    $stmt = $conn->prepare("UPDATE lessons SET total_questions = ? WHERE id = ?");
    $stmt->bind_param("ii", $total, $id);
    $stmt->execute();
    log_activity($_SESSION['admin_id'], "Edited lesson", "ID: $id, Total Questions: $total");
    $_SESSION['success'] = 'درس با موفقیت ویرایش شد';
    $stmt->close();
    $conn->close();
    header("Location: " . $_SERVER['PHP_SELF'] . "?tab=lessons");
    exit;
}

// مدیریت حذف درس
if (isset($_GET['delete_lesson'])) {
    if (!validate_csrf_token($_GET['csrf_token'] ?? '')) die("CSRF invalid");
    $id = intval($_GET['delete_lesson']);
    
    $conn = get_db_connection();
    $stmt = $conn->prepare("DELETE FROM lessons WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    log_activity($_SESSION['admin_id'], "Deleted lesson", "ID: $id");
    $_SESSION['success'] = 'درس با موفقیت حذف شد';
    $stmt->close();
    $conn->close();
    header("Location: " . $_SERVER['PHP_SELF'] . "?tab=lessons");
    exit;
}

// مدیریت آپدیت ضریب درس
if (isset($_POST['update_coefficient'])) {
    if (!validate_csrf_token($_POST['csrf_token'])) die("CSRF invalid");
    $lesson_id = intval($_POST['lesson_id']);
    $coefficient = floatval($_POST['coefficient']);
    
    $conn = get_db_connection();
    $stmt = $conn->prepare("UPDATE lessons SET coefficient = ? WHERE id = ?");
    $stmt->bind_param("di", $coefficient, $lesson_id);
    if ($stmt->execute()) {
        log_activity($_SESSION['admin_id'], "Updated lesson coefficient", "Lesson ID: $lesson_id, Coefficient: $coefficient");
        $_SESSION['success'] = "ضریب درس با موفقیت بروزرسانی شد";
    } else {
        $_SESSION['error'] = "خطا در بروزرسانی ضریب درس";
    }
    $stmt->close();
    $conn->close();
    header("Location: " . $_SERVER['PHP_SELF'] . "?tab=coefficients");
    exit;
}

// مدیریت وضعیت آزمون - اصلاح شده
if (isset($_POST['update_exam_status'])) {
    if (!validate_csrf_token($_POST['csrf_token'])) die("CSRF invalid");
    $id = intval($_POST['exam_id']);
    $status = $_POST['status'];
    
    $conn = get_db_connection();
    $stmt = $conn->prepare("UPDATE exams SET status = ? WHERE id = ?");
    $stmt->bind_param("si", $status, $id);
    if ($stmt->execute()) {
        log_activity($_SESSION['admin_id'], "Updated exam status", "ID: $id, Status: $status");
        $_SESSION['success'] = 'وضعیت آزمون بروزرسانی شد';
    } else {
        $_SESSION['error'] = 'خطا در بروزرسانی وضعیت آزمون';
    }
    $stmt->close();
    $conn->close();
    header("Location: " . $_SERVER['PHP_SELF'] . "?tab=exams");
    exit;
}

// تأیید تمام نمرات
if (isset($_POST['approve_all_scores'])) {
    if (!validate_csrf_token($_POST['csrf_token'])) die("CSRF invalid");
    
    $conn = get_db_connection();
    $stmt = $conn->prepare("UPDATE scores SET approved = 1 WHERE approved = 0");
    $stmt->execute();
    $affected_rows = $stmt->affected_rows;
    log_activity($_SESSION['admin_id'], "Approved all pending scores", "Rows affected: $affected_rows");
    $stmt->close();
    $conn->close();
    
    $_SESSION['success'] = "تمام نمرات در انتظار تأیید شدند.";
    header("Location: " . $_SERVER['PHP_SELF'] . "?tab=scores");
    exit;
}

// تأیید نمره تکی
if (isset($_GET['approve_score'])) {
    if (!validate_csrf_token($_GET['csrf_token'] ?? '')) die("CSRF invalid");
    $id = intval($_GET['approve_score']);
    
    $conn = get_db_connection();
    $stmt = $conn->prepare("UPDATE scores SET approved = 1 WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    log_activity($_SESSION['admin_id'], "Approved score", "ID: $id");
    $_SESSION['success'] = 'نمره با موفقیت تأیید شد';
    $stmt->close();
    $conn->close();
    header("Location: " . $_SERVER['PHP_SELF'] . "?tab=scores");
    exit;
}

// مدیریت درخواست‌های ویرایش
if (isset($_GET['approve_request'])) {
    if (!validate_csrf_token($_GET['csrf_token'] ?? '')) die("CSRF invalid");
    $id = intval($_GET['approve_request']);
    
    $conn = get_db_connection();
    $stmt = $conn->prepare("UPDATE edit_requests SET status = 'approved' WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    log_activity($_SESSION['admin_id'], "Approved edit request", "ID: $id");
    $_SESSION['success'] = 'درخواست ویرایش تأیید شد';
    $stmt->close();
    $conn->close();
    header("Location: " . $_SERVER['PHP_SELF'] . "?tab=edit_requests");
    exit;
}

if (isset($_GET['reject_request'])) {
    if (!validate_csrf_token($_GET['csrf_token'] ?? '')) die("CSRF invalid");
    $id = intval($_GET['reject_request']);
    
    $conn = get_db_connection();
    $stmt = $conn->prepare("UPDATE edit_requests SET status = 'rejected' WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    log_activity($_SESSION['admin_id'], "Rejected edit request", "ID: $id");
    $_SESSION['success'] = 'درخواست ویرایش رد شد';
    $stmt->close();
    $conn->close();
    header("Location: " . $_SERVER['PHP_SELF'] . "?tab=edit_requests");
    exit;
}

// محاسبه مجدد کارنامه‌ها
if (isset($_POST['recalculate_all_scores'])) {
    if (!validate_csrf_token($_POST['csrf_token'])) die("CSRF invalid");
    
    $conn = get_db_connection();
    $updated_count = 0;
    
    // دریافت تمام نمرات تأیید شده
    $scores_query = $conn->query("
        SELECT s.id, s.correct, s.wrong, s.unanswered, l.total_questions, l.coefficient 
        FROM scores s 
        JOIN lessons l ON s.lesson_id = l.id 
        WHERE s.approved = 1
    ");
    
    while ($score = $scores_query->fetch_assoc()) {
        // محاسبه درصد
        $total_questions = $score['total_questions'];
        $correct = $score['correct'];
        $wrong = $score['wrong'];
        
        $percent = ($total_questions > 0) ? (($correct - ($wrong / 3)) / $total_questions) * 100 : 0;
        $percent = round($percent, 2);
        
        // محاسبه تراز با ضریب
        $traz = calculate_traz_with_coefficient($percent, $score['coefficient']);
        $traz = round($traz, 0);
        
        // آپدیت در دیتابیس
        $update_stmt = $conn->prepare("UPDATE scores SET percent = ?, traz = ? WHERE id = ?");
        $update_stmt->bind_param("ddi", $percent, $traz, $score['id']);
        if ($update_stmt->execute()) {
            $updated_count++;
        }
        $update_stmt->close();
    }
    
    log_activity($_SESSION['admin_id'], "Recalculated all scores", "Updated: $updated_count scores");
    $conn->close();
    
    $_SESSION['success'] = "محاسبه مجدد انجام شد. تعداد $updated_count نمره بروزرسانی شد.";
    header("Location: " . $_SERVER['PHP_SELF'] . "?tab=reports");
    exit;
}

// دریافت داده‌ها برای نمایش
$conn = get_db_connection();
$students = $conn->query("SELECT * FROM users WHERE role = 'student' ORDER BY name");
$lessons = $conn->query("SELECT * FROM lessons ORDER BY name");
$exams = $conn->query("SELECT * FROM exams ORDER BY jalali_date DESC");
$pending_scores = $conn->query("SELECT s.*, u.name AS student, e.name AS exam, l.name AS lesson FROM scores s JOIN users u ON s.user_id = u.id JOIN exams e ON s.exam_id = e.id JOIN lessons l ON s.lesson_id = l.id WHERE s.approved = 0 ORDER BY u.name");
$edit_requests = $conn->query("SELECT r.*, u.name AS student, e.name AS exam FROM edit_requests r JOIN users u ON r.user_id = u.id JOIN exams e ON r.exam_id = e.id WHERE r.status = 'pending' ORDER BY r.requested_at");
$logs = $conn->query("SELECT l.*, u.name AS user_name FROM logs l LEFT JOIN users u ON l.user_id = u.id ORDER BY l.logged_at DESC LIMIT 50");

// آمار سریع
$stats = [
    'students' => $students->num_rows,
    'exams' => $exams->num_rows,
    'lessons' => $lessons->num_rows,
    'pending_scores' => $pending_scores->num_rows,
    'edit_requests' => $edit_requests->num_rows
];

// نمایش پیام‌های موفقیت یا خطا
$success_message = '';
$error_message = '';
if (isset($_SESSION['success'])) {
    $success_message = $_SESSION['success'];
    unset($_SESSION['success']);
}
if (isset($_SESSION['error'])) {
    $error_message = $_SESSION['error'];
    unset($_SESSION['error']);
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>پنل مدیریت - سیستم آزمون</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="style.css" rel="stylesheet">
    <link href="https://unpkg.com/persian-datepicker@1.2.0/dist/css/persian-datepicker.min.css" rel="stylesheet">
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://unpkg.com/persian-date@1.1.0/dist/persian-date.min.js"></script>
<script src="https://unpkg.com/persian-datepicker@1.2.0/dist/js/persian-datepicker.min.js"></script>
    <style>
        .sidebar {
            width: 280px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            transition: all 0.3s;
            z-index: 1000;
        }
        .persian-date-input {
    background-color: white !important;
    cursor: pointer !important;
}
.pdp-icon {
    margin-left: 5px;
}
        .main-content {
            margin-right: 280px;
            padding: 20px;
            transition: all 0.3s;
        }
        .sidebar-header {
            padding: 20px;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        .sidebar-nav {
            padding: 10px 0;
        }
        .nav-link {
            color: rgba(255,255,255,0.8);
            padding: 12px 20px;
            border: none;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .nav-link:hover, .nav-link.active {
            background: rgba(255,255,255,0.1);
            color: white;
        }
        .nav-link i {
            width: 20px;
            text-align: center;
        }
        .stats-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            position: relative;
            overflow: hidden;
        }
        .stats-number {
            font-size: 2rem;
            font-weight: bold;
            margin-bottom: 5px;
        }
        .stats-label {
            color: black;
            font-size: 0.9rem;
        }
        /* استایل گروه‌های سایدبار */
.sidebar-group {
    margin-bottom: 5px;
}

.sidebar-group-header {
    padding: 12px 20px;
    color: rgba(255, 255, 255, 0.8);
    cursor: pointer;
    display: flex;
    align-items: center;
    gap: 10px;
    transition: all 0.3s;
    border-left: 3px solid transparent;
}

.sidebar-group-header:hover {
    background: rgba(255, 255, 255, 0.1);
    color: white;
}

.sidebar-group-header.active {
    background: rgba(255, 255, 255, 0.15);
    color: white;
    border-left: 3px solid #fff;
}

.sidebar-group-header .group-icon {
    transition: transform 0.3s;
    font-size: 0.8rem;
}

.sidebar-group-header.active .group-icon {
    transform: rotate(90deg);
}

.sidebar-group-items {
    max-height: 0;
    overflow: hidden;
    transition: max-height 0.3s ease-out;
}

.sidebar-group-items.show {
    max-height: 500px;
    transition: max-height 0.5s ease-in;
}

.sidebar-group-items .nav-link {
    padding-right: 40px;
    padding-left: 20px;
    border-left: 3px solid transparent;
}

.sidebar-group-items .nav-link.active {
    border-left: 3px solid #fff;
    background: rgba(255, 255, 255, 0.1);
}
        .stats-card i {
            position: absolute;
            bottom: 10px;
            left: 10px;
            opacity: 0.1;
            font-size: 3rem;
        }
        .content-header {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .hamburger-menu {
            display: none;
            background: none;
            border: none;
            font-size: 1.5rem;
            color: #6c757d;
        }
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }
            .sidebar.active {
                transform: translateX(0);
            }
            .main-content {
                margin-right: 0;
            }
            .hamburger-menu {
                display: block;
            }
        }
        .tab-content {
            min-height: 500px;
        }
        .card-hover {
            transition: transform 0.3s, box-shadow 0.3s;
        }
        .card-hover:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
        }
    </style>
</head>
<body>
<!-- سایدبار -->
<div class="sidebar">
    <div class="sidebar-header">
        <h3>🎓 پنل مدیریت</h3>
        <small class="text-white-50">دبیرستان فرهنگ جیرفت</small>
    </div>
    
    <nav class="sidebar-nav">
        <!-- داشبورد -->
        <a href="?tab=dashboard" class="nav-link <?php echo $active_tab == 'dashboard' ? 'active' : ''; ?>">
            <i class="bi bi-speedometer2"></i>
            <span>داشبورد</span>
        </a>
        
        <!-- مدیریت دانش آموزان -->
        <a href="?tab=students" class="nav-link <?php echo $active_tab == 'students' ? 'active' : ''; ?>">
            <i class="bi bi-people"></i>
            <span>مدیریت دانش‌آموزان</span>
        </a>
        
        <!-- بخش آزمون -->
        <div class="sidebar-group">
            <div class="sidebar-group-header <?php echo in_array($active_tab, ['exams', 'exam_participants', 'exam_lessons_view', 'scores', 'edit_requests']) ? 'active' : ''; ?>" 
                 onclick="toggleSidebarGroup(this)">
                <i class="bi bi-chevron-right group-icon"></i>
                <span><i class="bi bi-journal-text me-2"></i>بخش آزمون</span>
            </div>
            <div class="sidebar-group-items <?php echo in_array($active_tab, ['exams', 'exam_participants', 'exam_lessons_view', 'scores', 'edit_requests']) ? 'show' : ''; ?>">
                <a href="?tab=exams" class="nav-link <?php echo $active_tab == 'exams' ? 'active' : ''; ?>">
                    <i class="bi bi-journal-text"></i>
                    <span>مدیریت آزمون‌ها</span>
                </a>
                
                <a href="?tab=exam_participants" class="nav-link <?php echo $active_tab == 'exam_participants' ? 'active' : ''; ?>">
                    <i class="bi bi-person-check"></i>
                    <span>شرکت‌کنندگان آزمون</span>
                </a>
                
                <a href="?tab=exam_lessons_view" class="nav-link <?php echo $active_tab == 'exam_lessons_view' ? 'active' : ''; ?>">
                    <i class="bi bi-journal-bookmark"></i>
                    <span>دروس آزمون‌ها</span>
                </a>
                <a href="?tab=exam_files" class="nav-link <?php echo $active_tab == 'exam_files' ? 'active' : ''; ?>">
    <i class="bi bi-cloud-upload"></i>
    <span>مدیریت فایل‌های آزمون</span>
</a>

                <a href="?tab=scores" class="nav-link <?php echo $active_tab == 'scores' ? 'active' : ''; ?>">
                    <i class="bi bi-check-circle"></i>
                    <span>تأیید نتایج</span>
                    <?php if ($stats['pending_scores'] > 0): ?>
                        <span class="badge bg-warning ms-auto"><?php echo $stats['pending_scores']; ?></span>
                    <?php endif; ?>
                </a>
                
                <a href="?tab=edit_requests" class="nav-link <?php echo $active_tab == 'edit_requests' ? 'active' : ''; ?>">
                    <i class="bi bi-pencil-square"></i>
                    <span>درخواست‌های ویرایش</span>
                    <?php if ($stats['edit_requests'] > 0): ?>
                        <span class="badge bg-warning ms-auto"><?php echo $stats['edit_requests']; ?></span>
                    <?php endif; ?>
                </a>
            </div>
        </div>
        
        <!-- بخش تکالیف -->
        <div class="sidebar-group">
            <div class="sidebar-group-header <?php echo in_array($active_tab, ['homework', 'homework_progress']) ? 'active' : ''; ?>" 
                 onclick="toggleSidebarGroup(this)">
                <i class="bi bi-chevron-right group-icon"></i>
                <span><i class="bi bi-journal-check me-2"></i>بخش تکالیف</span>
            </div>
            <div class="sidebar-group-items <?php echo in_array($active_tab, ['homework', 'homework_progress' , 'bulk_delete_homeworks']) ? 'show' : ''; ?>">
                <a href="?tab=homework" class="nav-link <?php echo $active_tab == 'homework' ? 'active' : ''; ?>">
                    <i class="bi bi-journal-check"></i>
                    <span>سیستم تکالیف</span>
                </a>
                <a href="?tab=homework_progress" class="nav-link <?php echo $active_tab == 'homework_progress' ? 'active' : ''; ?>">
                    <i class="bi bi-graph-up-arrow"></i>
                    <span>پیشرفت تکالیف</span>
                </a>
                <a href="?tab=bulk_delete_homeworks" class="nav-link <?php echo $active_tab == 'bulk_delete_homeworks' ? 'active' : ''; ?>">
                    <i class="bi bi-graph-up-arrow"></i>
                    <span>حذف تکالیف</span>
                </a>
            </div>
        </div>
        
        <!-- بخش کارنامه -->
        <div class="sidebar-group">
            <div class="sidebar-group-header <?php echo in_array($active_tab, ['report_cards', 'overview', 'reports']) ? 'active' : ''; ?>" 
                 onclick="toggleSidebarGroup(this)">
                <i class="bi bi-chevron-right group-icon"></i>
                <span><i class="bi bi-file-earmark-text me-2"></i>بخش کارنامه</span>
            </div>
            <div class="sidebar-group-items <?php echo in_array($active_tab, ['report_cards', 'overview', 'reports']) ? 'show' : ''; ?>">
                <a href="?tab=report_cards" class="nav-link <?php echo $active_tab == 'report_cards' ? 'active' : ''; ?>">
                    <i class="bi bi-file-earmark-text"></i>
                    <span>کارنامه‌ها</span>
                </a>
                
                <a href="?tab=overview" class="nav-link <?php echo $active_tab == 'overview' ? 'active' : ''; ?>">
                    <i class="bi bi-eye"></i>
                    <span>کارنامه اجمالی</span>
                </a>
                
                <a href="?tab=reports" class="nav-link <?php echo $active_tab == 'reports' ? 'active' : ''; ?>">
                    <i class="bi bi-bar-chart"></i>
                    <span>گزارشات و محاسبات</span>
                </a>
            </div>
        </div>
        
        <!-- بخش دروس -->
        <div class="sidebar-group">
            <div class="sidebar-group-header <?php echo in_array($active_tab, ['lessons', 'coefficients']) ? 'active' : ''; ?>" 
                 onclick="toggleSidebarGroup(this)">
                <i class="bi bi-chevron-right group-icon"></i>
                <span><i class="bi bi-book me-2"></i>بخش دروس</span>
            </div>
            <div class="sidebar-group-items <?php echo in_array($active_tab, ['lessons', 'coefficients']) ? 'show' : ''; ?>">
                <a href="?tab=lessons" class="nav-link <?php echo $active_tab == 'lessons' ? 'active' : ''; ?>">
                    <i class="bi bi-book"></i>
                    <span>مدیریت دروس</span>
                </a>
                
                <a href="?tab=coefficients" class="nav-link <?php echo $active_tab == 'coefficients' ? 'active' : ''; ?>">
                    <i class="bi bi-graph-up"></i>
                    <span>مدیریت ضرایب</span>
                </a>
            </div>
        </div>
        
        <!-- پیام‌ها -->
        <a href="?tab=messages" class="nav-link <?php echo $active_tab == 'messages' ? 'active' : ''; ?>">
            <i class="bi bi-chat-dots"></i>
            <span>پیام‌ها</span>
            <?php
            $unread_count = count_unread_messages($_SESSION['admin_id']);
            if ($unread_count > 0): ?>
                <span class="badge bg-danger ms-auto"><?php echo $unread_count; ?></span>
            <?php endif; ?>
        </a>
        
        <!-- بخش مدیریت سیستم -->
        <div class="sidebar-group">
            <div class="sidebar-group-header <?php echo in_array($active_tab, ['backup_restore', 'logs']) ? 'active' : ''; ?>" 
                 onclick="toggleSidebarGroup(this)">
                <i class="bi bi-chevron-right group-icon"></i>
                <span><i class="bi bi-gear me-2"></i>بخش مدیریت سیستم</span>
            </div>
            <div class="sidebar-group-items <?php echo in_array($active_tab, ['backup_restore', 'logs']) ? 'show' : ''; ?>">
                <a href="?tab=backup_restore" class="nav-link <?php echo $active_tab == 'backup_restore' ? 'active' : ''; ?>">
                    <i class="bi bi-cloud-arrow-down"></i>
                    <span>پشتیبان‌گیری و بازگردانی</span>
                </a>
                
                <a href="?tab=logs" class="nav-link <?php echo $active_tab == 'logs' ? 'active' : ''; ?>">
                    <i class="bi bi-clock-history"></i>
                    <span>لاگ فعالیت‌ها</span>
                </a>
            </div>
        </div>
        
        <!-- دکمه‌های پایین -->
        <div class="mt-auto p-3">
            <div class="d-grid gap-2">
                <a href="change_password.php" class="btn btn-outline-light btn-sm">
                    <i class="bi bi-key"></i> تغییر رمز
                </a>
                <a href="logout.php" class="btn btn-danger btn-sm">
                    <i class="bi bi-box-arrow-left"></i> خروج
                </a>
            </div>
        </div>
    </nav>
</div>

    <!-- محتوای اصلی -->
    <div class="main-content">
        <!-- هدر -->
        <header class="content-header">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h4 class="mb-0 text-dark">
                        <?php
                        $titles = [
                            'dashboard' => 'داشبورد مدیریت',
                            'students' => 'مدیریت دانش‌آموزان',
                            'exams' => 'مدیریت آزمون‌ها',
							'exam_participants' => 'َشرکت کنندگان ازمون',
							'exam_lessons_view' => 'دروس آزمون',
							'homework_progress' => 'پیشرفت تکالیف',
							'backup_restore' => 'پشتیبان گیری و بازگردانی',
                            'lessons' => 'مدیریت دروس',
                            'coefficients' => 'مدیریت ضرایب',
							'bulk_delete_homeworks' => 'حذف تکالیف',
							'exam_files' => 'مدیریت فایل‌های آزمون',
                            'scores' => 'تأیید نتایج',
                            'homework' => 'سیستم تکالیف',
                            'messages' => 'سیستم پیام‌رسانی',
                            'edit_requests' => 'درخواست‌های ویرایش',
                            'reports' => 'گزارشات و محاسبات',
                            'report_cards' => 'کارنامه‌ها',
                            'overview' => 'کارنامه اجمالی',
                            'logs' => 'لاگ فعالیت‌ها'
                        ];
                        echo $titles[$active_tab] ?? 'پنل مدیریت';
                        ?>
                    </h4>
                    <small class="text-muted">سیستم مدیریت آزمون دبیرستان فرهنگ جیرفت</small>
                </div>
                <button class="hamburger-menu d-lg-none">
                    <i class="bi bi-list"></i>
                </button>
            </div>
        </header>

        <!-- بدنه محتوا -->
        <div class="content-body">
            <!-- نمایش پیام‌ها -->
            <?php if ($success_message): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="bi bi-check-circle-fill"></i>
                    <?php echo $success_message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($error_message): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    <?php echo $error_message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- محتوای تب‌ها -->
            <div class="tab-content">
                <!-- داشبورد -->
                <div class="tab-pane <?php echo $active_tab == 'dashboard' ? 'show active' : ''; ?>" id="dashboard">
                    <div class="row mb-4">
                        <div class="col-xl-3 col-md-6 mb-4">
                            <div class="stats-card">
                                <div class="stats-number text-primary"><?php echo $stats['students']; ?></div>
                                <div class="stats-label">دانش‌آموز</div>
                                <i class="bi bi-people display-4 text-primary opacity-25"></i>
                            </div>
                        </div>
                        <div class="col-xl-3 col-md-6 mb-4">
                            <div class="stats-card">
                                <div class="stats-number text-success"><?php echo $stats['exams']; ?></div>
                                <div class="stats-label">آزمون فعال</div>
                                <i class="bi bi-journal-text display-4 text-success opacity-25"></i>
                            </div>
                        </div>
                        <div class="col-xl-3 col-md-6 mb-4">
                            <div class="stats-card">
                                <div class="stats-number text-warning"><?php echo $stats['lessons']; ?></div>
                                <div class="stats-label">درس</div>
                                <i class="bi bi-book display-4 text-warning opacity-25"></i>
                            </div>
                        </div>
                        <div class="col-xl-3 col-md-6 mb-4">
                            <div class="stats-card">
                                <div class="stats-number text-info"><?php echo $stats['pending_scores']; ?></div>
                                <div class="stats-label">نمره در انتظار</div>
                                <i class="bi bi-clock display-4 text-info opacity-25"></i>
                            </div>
                        </div>
                    </div>

                    <!-- عملیات سریع -->
                    <div class="row">
                        <div class="col-lg-6 mb-4">
                            <div class="card card-hover">
                                <div class="card-header bg-primary text-white">
                                    <h5 class="mb-0"><i class="bi bi-lightning"></i> عملیات سریع</h5>
                                </div>
                                <div class="card-body">
                                    <div class="row g-2">
                                        <div class="col-md-6">
                                            <a href="?tab=students" class="btn btn-outline-primary w-100 mb-2">
                                                <i class="bi bi-person-plus"></i> افزودن دانش‌آموز
                                            </a>
                                        </div>
                                        <div class="col-md-6">
                                            <a href="?tab=exams" class="btn btn-outline-success w-100 mb-2">
                                                <i class="bi bi-plus-circle"></i> ایجاد آزمون جدید
                                            </a>
                                        </div>
                                        <div class="col-md-6">
                                            <a href="?tab=scores" class="btn btn-outline-warning w-100 mb-2">
                                                <i class="bi bi-check-all"></i> تأیید نمرات
                                            </a>
                                        </div>
                                        <div class="col-md-6">
                                            <a href="?tab=messages" class="btn btn-outline-info w-100 mb-2">
                                                <i class="bi bi-send"></i> ارسال پیام
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-lg-6 mb-4">
                            <div class="card card-hover">
                                <div class="card-header bg-success text-white">
                                    <h5 class="mb-0"><i class="bi bi-graph-up"></i> آمار فوری</h5>
                                </div>
                                <div class="card-body">
                                    <div class="list-group list-group-flush">
                                        <div class="list-group-item d-flex justify-content-between align-items-center">
                                            <span>دانش‌آموزان فعال</span>
                                            <span class="badge bg-primary rounded-pill"><?php echo $stats['students']; ?></span>
                                        </div>
                                        <div class="list-group-item d-flex justify-content-between align-items-center">
                                            <span>آزمون‌های برگزار شده</span>
                                            <span class="badge bg-success rounded-pill"><?php echo $stats['exams']; ?></span>
                                        </div>
                                        <div class="list-group-item d-flex justify-content-between align-items-center">
                                            <span>نمرات در انتظار تأیید</span>
                                            <span class="badge bg-warning rounded-pill"><?php echo $stats['pending_scores']; ?></span>
                                        </div>
                                        <div class="list-group-item d-flex justify-content-between align-items-center">
                                            <span>درخواست‌های ویرایش</span>
                                            <span class="badge bg-danger rounded-pill"><?php echo $stats['edit_requests']; ?></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- بخش مدیریت دانش‌آموزان -->
                <div class="tab-pane <?php echo $active_tab == 'students' ? 'show active' : ''; ?>" id="students">
                    <div class="card mb-4 card-hover">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="bi bi-person-plus"></i> افزودن دانش‌آموز جدید</h5>
                        </div>
                        <div class="card-body">
                            <form method="post" class="mb-4">
                                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <input type="text" name="student_code" placeholder="کد دانش‌آموزی" class="form-control" required>
                                    </div>
                                    <div class="col-md-4">
                                        <input type="text" name="student_name" placeholder="نام دانش‌آموز" class="form-control" required>
                                    </div>
                                    <div class="col-md-4">
                                        <input type="password" name="student_pass" placeholder="رمز عبور" class="form-control" required>
                                    </div>
                                </div>
                                <button type="submit" name="add_student" class="btn btn-primary mt-3">
                                    <i class="bi bi-person-add"></i> افزودن دانش‌آموز
                                </button>
                            </form>

                            <h5 class="card-title"><i class="bi bi-people"></i> لیست دانش‌آموزان</h5>
                            <div class="table-responsive">
                                <table class="table table-striped table-hover">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>نام</th>
                                            <th>کد</th>
                                            <th>تاریخ ایجاد</th>
                                            <th>عملیات</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while ($student = $students->fetch_assoc()): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($student['name']); ?></td>
                                                <td><?php echo htmlspecialchars($student['code']); ?></td>
                                                <td><?php echo $student['created_at']; ?></td>
                                                <td>
                                                    <a href="manage_students.php?student_id=<?php echo $student['id']; ?>" class="btn btn-sm btn-warning">
                                                        <i class="bi bi-pencil"></i> ویرایش
                                                    </a>
                                                    <a href="report_card.php?user_id=<?php echo $student['id']; ?>" 
                                                       class="btn btn-sm btn-info" target="_blank">
                                                       <i class="bi bi-eye"></i> کارنامه
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- بخش مدیریت آزمون‌ها -->
                <div class="tab-pane <?php echo $active_tab == 'exams' ? 'show active' : ''; ?>" id="exams">
                    <div class="card mb-4 card-hover">
                        <div class="card-header bg-success text-white">
                            <h5 class="mb-0"><i class="bi bi-plus-circle"></i> افزودن آزمون جدید</h5>
                        </div>
                        <div class="card-body">
                           <form method="post" class="mb-4">
    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
    <div class="row g-3">
        <div class="col-md-6">
            <input type="text" name="exam_name" placeholder="نام آزمون" class="form-control" required>
        </div>
        <div class="col-md-6">
            <input type="text" name="jalali_date" placeholder="برای انتخاب تاریخ کلیک کنید" 
                   class="form-control persian-date-input" required readonly
                   style="background-color: white; cursor: pointer;">
            <small class="form-text text-muted">تاریخ شمسی آزمون</small>
        </div>
    </div>
    <button type="submit" name="add_exam" class="btn btn-success mt-3">
        <i class="bi bi-check-lg"></i> افزودن آزمون
    </button>
</form>
                            <h5 class="card-title"><i class="bi bi-journal-text"></i> لیست آزمون‌ها</h5>
                            <div class="table-responsive">
                                <table class="table table-striped table-hover">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>نام آزمون</th>
                                            <th>تاریخ</th>
                                            <th>وضعیت</th>
                                            <th>عملیات</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while ($exam = $exams->fetch_assoc()): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($exam['name']); ?></td>
                                                <td><?php echo htmlspecialchars($exam['jalali_date']); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php echo $exam['status'] == 'active' ? 'success' : 'warning'; ?>">
                                                        <?php echo $exam['status'] == 'active' ? 'فعال' : 'غیرفعال'; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="btn-group btn-group-sm" role="group">
                                                        <!-- دکمه فعال/غیرفعال -->
<form method="post" class="d-inline">
    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
    <input type="hidden" name="exam_id" value="<?php echo $exam['id']; ?>">
    <input type="hidden" name="status" value="<?php echo $exam['status'] == 'active' ? 'inactive' : 'active'; ?>">
    <button type="submit" name="update_exam_status" class="btn btn-<?php echo $exam['status'] == 'active' ? 'warning' : 'success'; ?> btn-sm">
        <i class="bi bi-<?php echo $exam['status'] == 'active' ? 'pause' : 'play'; ?>-fill"></i>
        <?php echo $exam['status'] == 'active' ? 'غیرفعال' : 'فعال'; ?>
    </button>
</form>
                                                        
                                                        <!-- دکمه مدیریت دروس -->
                                                        <a href="manage_exam_lessons.php?exam_id=<?php echo $exam['id']; ?>" 
                                                           class="btn btn-info" title="مدیریت دروس">
                                                            <i class="bi bi-book"></i> دروس
                                                        </a>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- بخش مدیریت دروس -->
                <div class="tab-pane <?php echo $active_tab == 'lessons' ? 'show active' : ''; ?>" id="lessons">
                    <div class="card mb-4 card-hover">
                        <div class="card-header bg-warning text-white">
                            <h5 class="mb-0"><i class="bi bi-book"></i> افزودن درس جدید</h5>
                        </div>
                        <div class="card-body">
                            <form method="post" class="mb-4">
                                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <input type="text" name="lesson_name" placeholder="نام درس" class="form-control" required>
                                    </div>
                                    <div class="col-md-6">
                                        <input type="number" name="total_questions" placeholder="تعداد سوالات" class="form-control" required min="1">
                                    </div>
                                </div>
                                <button type="submit" name="add_lesson" class="btn btn-warning mt-3">
                                    <i class="bi bi-plus-lg"></i> افزودن درس
                                </button>
                            </form>

                            <h5 class="card-title"><i class="bi bi-list-ul"></i> لیست دروس</h5>
                            <div class="table-responsive">
                                <table class="table table-striped table-hover">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>نام درس</th>
                                            <th>تعداد سوالات</th>
                                            <th>ویرایش تعداد سوالات</th>
                                            <th>حذف</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $lessons->data_seek(0); while ($lesson = $lessons->fetch_assoc()): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($lesson['name']); ?></td>
                                                <td><?php echo $lesson['total_questions']; ?></td>
                                                <td>
                                                    <form method="post" class="d-inline">
                                                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                                        <input type="hidden" name="lesson_id" value="<?php echo $lesson['id']; ?>">
                                                        <div class="input-group input-group-sm" style="width: 200px;">
                                                            <input type="number" name="total_questions" 
                                                                   value="<?php echo $lesson['total_questions']; ?>" 
                                                                   class="form-control" min="1" required>
                                                            <button type="submit" name="edit_lesson" class="btn btn-primary">
                                                                <i class="bi bi-check"></i>
                                                            </button>
                                                        </div>
                                                    </form>
                                                </td>
                                                <td>
                                                    <a href="?delete_lesson=<?php echo $lesson['id']; ?>&csrf_token=<?php echo generate_csrf_token(); ?>&tab=lessons" 
                                                       class="btn btn-danger btn-sm" 
                                                       onclick="return confirm('آیا از حذف این درس مطمئن هستید؟')">
                                                       <i class="bi bi-trash"></i> حذف
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- بخش مدیریت ضرایب -->
                <div class="tab-pane <?php echo $active_tab == 'coefficients' ? 'show active' : ''; ?>" id="coefficients">
                    <div class="card mb-4 card-hover">
                        <div class="card-header bg-info text-white">
                            <h5 class="mb-0"><i class="bi bi-graph-up"></i> مدیریت ضرایب دروس</h5>
                        </div>
                        <div class="card-body">
                            <?php
                            $conn = get_db_connection();
                            // بررسی وجود جدول lessons
                            $table_check = $conn->query("SHOW TABLES LIKE 'lessons'");
                            if ($table_check->num_rows == 0) {
                                echo '<div class="alert alert-danger">❌ جدول lessons وجود ندارد! لطفاً سیستم را مجدداً نصب کنید.</div>';
                            } else {
                                $lessons = $conn->query("SELECT * FROM lessons ORDER BY name");
                                
                                if ($lessons && $lessons->num_rows > 0): ?>
                                    <div class="table-responsive">
                                        <table class="table table-striped table-hover">
                                            <thead class="table-dark">
                                                <tr>
                                                    <th>نام درس</th>
                                                    <th>تعداد سوالات</th>
                                                    <th>ضریب فعلی</th>
                                                    <th>ضریب جدید</th>
                                                    <th>عملیات</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php while ($lesson = $lessons->fetch_assoc()): ?>
                                                    <tr>
                                                        <td>
                                                            <strong><?php echo htmlspecialchars($lesson['name']); ?></strong>
                                                        </td>
                                                        <td>
                                                            <span class="badge bg-secondary"><?php echo $lesson['total_questions']; ?> سوال</span>
                                                        </td>
                                                        <td>
                                                            <span class="badge bg-primary fs-6"><?php echo $lesson['coefficient']; ?></span>
                                                        </td>
                                                        <td>
                                                            <form method="post" class="d-inline">
                                                                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                                                <input type="hidden" name="lesson_id" value="<?php echo $lesson['id']; ?>">
                                                                <div class="input-group input-group-sm" style="width: 200px;">
                                                                    <input type="number" name="coefficient" 
                                                                           value="<?php echo $lesson['coefficient']; ?>" 
                                                                           class="form-control" step="0.1" min="0.1" max="10" 
                                                                           required style="text-align: center;">
                                                                    <button type="submit" name="update_coefficient" class="btn btn-success">
                                                                        <i class="bi bi-check-lg"></i>
                                                                    </button>
                                                                </div>
                                                            </form>
                                                        </td>
                                                        <td>
                                                            <button type="button" class="btn btn-info btn-sm" 
                                                                    onclick="showCoefficientInfo('<?php echo $lesson['name']; ?>', <?php echo $lesson['coefficient']; ?>)">
                                                                <i class="bi bi-info-circle"></i> راهنما
                                                            </button>
                                                        </td>
                                                    </tr>
                                                <?php endwhile; ?>
                                            </tbody>
                                        </table>
                                    </div>

                                    <div class="alert alert-info mt-3">
                                        <h6><i class="bi bi-lightbulb"></i> راهنمای ضرایب:</h6>
                                        <ul class="mb-0">
                                            <li><strong>ضریب 3.0:</strong> دروس مهم مانند ریاضی</li>
                                            <li><strong>ضریب 2.0:</strong> دروس اصلی مانند علوم، ادبیات</li>
                                            <li><strong>ضریب 1.0:</strong> دروس عمومی</li>
                                            <li>ضرایب در محاسبه تراز نهایی تأثیر مستقیم دارند</li>
                                        </ul>
                                    </div>
                                <?php else: ?>
                                    <div class="alert alert-warning text-center py-4">
                                        <i class="bi bi-exclamation-triangle display-4"></i>
                                        <h4>هیچ درسی یافت نشد!</h4>
                                        <p class="mb-0">لطفاً از قسمت "مدیریت دروس" ابتدا دروس را اضافه کنید.</p>
                                        <a href="?tab=lessons" class="btn btn-primary mt-3">رفتن به مدیریت دروس</a>
                                    </div>
                                <?php endif;
                            }
                            $conn->close();
                            ?>
                        </div>
                    </div>
                </div>

                <!-- بخش تأیید نتایج -->
                <div class="tab-pane <?php echo $active_tab == 'scores' ? 'show active' : ''; ?>" id="scores">
                    <div class="card mb-4 card-hover">
                        <div class="card-header bg-warning text-white">
                            <h5 class="mb-0"><i class="bi bi-check-circle"></i> تأیید نتایج</h5>
                        </div>
                        <div class="card-body">
                            <form method="post" class="mb-4">
                                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                <button type="submit" name="approve_all_scores" class="btn btn-success" 
                                        onclick="return confirm('آیا از تأیید تمام نمرات در انتظار مطمئن هستید؟')">
                                    <i class="bi bi-check-all"></i> تأیید تمام نمرات در انتظار
                                </button>
                            </form>

                            <h5 class="card-title"><i class="bi bi-clock-history"></i> نمرات در انتظار تأیید</h5>
                            <div class="table-responsive">
                                <table class="table table-striped table-hover">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>دانش‌آموز</th>
                                            <th>آزمون</th>
                                            <th>درس</th>
                                            <th>صحیح/غلط/نزده</th>
                                            <th>عملیات</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while ($score = $pending_scores->fetch_assoc()): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($score['student']); ?></td>
                                                <td><?php echo htmlspecialchars($score['exam']); ?></td>
                                                <td><?php echo htmlspecialchars($score['lesson']); ?></td>
                                                <td>
                                                    <?php echo $score['correct'] . '/' . $score['wrong'] . '/' . $score['unanswered']; ?>
                                                </td>
                                                <td>
                                                    <a href="?approve_score=<?php echo $score['id']; ?>&csrf_token=<?php echo generate_csrf_token(); ?>&tab=scores" 
                                                       class="btn btn-sm btn-success"
                                                       onclick="return confirm('آیا از تأیید این نمره مطمئن هستید؟')">
                                                        <i class="bi bi-check-lg"></i> تأیید
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                                <?php if ($pending_scores->num_rows == 0): ?>
                                    <div class="alert alert-info text-center py-4">
                                        <i class="bi bi-check-circle display-4 text-success"></i>
                                        <h5>هیچ نمره‌ای برای تأیید وجود ندارد</h5>
                                        <p class="mb-0">تمام نمرات تأیید شده‌اند.</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- بخش درخواست‌های ویرایش -->
                <div class="tab-pane <?php echo $active_tab == 'edit_requests' ? 'show active' : ''; ?>" id="edit_requests">
                    <div class="card mb-4 card-hover">
                        <div class="card-header bg-warning text-white">
                            <h5 class="mb-0"><i class="bi bi-pencil-square"></i> درخواست‌های ویرایش نمرات</h5>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-striped table-hover">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>دانش‌آموز</th>
                                            <th>آزمون</th>
                                            <th>تاریخ درخواست</th>
                                            <th>عملیات</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while ($req = $edit_requests->fetch_assoc()): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($req['student']); ?></td>
                                                <td><?php echo htmlspecialchars($req['exam']); ?></td>
                                                <td><?php echo $req['requested_at']; ?></td>
                                                <td>
                                                    <div class="btn-group btn-group-sm" role="group">
                                                        <a href="?approve_request=<?php echo $req['id']; ?>&csrf_token=<?php echo generate_csrf_token(); ?>&tab=edit_requests" 
                                                           class="btn btn-success"
                                                           onclick="return confirm('آیا از تأیید این درخواست مطمئن هستید؟')">
                                                           <i class="bi bi-check-lg"></i> تأیید
                                                        </a>
                                                        <a href="?reject_request=<?php echo $req['id']; ?>&csrf_token=<?php echo generate_csrf_token(); ?>&tab=edit_requests" 
                                                           class="btn btn-danger"
                                                           onclick="return confirm('آیا از رد این درخواست مطمئن هستید؟')">
                                                           <i class="bi bi-x-lg"></i> رد
                                                        </a>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                                <?php if ($edit_requests->num_rows == 0): ?>
                                    <div class="alert alert-info text-center py-4">
                                        <i class="bi bi-inbox display-4"></i>
                                        <h5>هیچ درخواست ویرایشی در انتظار نیست</h5>
                                        <p class="mb-0">همه درخواست‌ها بررسی شده‌اند.</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- بخش گزارشات و محاسبات -->
                <div class="tab-pane <?php echo $active_tab == 'reports' ? 'show active' : ''; ?>" id="reports">
                    <div class="card mb-4 card-hover">
                        <div class="card-header bg-info text-white">
                            <h5 class="mb-0"><i class="bi bi-bar-chart"></i> گزارشات و محاسبات</h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6 mb-4">
                                    <div class="card bg-light h-100">
                                        <div class="card-body text-center">
                                            <h6><i class="bi bi-calculator"></i> محاسبه مجدد کارنامه‌ها</h6>
                                            <p class="text-muted small">
                                                تمام نمرات با در نظر گرفتن ضرایب جدید محاسبه می‌شوند
                                            </p>
                                            <form method="post">
                                                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                                <button type="submit" name="recalculate_all_scores" 
                                                        class="btn btn-warning w-100"
                                                        onclick="return confirm('آیا از محاسبه مجدد تمام کارنامه‌ها مطمئن هستید؟')">
                                                    <i class="bi bi-arrow-clockwise"></i> محاسبه مجدد تمام کارنامه‌ها
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6 mb-4">
                                    <div class="card bg-primary text-white h-100">
                                        <div class="card-body text-center">
                                            <h6><i class="bi bi-graph-up"></i> وضعیت سیستم</h6>
                                            <div class="stats-container">
                                                <div class="row text-center mt-3">
                                                    <div class="col-4">
                                                        <div class="stat-number"><?php echo $stats['students']; ?></div>
                                                        <div class="stat-label">دانش‌آموز</div>
                                                    </div>
                                                    <div class="col-4">
                                                        <div class="stat-number"><?php echo $stats['exams']; ?></div>
                                                        <div class="stat-label">آزمون</div>
                                                    </div>
                                                    <div class="col-4">
                                                        <div class="stat-number"><?php echo $stats['lessons']; ?></div>
                                                        <div class="stat-label">درس</div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
<div class="tab-pane <?php echo $active_tab == 'backup_restore' ? 'show active' : ''; ?>" id="backup_restore">
    <?php include 'backup_restore.php'; ?>
</div>

<div class="tab-pane <?php echo $active_tab == 'exam_files' ? 'show active' : ''; ?>" id="exam_files">
    <?php include 'admin_exam_files.php'; ?>
</div>

<div class="tab-pane <?php echo $active_tab == 'exam_participants' ? 'show active' : ''; ?>" id="exam_participants">
    <?php include 'exam_participants.php'; ?>
</div>

<div class="tab-pane <?php echo $active_tab == 'exam_lessons_view' ? 'show active' : ''; ?>" id="exam_lessons_view">
    <?php include 'exam_lessons_view.php'; ?>
</div>

<div class="tab-pane <?php echo $active_tab == 'homework_progress' ? 'show active' : ''; ?>" id="homework_progress">
    <?php include 'homework_progress.php'; ?>
</div>
<div class="tab-pane <?php echo $active_tab == 'bulk_delete_homeworks' ? 'show active' : ''; ?>" id="bulk_delete_homeworks">
    <?php include 'admin_bulk_delete_homeworks.php'; ?>
</div>

                <!-- بخش کارنامه‌ها -->
                <div class="tab-pane <?php echo $active_tab == 'report_cards' ? 'show active' : ''; ?>" id="report_cards">
                    <div class="card mb-4 card-hover">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="bi bi-file-earmark-text"></i> مشاهده کارنامه دانش‌آموزان</h5>
                        </div>
                        <div class="card-body">
                            <div class="row mb-4">
                                <div class="col-md-6">
                                    <label for="student_select" class="form-label">انتخاب دانش‌آموز</label>
                                    <select class="form-select" id="student_select" onchange="updateReportCardLinks()">
                                        <option value="">-- انتخاب دانش‌آموز --</option>
                                        <?php 
                                        $students->data_seek(0);
                                        while ($student = $students->fetch_assoc()): 
                                        ?>
                                            <option value="<?php echo $student['id']; ?>">
                                                <?php echo htmlspecialchars($student['name'] . ' (' . $student['code'] . ')'); ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label for="exam_select" class="form-label">انتخاب آزمون (اختیاری)</label>
                                    <select class="form-select" id="exam_select" onchange="updateReportCardLinks()">
                                        <option value="">-- همه آزمون‌ها --</option>
                                        <?php 
                                        $exams->data_seek(0);
                                        while ($exam = $exams->fetch_assoc()): 
                                        ?>
                                            <option value="<?php echo $exam['id']; ?>">
                                                <?php echo htmlspecialchars($exam['name'] . ' - ' . $exam['jalali_date']); ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                            </div>

                            <div id="reportCardActions" class="text-center" style="display: none;">
                                <a href="#" id="reportCardLink" class="btn btn-info btn-lg" target="_blank">
                                    <i class="bi bi-eye"></i> مشاهده کارنامه
                                </a>
                            </div>

                            <div class="alert alert-info mt-4 text-center">
                                <strong>راهنما:</strong> دانش‌آموز و آزمون مورد نظر را انتخاب کنید، سپس روی دکمه "مشاهده کارنامه" کلیک کنید.
                            </div>
                        </div>
                    </div>
                </div>

                <!-- بخش لاگ‌ها -->
                <div class="tab-pane <?php echo $active_tab == 'logs' ? 'show active' : ''; ?>" id="logs">
                    <div class="card mb-4 card-hover">
                        <div class="card-header bg-dark text-white">
                            <h5 class="mb-0"><i class="bi bi-clock-history"></i> لاگ فعالیت‌های سیستم</h5>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-striped table-hover">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>تاریخ</th>
                                            <th>کاربر</th>
                                            <th>عملیات</th>
                                            <th>جزئیات</th>
                                            <th>IP</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while ($log = $logs->fetch_assoc()): ?>
                                            <tr>
                                                <td><?php echo $log['logged_at']; ?></td>
                                                <td><?php echo htmlspecialchars($log['user_name'] ?? 'سیستم'); ?></td>
                                                <td><?php echo htmlspecialchars($log['action']); ?></td>
                                                <td><?php echo htmlspecialchars($log['details']); ?></td>
                                                <td><?php echo htmlspecialchars($log['ip']); ?></td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- تب تکالیف -->
                <div class="tab-pane <?php echo $active_tab == 'homework' ? 'show active' : ''; ?>" id="homework">
                    <?php include 'admin_homework.php'; ?>
                </div>

                <!-- تب پیام‌ها -->
                <div class="tab-pane <?php echo $active_tab == 'messages' ? 'show active' : ''; ?>" id="messages">
                    <?php include 'admin_messages.php'; ?>
                </div>

                <!-- بخش کارنامه اجمالی -->
<div class="tab-pane <?php echo $active_tab == 'overview' ? 'show active' : ''; ?>" id="overview">
    <div class="card mb-4 card-hover">
        <div class="card-header bg-info text-white">
            <h5 class="mb-0"><i class="bi bi-eye"></i> کارنامه اجمالی (با فرمول جدید تراز)</h5>
        </div>
        <div class="card-body">
            <?php
            // داده‌های برای گزارش اجمالی
            $overview_exam_id = isset($_POST['overview_exam_id']) ? intval($_POST['overview_exam_id']) : 0;
            $overview_data = [];
            $selected_exam_name = '';
            $exam_stats = [];

            if ($overview_exam_id) {
                $conn = get_db_connection();
                
                // مرحله 1: محاسبه نمره خام هر دانش‌آموز با اعمال ضرایب
                $raw_scores_query = $conn->prepare("
                    SELECT 
                        s.user_id,
                        u.name AS student_name,
                        s.lesson_id,
                        l.name AS lesson_name,
                        l.coefficient,
                        s.correct,
                        s.wrong,
                        s.unanswered,
                        l.total_questions
                    FROM scores s
                    JOIN users u ON s.user_id = u.id
                    JOIN lessons l ON s.lesson_id = l.id
                    WHERE s.exam_id = ? AND s.approved = 1 AND u.role = 'student'
                ");
                $raw_scores_query->bind_param("i", $overview_exam_id);
                $raw_scores_query->execute();
                $raw_scores_result = $raw_scores_query->get_result();

                // ذخیره نمرات خام دانش‌آموزان
                $students_data = [];
                $weighted_scores = [];

                while ($row = $raw_scores_result->fetch_assoc()) {
                    $user_id = $row['user_id'];
                    
                    if (!isset($students_data[$user_id])) {
                        $students_data[$user_id] = [
                            'name' => $row['student_name'],
                            'lessons' => [],
                            'weighted_total_score' => 0
                        ];
                    }

                    // محاسبه نمره خام برای هر درس: (صحیح × 3) - (غلط)
                    $raw_score = ($row['correct'] * 3) - $row['wrong'];
                    
                    // ذخیره اطلاعات درس
                    $students_data[$user_id]['lessons'][$row['lesson_id']] = [
                        'name' => $row['lesson_name'],
                        'coefficient' => $row['coefficient'],
                        'raw_score' => $raw_score,
                        'correct' => $row['correct'],
                        'wrong' => $row['wrong'],
                        'unanswered' => $row['unanswered'],
                        'total_questions' => $row['total_questions'],
                        'percentage' => $row['total_questions'] > 0 ? (($row['correct'] - ($row['wrong'] / 3)) / $row['total_questions']) * 100 : 0
                    ];

                    // محاسبه نمره وزنی برای این درس و اضافه کردن به نمره وزنی کل
                    $weighted_score = $raw_score * $row['coefficient'];
                    $students_data[$user_id]['weighted_total_score'] += $weighted_score;
                }
                $raw_scores_query->close();

                // جمع‌آوری نمرات وزنی کل تمام دانش‌آموزان برای محاسبه پارامترهای کلیدی
                foreach ($students_data as $user_id => $student) {
                    $weighted_scores[$user_id] = $student['weighted_total_score'];
                }

                // مرحله 2: محاسبه پارامترهای کلیدی کل آزمون
                $n = count($weighted_scores);
                
                if ($n > 0) {
                    // محاسبه میانگین (μ)
                    $mean = array_sum($weighted_scores) / $n;

                    // محاسبه انحراف معیار (σ)
                    $variance = 0;
                    foreach ($weighted_scores as $score) {
                        $variance += pow($score - $mean, 2);
                    }
                    $variance = $variance / $n;
                    $std_dev = sqrt($variance);
                } else {
                    $mean = 0;
                    $std_dev = 1;
                }

                // مرحله 3 و 4: محاسبه نمره Z و تراز نهایی برای هر دانش‌آموز
                $students_overview = [];
                
                foreach ($students_data as $user_id => $student) {
                    $X = $student['weighted_total_score'];
                    
                    // محاسبه نمره Z
                    if ($std_dev > 0) {
                        $Z = ($X - $mean) / $std_dev;
                    } else {
                        $Z = 0;
                    }
                    
                    // تبدیل نمره Z به تراز نهایی: T = (Z × 1000) + 5000
                    $T = ($Z * 1000) + 5000;
                    $T = round($T, 0);

                    // ذخیره نتایج
                    $students_overview[$user_id] = [
                        'name' => $student['name'],
                        'overall_traz' => $T,
                        'weighted_total_score' => $X,
                        'z_score' => round($Z, 2),
                        'percentages' => []
                    ];

                    // ذخیره درصدهای هر درس
                    foreach ($student['lessons'] as $lesson_id => $lesson_data) {
                        $students_overview[$user_id]['percentages'][$lesson_id] = round($lesson_data['percentage'], 2);
                    }
                }

                // مرتب‌سازی بر اساس تراز کلی (نزولی)
                uasort($students_overview, function($a, $b) {
                    return $b['overall_traz'] <=> $a['overall_traz'];
                });

                $overview_data = $students_overview;

                // ذخیره پارامترهای کلیدی برای نمایش
                $exam_stats = [
                    'mean' => round($mean, 2),
                    'std_dev' => round($std_dev, 2),
                    'total_students' => $n
                ];

                // دریافت نام آزمون انتخاب شده
                $exam_query = $conn->prepare("SELECT name, jalali_date FROM exams WHERE id = ?");
                $exam_query->bind_param("i", $overview_exam_id);
                $exam_query->execute();
                $exam_query->bind_result($name, $jalali_date);
                if ($exam_query->fetch()) {
                    $selected_exam_name = $name . ' - ' . $jalali_date;
                }
                $exam_query->close();
                $conn->close();
            }
            ?>

            <!-- فرم انتخاب آزمون -->
            <form method="post" class="mb-4">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="overview_exam_id" class="form-label">انتخاب آزمون</label>
                        <select name="overview_exam_id" id="overview_exam_id" class="form-select" required>
                            <option value="">-- انتخاب کنید --</option>
                            <?php 
                            $conn = get_db_connection();
                            $exams_list = $conn->query("SELECT * FROM exams ORDER BY jalali_date DESC");
                            while ($exam = $exams_list->fetch_assoc()): 
                            ?>
                                <option value="<?php echo $exam['id']; ?>" <?php echo $overview_exam_id == $exam['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($exam['name'] . ' - ' . $exam['jalali_date']); ?>
                                </option>
                            <?php endwhile; 
                            $conn->close();
                            ?>
                        </select>
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-search"></i> نمایش کارنامه
                        </button>
                    </div>
                </div>
            </form>

            <?php if ($overview_exam_id && !empty($overview_data)): ?>
                <!-- نمایش آمار کلی آزمون -->
                <div class="row mb-4">
                    <div class="col-md-12">
                        <div class="card bg-light">
                            <div class="card-body">
                                <h6>📊 آمار کلی آزمون: <?php echo htmlspecialchars($selected_exam_name); ?></h6>
                                <div class="row text-center">
                                    <div class="col-md-3">
                                        <small>میانگین نمرات (μ)</small>
                                        <div class="fw-bold text-primary"><?php echo $exam_stats['mean']; ?></div>
                                    </div>
                                    <div class="col-md-3">
                                        <small>انحراف معیار (σ)</small>
                                        <div class="fw-bold text-warning"><?php echo $exam_stats['std_dev']; ?></div>
                                    </div>
                                    <div class="col-md-3">
                                        <small>تعداد شرکت‌کنندگان</small>
                                        <div class="fw-bold text-success"><?php echo $exam_stats['total_students']; ?></div>
                                    </div>
                                    <div class="col-md-3">
                                        <small>دامنه تراز</small>
                                        <div class="fw-bold text-info">
                                            <?php 
                                            $min_traz = min(array_column($overview_data, 'overall_traz'));
                                            $max_traz = max(array_column($overview_data, 'overall_traz'));
                                            echo $min_traz . ' - ' . $max_traz;
                                            ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- جدول نتایج -->
                <div class="table-responsive">
                    <table class="table table-bordered table-striped">
                        <thead class="table-dark">
                            <tr>
                                <th>رتبه</th>
                                <th>نام دانش‌آموز</th>
                                <th>تراز کلی</th>
                                <th>نمره Z</th>
                                <th>نمره وزنی</th>
                                <?php 
                                $conn = get_db_connection();
                                $lessons_list = $conn->query("SELECT * FROM lessons ORDER BY name");
                                while ($lesson = $lessons_list->fetch_assoc()): 
                                ?>
                                    <th><?php echo htmlspecialchars($lesson['name']); ?></th>
                                <?php endwhile; 
                                $conn->close();
                                ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $rank = 1;
                            foreach ($overview_data as $student_id => $student): 
                            ?>
                                <tr>
                                    <td>
                                        <span class="badge bg-<?php echo $rank <= 3 ? 'success' : 'primary'; ?>">
                                            <?php echo $rank++; ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($student['name']); ?></td>
                                    <td>
                                        <strong class="text-primary"><?php echo $student['overall_traz']; ?></strong>
                                    </td>
                                    <td>
                                        <small class="text-muted"><?php echo $student['z_score']; ?></small>
                                    </td>
                                    <td>
                                        <small class="text-muted"><?php echo round($student['weighted_total_score'], 2); ?></small>
                                    </td>
                                    <?php 
                                    $conn = get_db_connection();
                                    $lessons_list = $conn->query("SELECT * FROM lessons ORDER BY name");
                                    while ($lesson = $lessons_list->fetch_assoc()): 
                                    ?>
                                        <td>
                                            <?php 
                                            if (isset($student['percentages'][$lesson['id']])) {
                                                echo round($student['percentages'][$lesson['id']], 2) . '%';
                                            } else {
                                                echo '-';
                                            }
                                            ?>
                                        </td>
                                    <?php endwhile; 
                                    $conn->close();
                                    ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- توضیح فرمول -->
                <div class="card mt-4 bg-info text-white">
                    <div class="card-body">
                        <h6>🧮 فرمول محاسبه تراز:</h6>
                        <p class="mb-1">نمره خام هر درس = (صحیح × ۳) - (غلط)</p>
                        <p class="mb-1">نمره وزنی کل = Σ(نمره خام هر درس × ضریب آن درس)</p>
                        <p class="mb-1">نمره Z = (نمره وزنی دانش‌آموز - μ) ÷ σ</p>
                        <p class="mb-0">تراز نهایی = (نمره Z × ۱۰۰۰) + ۵۰۰۰</p>
                    </div>
                </div>

            <?php elseif ($overview_exam_id): ?>
                <div class="alert alert-info text-center py-4">
                    <i class="bi bi-info-circle display-4"></i>
                    <h5>هیچ داده‌ای برای این آزمون موجود نیست</h5>
                    <p class="mb-0">لطفاً آزمون دیگری انتخاب کنید یا نتایج را وارد نمایید.</p>
                </div>

            <?php else: ?>
                <div class="alert alert-info text-center py-4">
                    <i class="bi bi-graph-up display-4"></i>
                    <h5>کارنامه اجمالی</h5>
                    <p class="mb-0">لطفاً یک آزمون انتخاب کنید تا کارنامه اجمالی نمایش داده شود.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
	<script>
$(document).ready(function() {
    console.log('تقویم شمسی در حال بارگذاری...');
    
    // تقویم شمسی برای افزودن آزمون
    $(".persian-date-input").pDatepicker({
        format: 'YYYY/MM/DD',
        initialValue: false,
        autoClose: true,
        timePicker: {
            enabled: false
        },
        toolbox: {
            calendarSwitch: {
                enabled: false
            }
        },
        onSelect: function(unixDate) {
            console.log('تاریخ انتخاب شد:', $(this).val());
        },
        onShow: function() {
            console.log('تقویم نمایش داده شد');
        },
        onHide: function() {
            console.log('تقویم بسته شد');
        }
    });
    
    // فعال کردن کلیک روی input
    $('.persian-date-input').on('click', function() {
        console.log('کلیک روی فیلد تاریخ');
        $(this).pDatepicker('show');
    });
});
</script>


    <script>
        // مدیریت منوی همبرگر
        document.addEventListener('DOMContentLoaded', function() {
            const hamburger = document.querySelector('.hamburger-menu');
            const sidebar = document.querySelector('.sidebar');
            const mainContent = document.querySelector('.main-content');

            if (hamburger && sidebar) {
                hamburger.addEventListener('click', function() {
                    sidebar.classList.toggle('active');
                });

                // بستن سایدبار هنگام کلیک خارج از آن
                document.addEventListener('click', function(event) {
                    if (window.innerWidth <= 768) {
                        if (!sidebar.contains(event.target) && !hamburger.contains(event.target)) {
                            sidebar.classList.remove('active');
                        }
                    }
                });
            }

            // مدیریت رزولوشن
            function handleResize() {
                if (window.innerWidth > 768) {
                    sidebar.classList.remove('active');
                }
            }

            window.addEventListener('resize', handleResize);
        });

        // نمایش اطلاعات ضریب
        function showCoefficientInfo(lessonName, currentCoefficient) {
            const messages = {
                3.0: 'این ضریب برای دروس بسیار مهم مانند ریاضیات است و بیشترین تأثیر را در تراز دارد.',
                2.0: 'این ضریب برای دروس اصلی است و تأثیر متوسطی در تراز دارد.',
                1.0: 'این ضریب برای دروس عمومی است و کمترین تأثیر را در تراز دارد.'
            };
            
            let message = messages[currentCoefficient] || 'ضریب این درس به صورت سفارشی تنظیم شده است.';
            
            Swal.fire({
                title: lessonName,
                html: `<div class="text-start">
                        <p><strong>ضریب فعلی:</strong> <span class="badge bg-primary">${currentCoefficient}</span></p>
                        <p>${message}</p>
                        <div class="alert alert-info mt-2">
                            <small>📊 ضریب × درصد = تراز درس</small>
                        </div>
                       </div>`,
                icon: 'info',
                confirmButtonText: 'متوجه شدم'
            });
        }

        // بروزرسانی لینک‌های کارنامه
        function updateReportCardLinks() {
            const studentSelect = document.getElementById('student_select');
            const examSelect = document.getElementById('exam_select');
            const reportCardActions = document.getElementById('reportCardActions');
            const reportCardLink = document.getElementById('reportCardLink');

            const studentId = studentSelect.value;
            const examId = examSelect.value;

            if (studentId) {
                let url = `report_card.php?user_id=${studentId}`;
                if (examId) {
                    url += `&exam_id=${examId}`;
                }

                reportCardLink.href = url;
                reportCardActions.style.display = 'block';
            } else {
                reportCardActions.style.display = 'none';
            }
        }

        // فعال کردن تب فعلی هنگام لود صفحه
        document.addEventListener('DOMContentLoaded', function() {
            const activeTab = '<?php echo $active_tab; ?>';
            if (activeTab) {
                const activeElement = document.getElementById(activeTab);
                if (activeElement) {
                    activeElement.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            }
        });
       // مدیریت باز و بسته شدن گروه‌های سایدبار
function toggleSidebarGroup(element) {
    const group = element.parentElement;
    const items = group.querySelector('.sidebar-group-items');
    const icon = element.querySelector('.group-icon');
    
    // بستن دیگر گروه‌های باز
    const allGroups = document.querySelectorAll('.sidebar-group');
    allGroups.forEach(otherGroup => {
        if (otherGroup !== group) {
            const otherItems = otherGroup.querySelector('.sidebar-group-items');
            const otherIcon = otherGroup.querySelector('.group-icon');
            const otherHeader = otherGroup.querySelector('.sidebar-group-header');
            
            otherItems.classList.remove('show');
            otherHeader.classList.remove('active');
            if (otherIcon) {
                otherIcon.style.transform = 'rotate(0deg)';
            }
        }
    });
    
    // باز/بسته کردن گروه فعلی
    if (items.classList.contains('show')) {
        items.classList.remove('show');
        element.classList.remove('active');
        if (icon) {
            icon.style.transform = 'rotate(0deg)';
        }
    } else {
        items.classList.add('show');
        element.classList.add('active');
        if (icon) {
            icon.style.transform = 'rotate(90deg)';
        }
    }
}

// هنگام لود صفحه، گروه‌های مربوط به تب فعال را باز کنیم
document.addEventListener('DOMContentLoaded', function() {
    const activeTab = '<?php echo $active_tab; ?>';
    
    // لیست گروه‌ها و تب‌های مربوطه
    const groups = {
        'exams': ['exams', 'exam_participants', 'exam_lessons_view', 'scores', 'edit_requests'],
        'homework': ['homework', 'homework_progress'],
        'reports': ['report_cards', 'overview', 'reports'],
        'lessons': ['lessons', 'coefficients'],
        'system': ['backup_restore', 'logs']
    };
    
    // پیدا کردن گروه مربوط به تب فعال
    for (const [groupName, tabs] of Object.entries(groups)) {
        if (tabs.includes(activeTab)) {
            const groupHeader = document.querySelector(`.sidebar-group-header[onclick*="${groupName}"]`);
            if (groupHeader) {
                const group = groupHeader.parentElement;
                const items = group.querySelector('.sidebar-group-items');
                const icon = groupHeader.querySelector('.group-icon');
                
                items.classList.add('show');
                groupHeader.classList.add('active');
                if (icon) {
                    icon.style.transform = 'rotate(90deg)';
                }
            }
            break;
        }
    }
    
    // مدیریت همبرگر منو
    const hamburger = document.querySelector('.hamburger-menu');
    const sidebar = document.querySelector('.sidebar');
    
    if (hamburger && sidebar) {
        hamburger.addEventListener('click', function() {
            sidebar.classList.toggle('active');
        });
        
        // بستن سایدبار هنگام کلیک خارج از آن
        document.addEventListener('click', function(event) {
            if (window.innerWidth <= 768) {
                if (!sidebar.contains(event.target) && !hamburger.contains(event.target)) {
                    sidebar.classList.remove('active');
                }
            }
        });
    }
    
    // مدیریت رزولوشن
    function handleResize() {
        if (window.innerWidth > 768) {
            sidebar.classList.remove('active');
        }
    }
    
    window.addEventListener('resize', handleResize);
}); 
        
        
        
        
        
    </script>
</body>
</html>
<?php ob_end_flush(); ?>