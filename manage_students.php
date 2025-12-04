<?php
// File: manage_students.php - نسخه کاملاً اصلاح شده
ob_start();
session_start();
require 'db_connect.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit;
}

// Handle student edit
if (isset($_POST['edit_student'])) {
    if (!validate_csrf_token($_POST['csrf_token'])) die("CSRF invalid");
    $id = intval($_POST['student_id']);
    $code = filter_input(INPUT_POST, 'student_code', FILTER_SANITIZE_STRING);
    $name = filter_input(INPUT_POST, 'student_name', FILTER_SANITIZE_STRING);
    $password = !empty($_POST['student_pass']) ? password_hash(filter_input(INPUT_POST, 'student_pass', FILTER_SANITIZE_STRING), PASSWORD_BCRYPT) : null;

    $conn = get_db_connection();
    $check = $conn->prepare("SELECT id FROM users WHERE code = ? AND id != ?");
    $check->bind_param("si", $code, $id);
    $check->execute();
    if ($check->get_result()->num_rows > 0) {
        echo "<script>
            alert('کد دانش‌آموزی تکراری است');
            window.location.href = 'manage_students.php';
        </script>";
    } else {
        if ($password) {
            $stmt = $conn->prepare("UPDATE users SET code = ?, name = ?, password = ? WHERE id = ? AND role = 'student'");
            $stmt->bind_param("sssi", $code, $name, $password, $id);
        } else {
            $stmt = $conn->prepare("UPDATE users SET code = ?, name = ? WHERE id = ? AND role = 'student'");
            $stmt->bind_param("ssi", $code, $name, $id);
        }
        if ($stmt->execute()) {
            log_activity($_SESSION['admin_id'], "Edited student", "ID: $id");
            echo "<script>
                alert('اطلاعات دانش‌آموز با موفقیت ویرایش شد');
                window.location.href = 'manage_students.php';
            </script>";
        } else {
            echo "<script>alert('خطا در ویرایش دانش‌آموز');</script>";
        }
        $stmt->close();
    }
    $check->close();
    $conn->close();
}

// Handle student delete
if (isset($_GET['delete_student'])) {
    $id = intval($_GET['delete_student']);
    $conn = get_db_connection();
    $stmt = $conn->prepare("DELETE FROM users WHERE id = ? AND role = 'student'");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        log_activity($_SESSION['admin_id'], "Deleted student", "ID: $id");
        echo "<script>
            alert('دانش‌آموز با موفقیت حذف شد');
            window.location.href = 'manage_students.php';
        </script>";
    } else {
        echo "<script>alert('خطا در حذف دانش‌آموز');</script>";
    }
    $stmt->close();
    $conn->close();
}

// Fetch students
$conn = get_db_connection();
$students = $conn->query("SELECT * FROM users WHERE role = 'student' ORDER BY name");
$conn->close();
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مدیریت دانش‌آموزان</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Vazirmatn', sans-serif;
            background: #f8f9fa;
        }
        .modal {
            backdrop-filter: blur(5px);
        }
        .modal-content {
            border: none;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
        }
        .modal-backdrop {
            background-color: rgba(0,0,0,0.5);
        }
        .modal-header {
            border-bottom: 2px solid #dee2e6;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px 15px 0 0;
        }
        .student-card {
            background: white;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
            border: 1px solid #e9ecef;
        }
        .student-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 20px rgba(0,0,0,0.15);
        }
    </style>
</head>
<body>
    <div class="container mt-4">
        <div class="card shadow-lg border-0">
            <div class="card-header bg-primary text-white py-3">
                <div class="d-flex justify-content-between align-items-center">
                    <h2 class="mb-0">👥 مدیریت دانش‌آموزان</h2>
                    <a href="admin_panel.php" class="btn btn-light">
                        <i class="bi bi-arrow-right"></i> بازگشت به پنل
                    </a>
                </div>
            </div>
            <div class="card-body p-4">
                <div class="row">
                    <?php while ($student = $students->fetch_assoc()): ?>
                        <div class="col-md-6 col-lg-4 mb-4">
                            <div class="student-card">
                                <div class="d-flex justify-content-between align-items-start mb-3">
                                    <h5 class="text-primary mb-0"><?php echo htmlspecialchars($student['name']); ?></h5>
                                    <span class="badge bg-secondary"><?php echo htmlspecialchars($student['code']); ?></span>
                                </div>
                                <div class="text-muted mb-3">
                                    <small>
                                        <i class="bi bi-calendar"></i>
                                        <?php echo date('Y/m/d', strtotime($student['created_at'])); ?>
                                    </small>
                                </div>
                                <div class="d-flex gap-2">
                                    <button type="button" class="btn btn-warning btn-sm flex-fill" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="#editStudentModal<?php echo $student['id']; ?>">
                                        <i class="bi bi-pencil"></i> ویرایش
                                    </button>
                                    <a href="?delete_student=<?php echo $student['id']; ?>" 
                                       class="btn btn-danger btn-sm"
                                       onclick="return confirm('آیا از حذف دانش‌آموز <?php echo htmlspecialchars($student['name']); ?> مطمئن هستید؟')">
                                        <i class="bi bi-trash"></i> حذف
                                    </a>
                                </div>
                            </div>
                        </div>

                        <!-- مودال ویرایش دانش‌آموز -->
                        <div class="modal fade" id="editStudentModal<?php echo $student['id']; ?>" tabindex="-1" 
                             aria-labelledby="editStudentModalLabel<?php echo $student['id']; ?>" aria-hidden="true"
                             data-bs-backdrop="static" data-bs-keyboard="false">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title" id="editStudentModalLabel<?php echo $student['id']; ?>">
                                            <i class="bi bi-pencil"></i> ویرایش دانش‌آموز
                                        </h5>
                                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>
                                    <div class="modal-body">
                                        <form method="post" id="editStudentForm<?php echo $student['id']; ?>">
                                            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                            <input type="hidden" name="student_id" value="<?php echo $student['id']; ?>">
                                            
                                            <div class="mb-3">
                                                <label class="form-label">کد دانش‌آموزی</label>
                                                <input type="text" name="student_code" class="form-control" 
                                                       value="<?php echo htmlspecialchars($student['code']); ?>" required>
                                            </div>
                                            
                                            <div class="mb-3">
                                                <label class="form-label">نام کامل</label>
                                                <input type="text" name="student_name" class="form-control" 
                                                       value="<?php echo htmlspecialchars($student['name']); ?>" required>
                                            </div>
                                            
                                            <div class="mb-3">
                                                <label class="form-label">رمز عبور جدید (اختیاری)</label>
                                                <input type="password" name="student_pass" class="form-control" 
                                                       placeholder="رمز جدید (خالی برای بدون تغییر)">
                                                <small class="form-text text-muted">در صورت تغییر رمز، رمز جدید را وارد کنید</small>
                                            </div>
                                        </form>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                                            <i class="bi bi-x-circle"></i> انصراف
                                        </button>
                                        <button type="submit" form="editStudentForm<?php echo $student['id']; ?>" 
                                                name="edit_student" class="btn btn-primary">
                                            <i class="bi bi-check-lg"></i> ذخیره تغییرات
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endwhile; ?>
                </div>

                <?php if ($students->num_rows == 0): ?>
                    <div class="text-center py-5">
                        <i class="bi bi-people display-1 text-muted"></i>
                        <h5 class="text-muted mt-3">هیچ دانش‌آموزی ثبت نشده است</h5>
                        <p class="text-muted">برای افزودن دانش‌آموز جدید به پنل مدیریت مراجعه کنید.</p>
                        <a href="admin_panel.php?tab=students" class="btn btn-primary">
                            <i class="bi bi-plus-circle"></i> افزودن دانش‌آموز
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // مدیریت مودال‌ها - رفع مشکل فلیکر
        document.addEventListener('DOMContentLoaded', function() {
            // جلوگیری از فلیکر مودال
            const modals = document.querySelectorAll('.modal');
            modals.forEach(modal => {
                modal.addEventListener('show.bs.modal', function () {
                    // اضافه کردن کلاس به body
                    document.body.classList.add('modal-open');
                    document.body.style.paddingRight = '0px';
                    document.body.style.overflow = 'hidden';
                    
                    // تنظیم backdrop
                    const backdrop = document.createElement('div');
                    backdrop.className = 'modal-backdrop fade show';
                    document.body.appendChild(backdrop);
                });

                modal.addEventListener('hidden.bs.modal', function () {
                    // حذف کلاس از body
                    document.body.classList.remove('modal-open');
                    document.body.style.paddingRight = '';
                    document.body.style.overflow = '';
                    
                    // حذف backdrop
                    const backdrop = document.querySelector('.modal-backdrop');
                    if (backdrop) {
                        backdrop.remove();
                    }
                });
            });

            // جلوگیری از بسته شدن مودال با کلیک خارج
            const modalElements = document.querySelectorAll('.modal');
            modalElements.forEach(modal => {
                modal.addEventListener('click', function (e) {
                    if (e.target === this) {
                        // فقط اگر backdrop کلیک شده باشد
                        if (!e.target.closest('.modal-content')) {
                            const backdrop = this.getAttribute('data-bs-backdrop');
                            if (backdrop === 'static') {
                                return; // جلوگیری از بسته شدن
                            }
                        }
                    }
                });
            });
        });

        // اعتبارسنجی فرم‌ها
        document.querySelectorAll('form[id^="editStudentForm"]').forEach(form => {
            form.addEventListener('submit', function(e) {
                const code = form.querySelector('input[name="student_code"]').value.trim();
                const name = form.querySelector('input[name="student_name"]').value.trim();
                
                if (!code || !name) {
                    e.preventDefault();
                    alert('لطفاً تمام فیلدهای ضروری را پر کنید.');
                    return;
                }
                
                if (code.length < 2) {
                    e.preventDefault();
                    alert('کد دانش‌آموزی باید حداقل ۲ کاراکتر باشد.');
                    return;
                }
                
                if (name.length < 2) {
                    e.preventDefault();
                    alert('نام دانش‌آموز باید حداقل ۲ کاراکتر باشد.');
                    return;
                }
            });
        });
    </script>
</body>
</html>
<?php ob_end_flush(); ?>