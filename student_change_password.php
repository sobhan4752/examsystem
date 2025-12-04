<?php
// File: student_change_password.php
ob_start();
session_start();
require 'db_connect.php';

if (!isset($_SESSION['student_id'])) {
    header("Location: student_login.php");
    exit;
}

$message = '';
$message_type = ''; // success, danger, warning

// دریافت اطلاعات دانش‌آموز
$conn = get_db_connection();
$stmt = $conn->prepare("SELECT name, code FROM users WHERE id = ? AND role = 'student'");
$stmt->bind_param("i", $_SESSION['student_id']);
$stmt->execute();
$stmt->bind_result($student_name, $student_code);
$stmt->fetch();
$stmt->close();

// پردازش تغییر رمز
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $current_password = filter_input(INPUT_POST, 'current_password', FILTER_SANITIZE_STRING);
    $new_password = filter_input(INPUT_POST, 'new_password', FILTER_SANITIZE_STRING);
    $confirm_password = filter_input(INPUT_POST, 'confirm_password', FILTER_SANITIZE_STRING);
    
    // اعتبارسنجی
    if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
        $message = 'لطفاً تمام فیلدها را پر کنید';
        $message_type = 'danger';
    } elseif ($new_password != $confirm_password) {
        $message = 'رمز عبور جدید و تأیید آن مطابقت ندارند';
        $message_type = 'danger';
    } elseif (strlen($new_password) < 6) {
        $message = 'رمز عبور جدید باید حداقل ۶ کاراکتر باشد';
        $message_type = 'danger';
    } else {
        // بررسی رمز فعلی
        $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->bind_param("i", $_SESSION['student_id']);
        $stmt->execute();
        $stmt->bind_result($hashed_password);
        $stmt->fetch();
        $stmt->close();
        
        if (password_verify($current_password, $hashed_password)) {
            // بروزرسانی رمز جدید
            $new_hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->bind_param("si", $new_hashed_password, $_SESSION['student_id']);
            
            if ($stmt->execute()) {
                $message = 'رمز عبور با موفقیت تغییر یافت';
                $message_type = 'success';
                log_activity($_SESSION['student_id'], "Password changed");
                
                // پاک کردن فیلدها
                $_POST = array();
            } else {
                $message = 'خطا در بروزرسانی رمز عبور';
                $message_type = 'danger';
            }
            $stmt->close();
        } else {
            $message = 'رمز عبور فعلی نادرست است';
            $message_type = 'danger';
        }
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
    <title>تغییر رمز عبور - سیستم آزمون</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Vazirmatn', sans-serif;
            background-color: #f8f9fa;
        }
        
        .change-password-container {
            max-width: 500px;
            margin: 50px auto;
            padding: 20px;
        }
        
        .card {
            border-radius: 12px;
            border: none;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
        }
        
        .card-header {
            border-radius: 12px 12px 0 0 !important;
            padding: 1.2rem;
        }
        
        .form-label {
            font-weight: 500;
            margin-bottom: 0.5rem;
        }
        
        .input-group-text {
            background-color: #f8f9fa;
        }
        
        .btn-custom {
            padding: 0.6rem 1.5rem;
            font-weight: 500;
        }
        
        .password-strength {
            height: 5px;
            border-radius: 3px;
            margin-top: 5px;
            transition: all 0.3s;
        }
        
        .strength-weak { background-color: #dc3545; width: 25%; }
        .strength-fair { background-color: #fd7e14; width: 50%; }
        .strength-good { background-color: #ffc107; width: 75%; }
        .strength-strong { background-color: #28a745; width: 100%; }
        
        @media (max-width: 576px) {
            .change-password-container {
                margin: 20px auto;
                padding: 15px;
            }
            
            .card-header h4 {
                font-size: 1.1rem;
            }
            
            .btn-custom {
                width: 100%;
            }
        }
        
        .back-btn {
            text-decoration: none;
            transition: all 0.3s;
        }
        
        .back-btn:hover {
            transform: translateX(-3px);
        }
    </style>
</head>
<body>
    <div class="change-password-container">
        <div class="card">
            <div class="card-header bg-primary text-white">
                <div class="d-flex justify-content-between align-items-center">
                    <h4 class="mb-0"><i class="bi bi-key"></i> تغییر رمز عبور</h4>
                    <a href="student_login.php" class="back-btn text-white">
                        <i class="bi bi-arrow-right"></i> بازگشت
                    </a>
                </div>
            </div>
            <div class="card-body p-4">
                <?php if ($message): ?>
                    <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                        <?php echo $message; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <div class="mb-4 text-center">
                    <div class="bg-light rounded-circle d-inline-flex align-items-center justify-content-center mb-3" 
                         style="width: 70px; height: 70px;">
                        <i class="bi bi-person-check text-primary" style="font-size: 1.8rem;"></i>
                    </div>
                    <h5 class="text-dark"><?php echo htmlspecialchars($student_name); ?></h5>
                    <small class="text-muted">کد دانش‌آموزی: <?php echo htmlspecialchars($student_code); ?></small>
                </div>
                
                <form method="post" id="changePasswordForm">
                    <div class="mb-3">
                        <label for="current_password" class="form-label">رمز عبور فعلی</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0">
                                <i class="bi bi-lock text-primary"></i>
                            </span>
                            <input type="password" name="current_password" id="current_password" 
                                   class="form-control border-start-0" required>
                            <button type="button" class="input-group-text toggle-password" data-target="current_password">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="new_password" class="form-label">رمز عبور جدید</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0">
                                <i class="bi bi-lock-fill text-primary"></i>
                            </span>
                            <input type="password" name="new_password" id="new_password" 
                                   class="form-control border-start-0" required minlength="6">
                            <button type="button" class="input-group-text toggle-password" data-target="new_password">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                        <div class="password-strength" id="passwordStrength"></div>
                        <small class="form-text text-muted">حداقل ۶ کاراکتر</small>
                    </div>
                    
                    <div class="mb-4">
                        <label for="confirm_password" class="form-label">تأیید رمز عبور جدید</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0">
                                <i class="bi bi-lock-fill text-primary"></i>
                            </span>
                            <input type="password" name="confirm_password" id="confirm_password" 
                                   class="form-control border-start-0" required>
                            <button type="button" class="input-group-text toggle-password" data-target="confirm_password">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                        <div id="passwordMatch" class="mt-1"></div>
                    </div>
                    
                    <div class="d-grid gap-2">
                        <button type="submit" class="btn btn-primary btn-custom">
                            <i class="bi bi-check-circle"></i> تغییر رمز عبور
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // نمایش/مخفی کردن رمز عبور
            document.querySelectorAll('.toggle-password').forEach(button => {
                button.addEventListener('click', function() {
                    const targetId = this.getAttribute('data-target');
                    const input = document.getElementById(targetId);
                    const icon = this.querySelector('i');
                    
                    if (input.type === 'password') {
                        input.type = 'text';
                        icon.classList.remove('bi-eye');
                        icon.classList.add('bi-eye-slash');
                    } else {
                        input.type = 'password';
                        icon.classList.remove('bi-eye-slash');
                        icon.classList.add('bi-eye');
                    }
                });
            });
            
            // بررسی قدرت رمز عبور
            const newPasswordInput = document.getElementById('new_password');
            const passwordStrength = document.getElementById('passwordStrength');
            const confirmPasswordInput = document.getElementById('confirm_password');
            const passwordMatch = document.getElementById('passwordMatch');
            
            newPasswordInput.addEventListener('input', function() {
                const password = this.value;
                let strength = 0;
                
                if (password.length >= 6) strength++;
                if (password.length >= 8) strength++;
                if (/[A-Z]/.test(password)) strength++;
                if (/[0-9]/.test(password)) strength++;
                if (/[^A-Za-z0-9]/.test(password)) strength++;
                
                passwordStrength.className = 'password-strength';
                
                if (password.length === 0) {
                    passwordStrength.style.width = '0%';
                } else if (strength <= 1) {
                    passwordStrength.classList.add('strength-weak');
                } else if (strength <= 2) {
                    passwordStrength.classList.add('strength-fair');
                } else if (strength <= 3) {
                    passwordStrength.classList.add('strength-good');
                } else {
                    passwordStrength.classList.add('strength-strong');
                }
            });
            
            // بررسی مطابقت رمز عبور
            function checkPasswordMatch() {
                if (newPasswordInput.value && confirmPasswordInput.value) {
                    if (newPasswordInput.value === confirmPasswordInput.value) {
                        passwordMatch.innerHTML = '<small class="text-success"><i class="bi bi-check-circle"></i> رمز عبور مطابقت دارد</small>';
                        return true;
                    } else {
                        passwordMatch.innerHTML = '<small class="text-danger"><i class="bi bi-x-circle"></i> رمز عبور مطابقت ندارد</small>';
                        return false;
                    }
                }
                return false;
            }
            
            confirmPasswordInput.addEventListener('input', checkPasswordMatch);
            newPasswordInput.addEventListener('input', checkPasswordMatch);
            
            // اعتبارسنجی فرم
            document.getElementById('changePasswordForm').addEventListener('submit', function(e) {
                if (!checkPasswordMatch()) {
                    e.preventDefault();
                    alert('رمز عبور جدید و تأیید آن مطابقت ندارند');
                    return;
                }
                
                if (newPasswordInput.value.length < 6) {
                    e.preventDefault();
                    alert('رمز عبور جدید باید حداقل ۶ کاراکتر باشد');
                    return;
                }
            });
        });
    </script>
</body>
</html>
<?php ob_end_flush(); ?>