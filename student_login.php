<?php
// File: student_login.php
ob_start();
session_start();
require 'db_connect.php';

if (isset($_SESSION['student_id'])) {
    $conn = get_db_connection();
    $stmt = $conn->prepare("SELECT name FROM users WHERE id = ? AND role = 'student'");
    $stmt->bind_param("i", $_SESSION['student_id']);
    $stmt->execute();
    $stmt->bind_result($student_name);
    $student_name = $stmt->fetch() ? $student_name : 'دانش‌آموز';
    $stmt->close();
    $conn->close();
} else {
    // تولید کپچا
    if (empty($_SESSION['captcha'])) {
        $num1 = rand(1, 9);
        $num2 = rand(1, 9);
        $_SESSION['captcha'] = $num1 + $num2;
        $_SESSION['captcha_display'] = "$num1 + $num2";
    }
    
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        $code = filter_input(INPUT_POST, 'code', FILTER_SANITIZE_STRING);
        $password = filter_input(INPUT_POST, 'password', FILTER_SANITIZE_STRING);
        $user_captcha = filter_input(INPUT_POST, 'captcha', FILTER_SANITIZE_STRING);
        
        // بررسی کپچا
        if (empty($user_captcha) || $user_captcha != $_SESSION['captcha']) {
            echo "<script>alert('کد امنیتی نادرست است');</script>";
            // تولید کپچای جدید
            $num1 = rand(1, 9);
            $num2 = rand(1, 9);
            $_SESSION['captcha'] = $num1 + $num2;
            $_SESSION['captcha_display'] = "$num1 + $num2";
        } else {
            $conn = get_db_connection();
            $stmt = $conn->prepare("SELECT id, password FROM users WHERE code = ? AND role = 'student'");
            $stmt->bind_param("s", $code);
            $stmt->execute();
            $stmt->bind_result($id, $hashed_pass);
            if ($stmt->fetch() && password_verify($password, $hashed_pass)) {
                $_SESSION['student_id'] = $id;
                log_activity($id, "Student login");
                // پاک کردن کپچا بعد از لاگین موفق
                unset($_SESSION['captcha']);
                unset($_SESSION['captcha_display']);
                header("Location: student_login.php");
                exit;
            } else {
                echo "<script>alert('اطلاعات ورود نادرست است');</script>";
            }
            $stmt->close();
            $conn->close();
        }
        header("Location: student_login.php");
        exit;
    }
}

// دریافت تعداد پیام‌های خوانده نشده
if (isset($_SESSION['student_id'])) {
    $unread_count = count_unread_messages($_SESSION['student_id']);
}
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
    <title>پنل دانش‌آموز - سیستم آزمون</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="style.css" rel="stylesheet">
    <style>
        /* استایل‌های ریسپانسیو برای موبایل */
        @media (max-width: 768px) {
            .login-container {
                padding: 15px;
            }
            
            .form-container {
                width: 100% !important;
                max-width: 100% !important;
            }
            
            .card-body {
                padding: 1.5rem !important;
            }
            
            .display-4, .display-6 {
                font-size: 2.5rem !important;
            }
            
            .sidebar {
                width: 280px;
                transform: translateX(100%);
                transition: transform 0.3s ease;
            }
            
            .sidebar.active {
                transform: translateX(0);
            }
            
            .main-content {
                margin-right: 0;
            }
            
            .sidebar-active {
                margin-right: 280px;
            }
            
            .content-body .row {
                margin-left: -8px;
                margin-right: -8px;
            }
            
            .content-body .col-md-6 {
                padding-left: 8px;
                padding-right: 8px;
            }
            
            .card-title {
                font-size: 1rem;
            }
            
            .card-text {
                font-size: 0.85rem;
            }
            
            .btn {
                padding: 0.375rem 0.75rem;
                font-size: 0.875rem;
            }
            
            .sidebar-header h3 {
                font-size: 1.25rem;
            }
            
            .nav-link span {
                font-size: 0.9rem;
            }
            
            h4 {
                font-size: 1.25rem;
            }
            
            .hamburger-menu {
                display: block !important;
                position: fixed;
                top: 15px;
                left: 15px;
                z-index: 1000;
                background: #f8f9fa;
                border: 1px solid #dee2e6;
                border-radius: 4px;
                padding: 8px 12px;
            }
            
            .main-content {
                padding-top: 60px;
            }
            
            .captcha-container {
                flex-direction: column;
                align-items: stretch !important;
            }
            
            .captcha-box {
                margin-bottom: 10px;
                text-align: center;
            }
            
            .captcha-input {
                width: 100% !important;
            }
        }
        
        @media (max-width: 576px) {
            .card-body {
                padding: 1rem !important;
            }
            
            .display-4 {
                font-size: 2rem !important;
            }
            
            .btn-custom {
                font-size: 0.9rem;
                padding: 0.5rem;
            }
            
            .sidebar {
                width: 100%;
            }
            
            .sidebar-active {
                margin-right: 100%;
            }
        }
        
        /* استایل کپچا */
        .captcha-container {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .captcha-box {
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 6px;
            padding: 10px 15px;
            font-weight: bold;
            font-size: 1.2rem;
            color: #333;
            min-width: 100px;
            text-align: center;
            user-select: none;
        }
        
        .captcha-input {
            flex: 1;
        }
        
        .refresh-captcha {
            cursor: pointer;
            color: #0d6efd;
            transition: color 0.2s;
        }
        
        .refresh-captcha:hover {
            color: #0a58ca;
        }
        
        /* انیمیشن‌ها */
        .fade-in {
            animation: fadeIn 0.5s ease forwards;
            opacity: 0;
        }
        
        @keyframes fadeIn {
            to {
                opacity: 1;
            }
        }
        
        /* بهبود نمایش در موبایل */
        .mobile-optimized {
            font-size: 0.9rem;
        }
        
        .mobile-optimized-sm {
            font-size: 0.85rem;
        }
    </style>
</head>
<body>
    <?php if (isset($_SESSION['student_id'])): ?>
        <!-- سایدبار دانش‌آموزی -->
        <div class="sidebar">
            <div class="sidebar-header">
                <h3>🎒 پنل دانش‌آموز</h3>
                <small class="text-white-50 mobile-optimized-sm">خوش آمدید <?php echo htmlspecialchars($student_name); ?></small>
            </div>
            
            <nav class="sidebar-nav">
                <a href="student_login.php" class="nav-link active">
                    <i class="bi bi-house"></i>
                    <span class="mobile-optimized">داشبورد</span>
                </a>
                
                <a href="report_card.php" class="nav-link">
                    <i class="bi bi-file-earmark-text"></i>
                    <span class="mobile-optimized">کارنامه تحصیلی</span>
                </a>
                
                <a href="enter_scores.php" class="nav-link">
                    <i class="bi bi-pencil-square"></i>
                    <span class="mobile-optimized">ورود نمرات</span>
                </a>
                
                <a href="student_download_exam.php" class="nav-link">
    <i class="bi bi-cloud-download"></i>
    <span class="mobile-optimized">دانلود فایل آزمون</span>
</a>
                
                <a href="student_progress.php" class="nav-link">
                    <i class="bi bi-graph-up"></i>
                    <span class="mobile-optimized">مقایسه پیشرفت</span>
                </a>
                
                <a href="student_homework.php" class="nav-link">
                    <i class="bi bi-journal-check"></i>
                    <span class="mobile-optimized">تکالیف من</span>
                </a>
                
                <a href="student_messages.php" class="nav-link">
                    <i class="bi bi-chat-dots"></i>
                    <span class="mobile-optimized">پیام‌ها</span>
                    <?php if ($unread_count > 0): ?>
                        <span class="badge bg-danger ms-auto"><?php echo $unread_count; ?></span>
                    <?php endif; ?>
                </a>
                
                <!-- لینک تغییر رمز -->
                <a href="student_change_password.php" class="nav-link">
                    <i class="bi bi-key"></i>
                    <span class="mobile-optimized">تغییر رمز عبور</span>
                </a>
                
                <a href="request_edit.php" class="nav-link">
                    <i class="bi bi-arrow-clockwise"></i>
                    <span class="mobile-optimized">درخواست ویرایش</span>
                </a>
                
                <div class="mt-auto p-3">
                    <div class="d-grid gap-2">
                        <a href="logout.php" class="btn btn-danger btn-sm">
                            <i class="bi bi-box-arrow-left"></i> <span class="mobile-optimized">خروج از سیستم</span>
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
                        <h4 class="mb-0 text-dark">داشبورد دانش‌آموز</h4>
                        <small class="text-muted mobile-optimized-sm">سیستم آزمون دبیرستان فرهنگ جیرفت</small>
                    </div>
                    <button class="hamburger-menu d-lg-none">
                        <i class="bi bi-list"></i>
                    </button>
                </div>
            </header>

            <!-- بدنه محتوا -->
            <div class="content-body">
                <div class="row">
                    <!-- کارت‌های عملیات سریع -->
                    <div class="col-lg-8 mb-4">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <div class="card card-hover h-100">
                                    <div class="card-body text-center p-3 p-md-4">
                                        <div class="text-primary mb-2 mb-md-3">
                                            <i class="bi bi-file-earmark-text" style="font-size: 2.5rem;"></i>
                                        </div>
                                        <h5 class="card-title mobile-optimized">کارنامه تحصیلی</h5>
                                        <p class="card-text text-muted mobile-optimized-sm">مشاهده کارنامه و نتایج آزمون‌ها</p>
                                        <a href="report_card.php" class="btn btn-primary w-100 btn-sm">
                                            <i class="bi bi-eye"></i> مشاهده کارنامه
                                        </a>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <div class="card card-hover h-100">
                                    <div class="card-body text-center p-3 p-md-4">
                                        <div class="text-success mb-2 mb-md-3">
                                            <i class="bi bi-pencil-square" style="font-size: 2.5rem;"></i>
                                        </div>
                                        <h5 class="card-title mobile-optimized">ورود نمرات</h5>
                                        <p class="card-text text-muted mobile-optimized-sm">ثبت نمرات آزمون‌های جدید</p>
                                        <a href="enter_scores.php" class="btn btn-success w-100 btn-sm">
                                            <i class="bi bi-plus-circle"></i> ورود نمرات
                                        </a>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <div class="card card-hover h-100">
                                    <div class="card-body text-center p-3 p-md-4">
                                        <div class="text-warning mb-2 mb-md-3">
                                            <i class="bi bi-graph-up" style="font-size: 2.5rem;"></i>
                                        </div>
                                        <h5 class="card-title mobile-optimized">مقایسه پیشرفت</h5>
                                        <p class="card-text text-muted mobile-optimized-sm">تحلیل روند پیشرفت تحصیلی</p>
                                        <a href="student_progress.php" class="btn btn-warning w-100 btn-sm">
                                            <i class="bi bi-bar-chart"></i> تحلیل پیشرفت
                                        </a>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <div class="card card-hover h-100">
                                    <div class="card-body text-center p-3 p-md-4">
                                        <div class="text-info mb-2 mb-md-3">
                                            <i class="bi bi-journal-check" style="font-size: 2.5rem;"></i>
                                        </div>
                                        <h5 class="card-title mobile-optimized">تکالیف</h5>
                                        <p class="card-text text-muted mobile-optimized-sm">مدیریت تکالیف و فعالیت‌ها</p>
                                        <a href="student_homework.php" class="btn btn-info w-100 btn-sm">
                                            <i class="bi bi-list-check"></i> مشاهده تکالیف
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- پنل اطلاعات -->
                    <div class="col-lg-4 mb-4">
                        <div class="card h-100">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0 mobile-optimized"><i class="bi bi-info-circle"></i> اطلاعات دانش‌آموز</h5>
                            </div>
                            <div class="card-body">
                                <div class="text-center mb-3">
                                    <div class="bg-primary rounded-circle d-inline-flex align-items-center justify-content-center" 
                                         style="width: 60px; height: 60px;">
                                        <i class="bi bi-person-fill text-white" style="font-size: 1.8rem;"></i>
                                    </div>
                                </div>
                                <div class="list-group list-group-flush mobile-optimized">
                                    <div class="list-group-item d-flex justify-content-between align-items-center py-2">
                                        <span>نام:</span>
                                        <strong><?php echo htmlspecialchars($student_name); ?></strong>
                                    </div>
                                    <div class="list-group-item d-flex justify-content-between align-items-center py-2">
                                        <span>وضعیت:</span>
                                        <span class="badge bg-success">فعال</span>
                                    </div>
                                    <div class="list-group-item d-flex justify-content-between align-items-center py-2">
                                        <span>پیام‌های جدید:</span>
                                        <span class="badge bg-danger"><?php echo $unread_count; ?></span>
                                    </div>
                                    <div class="list-group-item d-flex justify-content-between align-items-center py-2">
                                        <span>آخرین ورود:</span>
                                        <small class="text-muted">هم اکنون</small>
                                    </div>
                                </div>
                                <!-- دکمه تغییر رمز در پنل -->
                                <div class="mt-3">
                                    <a href="student_change_password.php" class="btn btn-outline-primary w-100 btn-sm">
                                        <i class="bi bi-key"></i> تغییر رمز عبور
                                    </a>
                                </div>
                            </div>
                        </div>
                        
                        <!-- اعلانات -->
                        <div class="card mt-3">
                            <div class="card-header bg-warning text-dark">
                                <h5 class="mb-0 mobile-optimized"><i class="bi bi-bell"></i> اعلانات مهم</h5>
                            </div>
                            <div class="card-body">
                                <div class="alert alert-info py-2 mb-2 mobile-optimized-sm">
                                    <i class="bi bi-info-circle"></i>
                                    لطفاً نمرات آزمون‌ها را به موقع وارد کنید.
                                </div>
                                <div class="alert alert-warning py-2 mobile-optimized-sm">
                                    <i class="bi bi-exclamation-triangle"></i>
                                    برای ویرایش نمرات از بخش درخواست ویرایش اقدام کنید.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    <?php else: ?>
        <!-- صفحه ورود -->
        <div class="login-container d-flex align-items-center justify-content-center min-vh-100">
            <div class="form-container w-100" style="max-width: 450px;">
                <div class="card card-hover border-0 shadow-sm">
                    <div class="card-body p-4 p-md-5">
                        <div class="text-center mb-4">
                            <div class="bg-primary rounded-circle d-inline-flex align-items-center justify-content-center mb-3" 
                                 style="width: 70px; height: 70px;">
                                <i class="bi bi-person-check text-white" style="font-size: 1.8rem;"></i>
                            </div>
                            <h2 class="text-primary h4 mb-2">ورود دانش‌آموز</h2>
                            <p class="text-muted mobile-optimized-sm mb-0">لطفاً اطلاعات حساب کاربری خود را وارد کنید</p>
                        </div>
                        
                        <form method="post" id="loginForm">
                            <div class="mb-3">
                                <label for="code" class="form-label mobile-optimized-sm">کد دانش‌آموزی</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-end-0">
                                        <i class="bi bi-person-vcard text-primary"></i>
                                    </span>
                                    <input type="text" name="code" id="code" class="form-control border-start-0 mobile-optimized" 
                                           placeholder="کد دانش‌آموزی" required>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label for="password" class="form-label mobile-optimized-sm">رمز عبور</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-end-0">
                                        <i class="bi bi-lock text-primary"></i>
                                    </span>
                                    <input type="password" name="password" id="password" class="form-control border-start-0 mobile-optimized" 
                                           placeholder="رمز عبور" required>
                                </div>
                            </div>
                            
                            <!-- بخش کپچا -->
                            <div class="mb-4">
                                <label for="captcha" class="form-label mobile-optimized-sm">کد امنیتی</label>
                                <div class="captcha-container">
                                    <div class="captcha-box">
                                        <?php echo $_SESSION['captcha_display'] ?? '? + ?'; ?> = ?
                                    </div>
                                    <input type="text" name="captcha" id="captcha" 
                                           class="form-control captcha-input mobile-optimized" 
                                           placeholder="جواب را وارد کنید" required maxlength="2">
                                    <div class="refresh-captcha" onclick="refreshCaptcha()" title="تغییر کد">
                                        <i class="bi bi-arrow-clockwise" style="font-size: 1.2rem;"></i>
                                    </div>
                                </div>
                            </div>
                            
                            <button type="submit" class="btn btn-primary btn-custom w-100 py-2 mb-3 mobile-optimized">
                                <i class="bi bi-box-arrow-in-right"></i> ورود به سیستم
                            </button>
                        </form>
                        
                        <div class="text-center">
                            <a href="index.php" class="btn btn-outline-secondary w-100 mobile-optimized">
                                <i class="bi bi-arrow-right"></i> بازگشت به صفحه اصلی
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // مدیریت منوی همبرگر برای دانش‌آموزان
        document.addEventListener('DOMContentLoaded', function() {
            const hamburger = document.querySelector('.hamburger-menu');
            const sidebar = document.querySelector('.sidebar');
            const mainContent = document.querySelector('.main-content');

            if (hamburger && sidebar) {
                hamburger.addEventListener('click', function(e) {
                    e.stopPropagation();
                    sidebar.classList.toggle('active');
                    mainContent.classList.toggle('sidebar-active');
                });

                // بستن سایدبار هنگام کلیک خارج از آن
                document.addEventListener('click', function(event) {
                    if (window.innerWidth <= 768) {
                        if (sidebar.classList.contains('active') && 
                            !sidebar.contains(event.target) && 
                            !hamburger.contains(event.target)) {
                            sidebar.classList.remove('active');
                            mainContent.classList.remove('sidebar-active');
                        }
                    }
                });
            }

            // انیمیشن برای کارت‌ها
            const cards = document.querySelectorAll('.card-hover');
            cards.forEach((card, index) => {
                card.style.animationDelay = `${index * 0.1}s`;
                card.classList.add('fade-in');
            });
        });
        
        // تابع بروزرسانی کپچا
        function refreshCaptcha() {
            fetch('captcha_ajax.php?action=refresh')
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        document.querySelector('.captcha-box').textContent = data.captcha_display + ' = ?';
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    // اگر AJAX کار نکرد، صفحه را رفرش کن
                    location.reload();
                });
        }
        
        // پیشگیری از ارسال فرم با Enter در فیلد کپچا
        document.getElementById('captcha')?.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && e.target.id === 'captcha') {
                e.preventDefault();
                document.getElementById('loginForm').submit();
            }
        });
    </script>
</body>
</html>
<?php ob_end_flush(); ?>