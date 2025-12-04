<?php
// File: student_download_exam.php
ob_start();
session_start();
require 'db_connect.php';

if (!isset($_SESSION['student_id'])) {
    header("Location: student_login.php");
    exit;
}

$student_id = $_SESSION['student_id'];
$conn = get_db_connection();

// دریافت اطلاعات دانش‌آموز
$stmt = $conn->prepare("SELECT name FROM users WHERE id = ?");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$stmt->bind_result($student_name);
$stmt->fetch();
$stmt->close();

// دریافت تعداد پیام‌های خوانده نشده
$unread_count = count_unread_messages($student_id);

// دریافت تاریخ و زمان فعلی
$now = time();
$current_date = date('Y-m-d H:i:s');

// دریافت فایل‌های قابل دانلود
$available_files = $conn->query("
    SELECT ef.*, e.name as exam_name, e.jalali_date as exam_date
    FROM exam_files ef
    JOIN exams e ON ef.exam_id = e.id
    WHERE ef.is_active = 1 
    AND (ef.download_schedule IS NULL OR ef.download_schedule <= NOW())
    AND (ef.download_end_date IS NULL OR ef.download_end_date >= NOW())
    ORDER BY ef.download_schedule DESC
");

// دریافت فایل‌های آینده
$future_files = $conn->query("
    SELECT ef.*, e.name as exam_name, e.jalali_date as exam_date
    FROM exam_files ef
    JOIN exams e ON ef.exam_id = e.id
    WHERE ef.is_active = 1 
    AND ef.download_schedule > NOW()
    ORDER BY ef.download_schedule ASC
");

// پردازش دانلود
if (isset($_GET['download'])) {
    $file_id = intval($_GET['download']);
    
    // بررسی امکان دانلود
    $stmt = $conn->prepare("
        SELECT ef.* FROM exam_files ef
        WHERE ef.id = ? 
        AND ef.is_active = 1 
        AND (ef.download_schedule IS NULL OR ef.download_schedule <= NOW())
        AND (ef.download_end_date IS NULL OR ef.download_end_date >= NOW())
    ");
    $stmt->bind_param("i", $file_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $file = $result->fetch_assoc();
    $stmt->close();
    
    if ($file) {
        // افزایش شمارنده دانلود
        $stmt = $conn->prepare("UPDATE exam_files SET download_count = download_count + 1 WHERE id = ?");
        $stmt->bind_param("i", $file_id);
        $stmt->execute();
        $stmt->close();
        
        // دانلود فایل
        if (file_exists($file['file_path'])) {
            header('Content-Description: File Transfer');
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . $file['original_name'] . '"');
            header('Content-Transfer-Encoding: binary');
            header('Expires: 0');
            header('Cache-Control: must-revalidate');
            header('Pragma: public');
            header('Content-Length: ' . filesize($file['file_path']));
            readfile($file['file_path']);
            exit;
        }
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>دانلود فایل آزمون - پنل دانش‌آموز</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Vazirmatn', sans-serif;
            background-color: #f8f9fa;
        }
        
        .sidebar {
            width: 280px;
            background: linear-gradient(135deg, #2c3e50 0%, #3498db 100%);
            color: white;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            transition: all 0.3s;
            z-index: 1000;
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
                transform: translateX(100%);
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
        
        .card-hover {
            transition: transform 0.3s, box-shadow 0.3s;
        }
        
        .card-hover:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
        }
        
        .countdown-box {
            background: linear-gradient(45deg, #ff6b6b, #ee5a24);
            color: white;
            border-radius: 10px;
            padding: 10px;
            text-align: center;
        }
        
        .countdown-item {
            display: inline-block;
            margin: 0 5px;
        }
        
        .countdown-value {
            font-size: 1.5rem;
            font-weight: bold;
        }
        
        .countdown-label {
            font-size: 0.8rem;
        }
        
        .current-time-box {
            background: linear-gradient(45deg, #3498db, #2980b9);
            color: white;
            border-radius: 10px;
            padding: 15px;
            text-align: center;
            font-size: 1.2rem;
        }
    </style>
</head>
<body>
    <!-- سایدبار -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h3>🎒 پنل دانش‌آموز</h3>
            <small class="text-white-50">خوش آمدید <?php echo htmlspecialchars($student_name); ?></small>
        </div>
        
        <nav class="sidebar-nav">
            <a href="student_login.php" class="nav-link">
                <i class="bi bi-house"></i>
                <span>داشبورد</span>
            </a>
            
            <a href="report_card.php" class="nav-link">
                <i class="bi bi-file-earmark-text"></i>
                <span>کارنامه تحصیلی</span>
            </a>
            
            <a href="enter_scores.php" class="nav-link">
                <i class="bi bi-pencil-square"></i>
                <span>ورود نمرات</span>
            </a>
            
            <a href="student_download_exam.php" class="nav-link active">
                <i class="bi bi-cloud-download"></i>
                <span>دانلود فایل آزمون</span>
            </a>
            
            <a href="student_homework.php" class="nav-link">
                <i class="bi bi-journal-check"></i>
                <span>تکالیف من</span>
            </a>
            
            <a href="student_messages.php" class="nav-link">
                <i class="bi bi-chat-dots"></i>
                <span>پیام‌ها</span>
                <?php if ($unread_count > 0): ?>
                    <span class="badge bg-danger ms-auto"><?php echo $unread_count; ?></span>
                <?php endif; ?>
            </a>
            
            <a href="student_change_password.php" class="nav-link">
                <i class="bi bi-key"></i>
                <span>تغییر رمز عبور</span>
            </a>
            
            <a href="request_edit.php" class="nav-link">
                <i class="bi bi-arrow-clockwise"></i>
                <span>درخواست ویرایش</span>
            </a>
            
            <div class="mt-auto p-3">
                <div class="d-grid gap-2">
                    <a href="logout.php" class="btn btn-danger btn-sm">
                        <i class="bi bi-box-arrow-left"></i> خروج از سیستم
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
                    <h4 class="mb-0 text-dark">دانلود فایل‌های آزمون</h4>
                    <small class="text-muted">سیستم آزمون دبیرستان فرهنگ جیرفت</small>
                </div>
                <button class="hamburger-menu d-lg-none">
                    <i class="bi bi-list"></i>
                </button>
            </div>
        </header>

        <!-- بدنه محتوا -->
        <div class="content-body">
            <!-- زمان فعلی -->
<!-- زمان فعلی -->
<!-- زمان فعلی -->
<div class="card mb-4">
    <div class="card-body current-time-box">
        <div class="row">
            <div class="col-md-4">
                <i class="bi bi-globe"></i>
                <strong>تاریخ و زمان میلادی:</strong><br>
                <span id="gregorian-time">
                    <?php 
                    // تاریخ میلادی با اعداد انگلیسی
                    $gregorian = date('Y/m/d H:i:s');
                    // تبدیل اعداد فارسی به انگلیسی
                    $gregorian = strtr($gregorian, [
                        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
                        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9'
                    ]);
                    echo $gregorian;
                    ?>
                </span>
            </div>
            <div class="col-md-4">
                <i class="bi bi-calendar-heart"></i>
                <strong>تاریخ و زمان شمسی:</strong><br>
                <span id="jalali-time">
                    <?php 
                    // تاریخ شمسی با اعداد فارسی
                    $jalali = gregorian_to_jalali_string(date('Y/m/d H:i:s'), 'Y/m/d H:i:s');
                    echo $jalali;
                    ?>
                </span>
            </div>
            <div class="col-md-4">
                <i class="bi bi-server"></i>
                <strong>زمان سرور (شمسی):</strong><br>
                <span id="server-time">
                    <?php 
                    // زمان سرور به صورت تاریخ و زمان شمسی
                    $server_time = date('H:i:s');
                    // تاریخ شمسی برای زمان سرور
                    $server_date = gregorian_to_jalali_string(date('Y/m/d'), 'Y/m/d');
                    echo $server_date . ' ' . $server_time;
                    ?>
                </span>
            </div>
        </div>
    </div>
</div>

            <!-- فایل‌های قابل دانلود -->
            <div class="card mb-4 card-hover">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0"><i class="bi bi-check-circle"></i> فایل‌های آماده دانلود</h5>
                </div>
                <div class="card-body">
                    <?php if ($available_files->num_rows > 0): ?>
                        <div class="row">
                            <?php while ($file = $available_files->fetch_assoc()): ?>
                                <div class="col-md-6 mb-3">
                                    <div class="card h-100">
                                        <div class="card-body">
                                            <div class="d-flex justify-content-between align-items-start">
                                                <div>
                                                    <h6 class="card-title">
                                                        <i class="bi bi-file-earmark-pdf text-danger"></i>
                                                        <?php echo htmlspecialchars($file['exam_name']); ?>
                                                    </h6>
                                                    <p class="card-text small text-muted mb-1">
                                                        <i class="bi bi-calendar"></i>
                                                        تاریخ آزمون: <?php echo $file['exam_date']; ?>
                                                    </p>
                                                    <p class="card-text small text-muted mb-2">
                                                        <i class="bi bi-file-earmark"></i>
                                                        <?php echo htmlspecialchars($file['original_name']); ?>
                                                        (<?php echo format_file_size($file['file_size']); ?>)
                                                    </p>
                                                    <p class="card-text small">
                                                        <i class="bi bi-download"></i>
                                                        تعداد دانلود: <span class="badge bg-info"><?php echo $file['download_count']; ?></span>
                                                    </p>
                                                </div>
                                                <span class="badge bg-success">آماده دانلود</span>
                                            </div>
                                            <a href="student_download_exam.php?download=<?php echo $file['id']; ?>" 
                                               class="btn btn-success btn-sm w-100 mt-2"
                                               onclick="return confirm('آیا از دانلود فایل مطمئن هستید؟')">
                                                <i class="bi bi-download"></i> دانلود فایل
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-info text-center py-4">
                            <i class="bi bi-info-circle display-4"></i>
                            <h5>هیچ فایلی برای دانلود موجود نیست</h5>
                            <p>در حال حاضر فایل آزمونی برای دانلود وجود ندارد.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- فایل‌های زمان‌بندی شده -->
            <?php if ($future_files->num_rows > 0): ?>
                <div class="card mb-4 card-hover">
                    <div class="card-header bg-warning text-dark">
                        <h5 class="mb-0"><i class="bi bi-clock-history"></i> فایل‌های زمان‌بندی شده</h5>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-warning">
                            <i class="bi bi-info-circle"></i>
                            فایل‌های زیر در تاریخ و زمان مشخص شده قابل دانلود خواهند شد.
                        </div>
                        
                        <div class="row">
                            <?php while ($file = $future_files->fetch_assoc()): 
                                $remaining = strtotime($file['download_schedule']) - time();
                            ?>
                                <div class="col-md-6 mb-3">
                                    <div class="card border-warning h-100">
                                        <div class="card-body">
                                            <h6 class="card-title">
                                                <i class="bi bi-file-earmark-pdf text-warning"></i>
                                                <?php echo htmlspecialchars($file['exam_name']); ?>
                                            </h6>
                                            <p class="card-text small text-muted mb-2">
                                                <i class="bi bi-calendar-event"></i>
                                                فعال‌سازی در: <?php echo date('Y/m/d H:i:s', strtotime($file['download_schedule'])); ?>
                                            </p>
                                            
                                            <!-- تایمر معکوس -->
                                            <div class="countdown-box mb-3" id="timer-<?php echo $file['id']; ?>">
                                                <div class="countdown-item">
                                                    <div class="countdown-value days">00</div>
                                                    <div class="countdown-label">روز</div>
                                                </div>
                                                <div class="countdown-item">
                                                    <div class="countdown-value hours">00</div>
                                                    <div class="countdown-label">ساعت</div>
                                                </div>
                                                <div class="countdown-item">
                                                    <div class="countdown-value minutes">00</div>
                                                    <div class="countdown-label">دقیقه</div>
                                                </div>
                                                <div class="countdown-item">
                                                    <div class="countdown-value seconds">00</div>
                                                    <div class="countdown-label">ثانیه</div>
                                                </div>
                                            </div>
                                            
                                            <button class="btn btn-outline-warning btn-sm w-100" disabled>
                                                <i class="bi bi-clock"></i> در انتظار زمان‌بندی
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    </div>
                </div>
                
                <script>
                // تایمرهای معکوس
                function updateCountdownTimers() {
                    <?php 
                    $future_files->data_seek(0);
                    while ($file = $future_files->fetch_assoc()): 
                        $end_time = strtotime($file['download_schedule']) * 1000;
                    ?>
                        var timerElement = document.getElementById('timer-<?php echo $file['id']; ?>');
                        if (!timerElement) return;
                        
                        var endTime = <?php echo $end_time; ?>;
                        var now = new Date().getTime();
                        var distance = endTime - now;
                        
                        if (distance < 0) {
                            timerElement.innerHTML = '<div class="text-success">آماده دانلود</div>';
                            location.reload();
                            return;
                        }
                        
                        var days = Math.floor(distance / (1000 * 60 * 60 * 24));
                        var hours = Math.floor((distance % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
                        var minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
                        var seconds = Math.floor((distance % (1000 * 60)) / 1000);
                        
                        timerElement.querySelector('.days').textContent = days.toString().padStart(2, '0');
                        timerElement.querySelector('.hours').textContent = hours.toString().padStart(2, '0');
                        timerElement.querySelector('.minutes').textContent = minutes.toString().padStart(2, '0');
                        timerElement.querySelector('.seconds').textContent = seconds.toString().padStart(2, '0');
                    <?php endwhile; ?>
                }
                
                setInterval(updateCountdownTimers, 1000);
                updateCountdownTimers();
                </script>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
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

            // به روز رسانی زمان فعلی
            function updateCurrentTime() {
                const now = new Date();
                const formattedDate = now.toLocaleDateString('fa-IR') + ' ' + 
                                     now.toLocaleTimeString('fa-IR');
                document.getElementById('current-time').textContent = formattedDate;
            }
            
            setInterval(updateCurrentTime, 1000);
        });
        
        
       function toPersianNumbers(input) {
    if (!input) return '';
    return input.toString().replace(/\d/g, function(d) {
        return String.fromCharCode(d.charCodeAt(0) + 1728);
    });
}

// تابع تبدیل اعداد فارسی به انگلیسی
function toEnglishNumbers(input) {
    if (!input) return '';
    return input.toString().replace(/[۰-۹]/g, function(d) {
        return d.charCodeAt(0) - 1776;
    });
}

// تابع تبدیل تاریخ میلادی به شمسی
function gregorianToJalali(gy, gm, gd) {
    var g_d_m = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    var jy = (gy <= 1600) ? 0 : 979;
    gy -= (gy <= 1600) ? 621 : 1600;
    var gy2 = (gm > 2) ? (gy + 1) : gy;
    var days = (365 * gy) + (parseInt((gy2 + 3) / 4)) - (parseInt((gy2 + 99) / 100)) + 
               (parseInt((gy2 + 399) / 400)) - 80 + gd + g_d_m[gm - 1];
    jy += 33 * (parseInt(days / 12053));
    days %= 12053;
    jy += 4 * (parseInt(days / 1461));
    days %= 1461;
    jy += parseInt((days - 1) / 365);
    if (days > 365) days = (days - 1) % 365;
    var jm = (days < 186) ? 1 + parseInt(days / 31) : 7 + parseInt((days - 186) / 30);
    var jd = 1 + ((days < 186) ? (days % 31) : ((days - 186) % 30));
    return [jy, jm, jd];
}

// تابع به‌روزرسانی زمان
function updateTime() {
    const now = new Date();
    const gy = now.getFullYear();
    const gm = now.getMonth() + 1;
    const gd = now.getDate();
    
    // تاریخ میلادی (اعداد انگلیسی)
    const gregorianDate = 
        gy + '/' + 
        gm.toString().padStart(2, '0') + '/' + 
        gd.toString().padStart(2, '0') + ' ' +
        now.getHours().toString().padStart(2, '0') + ':' +
        now.getMinutes().toString().padStart(2, '0') + ':' +
        now.getSeconds().toString().padStart(2, '0');
    
    document.getElementById('gregorian-time').textContent = gregorianDate;
    
    // تاریخ شمسی (اعداد فارسی)
    const jalali = gregorianToJalali(gy, gm, gd);
    const jalaliDate = 
        toPersianNumbers(jalali[0].toString()) + '/' +
        toPersianNumbers(jalali[1].toString().padStart(2, '0')) + '/' +
        toPersianNumbers(jalali[2].toString().padStart(2, '0')) + ' ' +
        toPersianNumbers(now.getHours().toString().padStart(2, '0')) + ':' +
        toPersianNumbers(now.getMinutes().toString().padStart(2, '0')) + ':' +
        toPersianNumbers(now.getSeconds().toString().padStart(2, '0'));
    
    document.getElementById('jalali-time').textContent = jalaliDate;
    
    // زمان سرور (تاریخ و زمان شمسی)
    const serverTime = 
        toPersianNumbers(jalali[0].toString()) + '/' +
        toPersianNumbers(jalali[1].toString().padStart(2, '0')) + '/' +
        toPersianNumbers(jalali[2].toString().padStart(2, '0')) + ' ' +
        toPersianNumbers(now.getHours().toString().padStart(2, '0')) + ':' +
        toPersianNumbers(now.getMinutes().toString().padStart(2, '0')) + ':' +
        toPersianNumbers(now.getSeconds().toString().padStart(2, '0'));
    
    document.getElementById('server-time').textContent = serverTime;
}

// به‌روزرسانی هر ثانیه
setInterval(updateTime, 1000);
updateTime();
    </script>
</body>
</html>
<?php ob_end_flush(); ?>