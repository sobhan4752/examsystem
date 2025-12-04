<?php
// File: db_setup.php
session_start();

// اطلاعات اتصال به دیتابیس
$servername = "localhost";
$username = "xsmdyryt_fa3";
$password = "F]T[TJyWpWqdeXES";
$dbname = "xsmdyryt_fa6";

// ایجاد اتصال
$conn = new mysqli($servername, $username, $password);

// بررسی اتصال
if ($conn->connect_error) {
    die("خطا در اتصال به دیتابیس: " . $conn->connect_error);
}

// ایجاد دیتابیس اگر وجود ندارد
$sql_create_db = "CREATE DATABASE IF NOT EXISTS $dbname CHARACTER SET utf8mb4 COLLATE utf8mb4_persian_ci";
if ($conn->query($sql_create_db) === TRUE) {
    echo "<div class='alert alert-success'>✅ دیتابیس '$dbname' ایجاد یا از قبل موجود بود</div>";
} else {
    die("خطا در ایجاد دیتابیس: " . $conn->error);
}

// انتخاب دیتابیس
$conn->select_db($dbname);

// ایجاد جدول users
$sql_users = "CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    name VARCHAR(100) NOT NULL,
    role ENUM('student', 'admin') DEFAULT 'student',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_code (code),
    INDEX idx_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_persian_ci";

if ($conn->query($sql_users) === TRUE) {
    echo "<div class='alert alert-success'>✅ جدول users ایجاد شد</div>";
} else {
    echo "<div class='alert alert-danger'>❌ خطا در ایجاد جدول users: " . $conn->error . "</div>";
}

// ایجاد جدول lessons با فیلد coefficient
$sql_lessons = "CREATE TABLE IF NOT EXISTS lessons (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) UNIQUE NOT NULL,
    total_questions INT DEFAULT 20,
    coefficient DECIMAL(3,1) DEFAULT 1.0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_persian_ci";

if ($conn->query($sql_lessons) === TRUE) {
    echo "<div class='alert alert-success'>✅ جدول lessons ایجاد شد</div>";
} else {
    echo "<div class='alert alert-danger'>❌ خطا در ایجاد جدول lessons: " . $conn->error . "</div>";
}

// ایجاد جدول exams
$sql_exams = "CREATE TABLE IF NOT EXISTS exams (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    jalali_date VARCHAR(10) NOT NULL,
    status ENUM('active', 'inactive', 'pending') DEFAULT 'pending',
    show_rank TINYINT(1) DEFAULT 1,
    show_traz TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_status (status),
    INDEX idx_date (jalali_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_persian_ci";

if ($conn->query($sql_exams) === TRUE) {
    echo "<div class='alert alert-success'>✅ جدول exams ایجاد شد</div>";
} else {
    echo "<div class='alert alert-danger'>❌ خطا در ایجاد جدول exams: " . $conn->error . "</div>";
}

// ایجاد جدول scores
$sql_scores = "CREATE TABLE IF NOT EXISTS scores (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    exam_id INT NOT NULL,
    lesson_id INT NOT NULL,
    correct INT DEFAULT 0,
    wrong INT DEFAULT 0,
    unanswered INT DEFAULT 0,
    percent DECIMAL(5,2) DEFAULT 0,
    traz DECIMAL(8,2) DEFAULT 0,
    approved TINYINT(1) DEFAULT 0,
    entered_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE,
    FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_exam_lesson (user_id, exam_id, lesson_id),
    INDEX idx_user_id (user_id),
    INDEX idx_exam_id (exam_id),
    INDEX idx_approved (approved),
    INDEX idx_user_exam (user_id, exam_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_persian_ci";

if ($conn->query($sql_scores) === TRUE) {
    echo "<div class='alert alert-success'>✅ جدول scores ایجاد شد</div>";
} else {
    echo "<div class='alert alert-danger'>❌ خطا در ایجاد جدول scores: " . $conn->error . "</div>";
}

// ایجاد جدول edit_requests
$sql_requests = "CREATE TABLE IF NOT EXISTS edit_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    exam_id INT NOT NULL,
    status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
    requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE,
    INDEX idx_status (status),
    INDEX idx_user_id (user_id),
    INDEX idx_exam_id (exam_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_persian_ci";

if ($conn->query($sql_requests) === TRUE) {
    echo "<div class='alert alert-success'>✅ جدول edit_requests ایجاد شد</div>";
} else {
    echo "<div class='alert alert-danger'>❌ خطا در ایجاد جدول edit_requests: " . $conn->error . "</div>";
}

// ایجاد جدول logs
$sql_logs = "CREATE TABLE IF NOT EXISTS logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    action VARCHAR(255) NOT NULL,
    details TEXT,
    ip VARCHAR(45),
    logged_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user_id (user_id),
    INDEX idx_logged_at (logged_at),
    INDEX idx_action (action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_persian_ci";

if ($conn->query($sql_logs) === TRUE) {
    echo "<div class='alert alert-success'>✅ جدول logs ایجاد شد</div>";
} else {
    echo "<div class='alert alert-danger'>❌ خطا در ایجاد جدول logs: " . $conn->error . "</div>";
}

// ایجاد جدول access_controls
$sql_access = "CREATE TABLE IF NOT EXISTS access_controls (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    page VARCHAR(100) NOT NULL,
    allowed TINYINT(1) DEFAULT 1,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_page (user_id, page),
    INDEX idx_user_id (user_id),
    INDEX idx_page (page)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_persian_ci";

if ($conn->query($sql_access) === TRUE) {
    echo "<div class='alert alert-success'>✅ جدول access_controls ایجاد شد</div>";
} else {
    echo "<div class='alert alert-danger'>❌ خطا در ایجاد جدول access_controls: " . $conn->error . "</div>";
}

// اضافه کردن ادمین پیشفرض
$admin_code = 'admin';
$admin_name = 'مدیر سیستم';
$admin_password = password_hash('admin123', PASSWORD_DEFAULT);

$check_admin = $conn->prepare("SELECT id FROM users WHERE code = ?");
$check_admin->bind_param("s", $admin_code);
$check_admin->execute();
$check_admin->store_result();

if ($check_admin->num_rows == 0) {
    $stmt = $conn->prepare("INSERT INTO users (code, password, name, role) VALUES (?, ?, ?, 'admin')");
    $stmt->bind_param("sss", $admin_code, $admin_password, $admin_name);
    
    if ($stmt->execute()) {
        echo "<div class='alert alert-success'>✅ ادمین پیشفرض ایجاد شد</div>";
        echo "<div class='alert alert-info'>🔐 اطلاعات ورود ادمین:<br>کد: <strong>admin</strong><br>رمز: <strong>admin123</strong></div>";
    } else {
        echo "<div class='alert alert-danger'>❌ خطا در ایجاد ادمین: " . $stmt->error . "</div>";
    }
    $stmt->close();
} else {
    echo "<div class='alert alert-warning'>⚠️ ادمین از قبل وجود دارد</div>";
}
$check_admin->close();

// اضافه کردن دروس پیشفرض با ضرایب
$default_lessons = [
    ['ریاضی', 20, 3.0],
    ['علوم', 20, 2.0],
    ['پیام', 20, 1.0],
    ['ادبیات', 20, 2.0],
    ['مطالعات', 20, 1.0],
    ['عربی', 20, 2.0],
    ['دینی', 20, 1.0],
    ['زبان انگلیسی', 20, 2.0]
];

foreach ($default_lessons as $lesson) {
    $check_lesson = $conn->prepare("SELECT id FROM lessons WHERE name = ?");
    $check_lesson->bind_param("s", $lesson[0]);
    $check_lesson->execute();
    $check_lesson->store_result();
    
    if ($check_lesson->num_rows == 0) {
        $stmt = $conn->prepare("INSERT INTO lessons (name, total_questions, coefficient) VALUES (?, ?, ?)");
        $stmt->bind_param("sid", $lesson[0], $lesson[1], $lesson[2]);
        
        if ($stmt->execute()) {
            echo "<div class='alert alert-success'>✅ درس '{$lesson[0]}' با ضریب {$lesson[2]} ایجاد شد</div>";
        } else {
            echo "<div class='alert alert-danger'>❌ خطا در ایجاد درس '{$lesson[0]}': " . $stmt->error . "</div>";
        }
        $stmt->close();
    } else {
        echo "<div class='alert alert-warning'>⚠️ درس '{$lesson[0]}' از قبل وجود دارد</div>";
    }
    $check_lesson->close();
}

// ایجاد یک دانش‌آموز نمونه
$sample_student_code = 'student1';
$sample_student_name = 'دانش‌آموز نمونه';
$sample_student_password = password_hash('123456', PASSWORD_DEFAULT);

$check_student = $conn->prepare("SELECT id FROM users WHERE code = ?");
$check_student->bind_param("s", $sample_student_code);
$check_student->execute();
$check_student->store_result();

if ($check_student->num_rows == 0) {
    $stmt = $conn->prepare("INSERT INTO users (code, password, name, role) VALUES (?, ?, ?, 'student')");
    $stmt->bind_param("sss", $sample_student_code, $sample_student_password, $sample_student_name);
    
    if ($stmt->execute()) {
        echo "<div class='alert alert-success'>✅ دانش‌آموز نمونه ایجاد شد</div>";
        echo "<div class='alert alert-info'>👤 اطلاعات ورود دانش‌آموز نمونه:<br>کد: <strong>student1</strong><br>رمز: <strong>123456</strong></div>";
    } else {
        echo "<div class='alert alert-danger'>❌ خطا در ایجاد دانش‌آموز نمونه: " . $stmt->error . "</div>";
    }
    $stmt->close();
}
$check_student->close();

// ایجاد یک آزمون نمونه
$sample_exam_name = 'آزمون نمونه اول';
$sample_jalali_date = '1403/01/15';

$check_exam = $conn->prepare("SELECT id FROM exams WHERE name = ? AND jalali_date = ?");
$check_exam->bind_param("ss", $sample_exam_name, $sample_jalali_date);
$check_exam->execute();
$check_exam->store_result();

if ($check_exam->num_rows == 0) {
    $stmt = $conn->prepare("INSERT INTO exams (name, jalali_date, status) VALUES (?, ?, 'active')");
    $stmt->bind_param("ss", $sample_exam_name, $sample_jalali_date);
    
    if ($stmt->execute()) {
        echo "<div class='alert alert-success'>✅ آزمون نمونه ایجاد شد</div>";
    } else {
        echo "<div class='alert alert-danger'>❌ خطا در ایجاد آزمون نمونه: " . $stmt->error . "</div>";
    }
    $stmt->close();
}
$check_exam->close();

$conn->close();
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>راه‌اندازی سیستم آزمون</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Vazirmatn', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 2rem 0;
        }
        .setup-container {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            border-radius: 20px;
            padding: 2rem;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
        }
        .header {
            text-align: center;
            margin-bottom: 2rem;
            padding-bottom: 1rem;
            border-bottom: 3px solid #f8f9fa;
        }
        .alert {
            border: none;
            border-radius: 12px;
            margin-bottom: 1rem;
            padding: 1rem 1.5rem;
        }
        .next-steps {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            border-radius: 15px;
            padding: 2rem;
            margin-top: 2rem;
        }
        .step-item {
            display: flex;
            align-items: center;
            margin-bottom: 1rem;
            padding: 1rem;
            background: rgba(255,255,255,0.1);
            border-radius: 10px;
        }
        .step-number {
            background: white;
            color: #4facfe;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-left: 1rem;
            flex-shrink: 0;
        }
    </style>
</head>
<body>
    <div class="setup-container">
        <div class="header">
            <h1 class="text-primary mb-3">🚀 راه‌اندازی سیستم آزمون</h1>
            <p class="text-muted">در حال ایجاد ساختار دیتابیس و داده‌های اولیه...</p>
        </div>

        <div class="progress mb-4" style="height: 10px;">
            <div class="progress-bar progress-bar-striped progress-bar-animated" 
                 role="progressbar" 
                 style="width: 100%" 
                 aria-valuenow="100" 
                 aria-valuemin="0" 
                 aria-valuemax="100">
            </div>
        </div>

        <h4 class="mb-3">📊 وضعیت ایجاد جداول:</h4>
        
        <?php
        // محتوای PHP که در بالا اجرا شده، اینجا نمایش داده می‌شود
        ?>

        <div class="next-steps">
            <h4 class="text-white mb-4">🎯 مراحل بعدی:</h4>
            
            <div class="step-item">
                <div class="step-number">1</div>
                <div>
                    <strong>ورود به پنل مدیریت</strong>
                    <small class="d-block">با اطلاعات ادمین وارد شوید</small>
                </div>
            </div>
            
            <div class="step-item">
                <div class="step-number">2</div>
                <div>
                    <strong>افزودن دانش‌آموزان</strong>
                    <small class="d-block">دانش‌آموزان جدید را اضافه کنید</small>
                </div>
            </div>
            
            <div class="step-item">
                <div class="step-number">3</div>
                <div>
                    <strong>ایجاد آزمون‌ها</strong>
                    <small class="d-block">آزمون‌های جدید را تعریف کنید</small>
                </div>
            </div>
            
            <div class="step-item">
                <div class="step-number">4</div>
                <div>
                    <strong>تنظیم ضرایب</strong>
                    <small class="d-block">ضرایب دروس را تنظیم کنید</small>
                </div>
            </div>
        </div>

        <div class="text-center mt-4">
            <a href="admin_login.php" class="btn btn-primary btn-lg me-3">ورود به پنل مدیریت</a>
            <a href="index.php" class="btn btn-outline-primary btn-lg">بازگشت به صفحه اصلی</a>
        </div>

        <div class="alert alert-info mt-4 text-center">
            <strong>💡 نکته:</strong> پس از اولین ورود، حتماً رمز عبور ادمین را تغییر دهید.
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // اسکرول به پایین صفحه برای نمایش نتایج
        window.scrollTo(0, document.body.scrollHeight);
        
        // نمایش انیمیشن برای المان‌ها
        document.addEventListener('DOMContentLoaded', function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach((alert, index) => {
                setTimeout(() => {
                    alert.style.opacity = '0';
                    alert.style.transform = 'translateY(-10px)';
                    alert.style.transition = 'all 0.5s ease';
                    
                    setTimeout(() => {
                        alert.style.opacity = '1';
                        alert.style.transform = 'translateY(0)';
                    }, 50);
                }, index * 100);
            });
        });
    </script>
</body>
</html>