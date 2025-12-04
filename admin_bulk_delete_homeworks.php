<?php
// File: admin_bulk_delete_homeworks.php - صفحه مدیریت حذف گروهی تکالیف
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

// تابع حذف تکلیف - اگر در db_connect نیست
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

// تابع حذف گروهی تکالیف
if (!function_exists('delete_multiple_homeworks')) {
    function delete_multiple_homeworks($homework_ids) {
        if (empty($homework_ids)) {
            return 0;
        }
        
        $conn = get_db_connection();
        $deleted_count = 0;
        
        foreach ($homework_ids as $homework_id) {
            $homework_id = intval($homework_id);
            $stmt = $conn->prepare("DELETE FROM homeworks WHERE id = ?");
            $stmt->bind_param("i", $homework_id);
            if ($stmt->execute()) {
                $deleted_count++;
            }
            $stmt->close();
        }
        
        $conn->close();
        return $deleted_count;
    }
}

// تابع دریافت تعداد تکالیف بر اساس فیلتر
if (!function_exists('count_filtered_homeworks')) {
    function count_filtered_homeworks($student_filter = '') {
        $conn = get_db_connection();
        
        $sql = "SELECT COUNT(*) as total FROM homeworks h JOIN users u ON h.student_id = u.id";
        
        if ($student_filter === 'all') {
            // همه تکالیف
        } elseif (!empty($student_filter) && is_numeric($student_filter)) {
            $student_filter_id = intval($student_filter);
            $sql .= " WHERE h.student_id = $student_filter_id";
        } else {
            $sql .= " WHERE 1=0"; // هیچ داده‌ای
        }
        
        $result = $conn->query($sql);
        $count = $result->fetch_assoc()['total'];
        $conn->close();
        
        return $count;
    }
}

// پردازش حذف گروهی تکالیف
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['bulk_delete_homeworks'])) {
    if (isset($_POST['homework_ids']) && is_array($_POST['homework_ids'])) {
        $homework_ids = array_map('intval', $_POST['homework_ids']);
        $deleted_count = delete_multiple_homeworks($homework_ids);
        
        if ($deleted_count > 0) {
            log_activity($admin_id, "Bulk deleted homeworks", "Count: $deleted_count, IDs: " . implode(',', $homework_ids));
            $_SESSION['success_message'] = "تعداد $deleted_count تکلیف با موفقیت حذف شد.";
        } else {
            $_SESSION['error_message'] = 'هیچ تکلیفی حذف نشد.';
        }
    } else {
        $_SESSION['error_message'] = 'لطفاً حداقل یک تکلیف را انتخاب کنید.';
    }
    
    header("Location: admin_panel.php?tab=bulk_delete_homeworks");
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

// دریافت تکالیف با فیلتر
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
$filtered_homeworks_count = count_filtered_homeworks($student_filter);

$conn->close();

// تابع تبدیل تاریخ میلادی به شمسی

?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>حذف گروهی تکالیف - پنل مدیریت</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Vazirmatn', sans-serif;
            background: #f8f9fa;
        }
        
        .homework-card {
            border: 1px solid #dee2e6;
            border-radius: 15px;
            margin-bottom: 15px;
            background: white;
            transition: none !important;
        }
        
        .homework-checkbox {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }
        
        #bulkDeleteBtn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
        
        .stats-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            text-align: center;
            margin-bottom: 20px;
            border: 1px solid #e9ecef;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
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
        
        .stats-total { color: #2c3e50; }
        .stats-filtered { color: #e74c3c; }
        
        .selected-homework {
            border: 2px solid #e74c3c;
            box-shadow: 0 0 10px rgba(231, 76, 60, 0.3);
        }
        
        .danger-zone {
            background: linear-gradient(135deg, #ff6b6b, #ee5a52);
            color: white;
            padding: 20px;
            border-radius: 15px;
            margin-bottom: 25px;
        }
        
        .form-check-label {
            cursor: pointer;
        }
        
        .badge-status {
            font-size: 0.75rem;
            padding: 6px 12px;
            border-radius: 20px;
        }
        
        .btn-action {
            transition: none !important;
        }
        
        .alert-dismissible {
            border-radius: 10px;
        }
    </style>
</head>
<body>
    <div class="container-fluid py-4">
        <div class="card shadow-lg border-0">
            <div class="card-header bg-danger text-white py-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="mb-1"><i class="bi bi-trash3"></i> مدیریت حذف گروهی تکالیف</h2>
                        <p class="mb-0 opacity-75">انتخاب و حذف چندین تکلیف به صورت یکجا</p>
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

                <!-- ناحیه خطر - هشدار -->
                <div class="danger-zone">
                    <h4><i class="bi bi-exclamation-triangle"></i> توجه!</h4>
                    <p class="mb-0">
                        این بخش برای حذف گروهی تکالیف طراحی شده است. پس از حذف، امکان بازگشت داده‌ها وجود ندارد.
                        لطفاً با دقت عمل کنید.
                    </p>
                </div>

                <div class="row">
                    <!-- بخش آمار و فیلتر -->
                    <div class="col-lg-4 mb-4">
                        <!-- آمار -->
                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-info text-white py-3">
                                <h6 class="mb-0"><i class="bi bi-graph-up"></i> آمار تکالیف</h6>
                            </div>
                            <div class="card-body">
                                <div class="stats-card">
                                    <div class="stats-number stats-total"><?php echo $total_homeworks; ?></div>
                                    <div class="stats-label">کل تکالیف سیستم</div>
                                </div>
                                
                                <div class="stats-card">
                                    <div class="stats-number stats-filtered"><?php echo $filtered_homeworks_count; ?></div>
                                    <div class="stats-label">تکالیف فیلتر شده</div>
                                </div>
                            </div>
                        </div>

                        <!-- فیلتر دانش‌آموز -->
                        <div class="card border-0 shadow-sm mt-4">
                            <div class="card-header bg-primary text-white py-3">
                                <h6 class="mb-0"><i class="bi bi-filter"></i> فیلتر بر اساس دانش‌آموز</h6>
                            </div>
                            <div class="card-body">
                                <form method="get" class="row g-3" id="filterForm">
                                    <input type="hidden" name="tab" value="bulk_delete_homeworks">
                                    <div class="col-md-12">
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
                                    <div class="col-md-6">
                                        <button type="submit" class="btn btn-primary w-100">اعمال فیلتر</button>
                                    </div>
                                    <div class="col-md-6">
                                        <a href="?tab=bulk_delete_homeworks" class="btn btn-outline-secondary w-100">حذف فیلتر</a>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <!-- کنترل‌های حذف گروهی -->
                        <div class="card border-0 shadow-sm mt-4">
                            <div class="card-header bg-danger text-white py-3">
                                <h6 class="mb-0"><i class="bi bi-trash3"></i> کنترل‌های حذف</h6>
                            </div>
                            <div class="card-body">
                                <form method="post" id="bulkDeleteForm">
                                    <input type="hidden" name="bulk_delete_homeworks" value="1">
                                    <!-- فیلدهای hidden برای آیدی‌های انتخاب شده توسط JS پر می‌شوند -->
                                    
                                    <div class="d-grid gap-2">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="selectAllCheckbox">
                                            <label class="form-check-label" for="selectAllCheckbox">
                                                انتخاب همه تکالیف
                                            </label>
                                        </div>
                                        
                                        <div class="text-center my-3">
                                            <h5 id="selectedCount">0</h5>
                                            <small class="text-muted">تکلیف انتخاب شده</small>
                                        </div>
                                        
                                        <button type="button" class="btn btn-danger btn-lg" onclick="confirmBulkDelete()" id="bulkDeleteBtn" disabled>
                                            <i class="bi bi-trash3"></i> حذف گروهی
                                        </button>
                                        
                                        <button type="button" class="btn btn-outline-secondary" onclick="deselectAll()">
                                            <i class="bi bi-x-circle"></i> لغو انتخاب همه
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- بخش لیست تکالیف -->
                    <div class="col-lg-8">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-warning text-white py-3">
                                <h5 class="mb-0"><i class="bi bi-list-check"></i> لیست تکالیف برای حذف</h5>
                            </div>
                            <div class="card-body">
                                <?php if (!$show_homeworks): ?>
                                    <div class="text-center py-5">
                                        <i class="bi bi-funnel display-1 text-muted"></i>
                                        <h5 class="text-muted mt-3">لطفاً دانش‌آموز مورد نظر را انتخاب کنید</h5>
                                        <p class="text-muted">برای مشاهده تکالیف، از فیلتر سمت راست استفاده کنید.</p>
                                    </div>
                                <?php elseif ($homeworks->num_rows == 0): ?>
                                    <div class="text-center py-5">
                                        <i class="bi bi-journal-x display-1 text-muted"></i>
                                        <h5 class="text-muted mt-3">هیچ تکلیفی یافت نشد</h5>
                                        <p class="text-muted">برای دانش‌آموز انتخابی تکلیفی وجود ندارد.</p>
                                    </div>
                                <?php else: ?>
                                    <div class="row" id="homeworksContainer">
                                        <?php while ($homework = $homeworks->fetch_assoc()): 
                                            $deadline_jalali = convert_gregorian_to_jalali($homework['deadline']);
                                            $is_past_deadline = strtotime($homework['deadline']) < time();
                                            $has_grade = !is_null($homework['grade']);
                                            $current_status = $homework['status'] ?? 'active';
                                            $created_date = date('Y/m/d', strtotime($homework['created_at']));
                                        ?>
                                            <div class="col-12 mb-3">
                                                <div class="homework-card card" id="homework-<?php echo $homework['id']; ?>">
                                                    <div class="card-header d-flex justify-content-between align-items-center 
                                                        <?php echo $has_grade ? 'bg-success' : ($is_past_deadline ? 'bg-warning' : 'bg-info'); ?> text-white py-3">
                                                        <div class="d-flex align-items-center">
                                                            <div class="form-check me-3">
                                                                <input class="form-check-input homework-checkbox" 
                                                                       type="checkbox" 
                                                                       value="<?php echo $homework['id']; ?>" 
                                                                       id="homework_<?php echo $homework['id']; ?>"
                                                                       data-title="<?php echo htmlspecialchars($homework['title']); ?>"
                                                                       data-student="<?php echo htmlspecialchars($homework['student_name']); ?>"
                                                                       onchange="toggleHomeworkSelection(<?php echo $homework['id']; ?>)">
                                                                <label class="form-check-label" for="homework_<?php echo $homework['id']; ?>">
                                                                </label>
                                                            </div>
                                                            <h6 class="mb-0">
                                                                <i class="bi bi-journal-text"></i>
                                                                <?php echo htmlspecialchars($homework['title']); ?>
                                                            </h6>
                                                        </div>
                                                        <span class="badge bg-light text-dark badge-status">
                                                            <?php echo $has_grade ? 'نمره داده شده' : ($is_past_deadline ? 'گذشته از مهلت' : 'فعال'); ?>
                                                            <?php if ($current_status === 'inactive'): ?>
                                                                <span class="badge bg-secondary ms-1">غیرفعال</span>
                                                            <?php endif; ?>
                                                        </span>
                                                    </div>
                                                    <div class="card-body">
                                                        <div class="row mb-2">
                                                            <div class="col-md-6">
                                                                <strong><i class="bi bi-person"></i> دانش‌آموز:</strong> 
                                                                <?php echo htmlspecialchars($homework['student_name'] . ' (' . $homework['student_code'] . ')'); ?>
                                                            </div>
                                                            <div class="col-md-6">
                                                                <strong><i class="bi bi-clock"></i> مهلت تحویل:</strong> 
                                                                <?php echo $deadline_jalali; ?>
                                                            </div>
                                                        </div>
                                                        
                                                        <div class="row mb-2">
                                                            <div class="col-md-6">
                                                                <strong><i class="bi bi-calendar"></i> تاریخ ایجاد:</strong> 
                                                                <?php echo $created_date; ?>
                                                            </div>
                                                            <div class="col-md-6">
                                                                <strong><i class="bi bi-star"></i> وضعیت نمره:</strong> 
                                                                <?php echo $has_grade ? 'نمره داده شده (' . $homework['grade'] . ')' : 'بدون نمره'; ?>
                                                            </div>
                                                        </div>
                                                        
                                                        <p class="mb-0">
                                                            <strong><i class="bi bi-card-text"></i> توضیحات:</strong> 
                                                            <?php 
                                                            $description = htmlspecialchars($homework['description']);
                                                            echo strlen($description) > 150 ? substr($description, 0, 150) . '...' : $description;
                                                            ?>
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endwhile; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    
    <script>
    // مدیریت انتخاب گروهی
    document.getElementById('selectAllCheckbox').addEventListener('change', function() {
        const checkboxes = document.querySelectorAll('.homework-checkbox');
        checkboxes.forEach(checkbox => {
            checkbox.checked = this.checked;
            toggleHomeworkSelection(checkbox.value);
        });
        updateBulkDeleteButton();
    });

    // تغییر وضعیت انتخاب تکلیف
    function toggleHomeworkSelection(homeworkId) {
        const homeworkCard = document.getElementById('homework-' + homeworkId);
        const checkbox = document.getElementById('homework_' + homeworkId);
        
        if (checkbox.checked) {
            homeworkCard.classList.add('selected-homework');
        } else {
            homeworkCard.classList.remove('selected-homework');
        }
        
        updateBulkDeleteButton();
    }

    // لغو انتخاب همه
    function deselectAll() {
        const checkboxes = document.querySelectorAll('.homework-checkbox');
        checkboxes.forEach(checkbox => {
            checkbox.checked = false;
            toggleHomeworkSelection(checkbox.value);
        });
        document.getElementById('selectAllCheckbox').checked = false;
        updateBulkDeleteButton();
    }

    // به‌روزرسانی دکمه حذف گروهی
    function updateBulkDeleteButton() {
        const checkboxes = document.querySelectorAll('.homework-checkbox:checked');
        const selectedCount = checkboxes.length;
        const bulkDeleteBtn = document.getElementById('bulkDeleteBtn');
        const selectedCountSpan = document.getElementById('selectedCount');
        
        selectedCountSpan.textContent = selectedCount;
        bulkDeleteBtn.disabled = selectedCount === 0;
        
        // اگر همه انتخاب شده‌اند، تیک selectAll را بزن
        const allCheckboxes = document.querySelectorAll('.homework-checkbox');
        const selectAllCheckbox = document.getElementById('selectAllCheckbox');
        selectAllCheckbox.checked = allCheckboxes.length > 0 && selectedCount === allCheckboxes.length;
    }

    // تایید و اجرای حذف گروهی
    function confirmBulkDelete() {
        const checkboxes = document.querySelectorAll('.homework-checkbox:checked');
        if (checkboxes.length === 0) {
            alert('لطفاً حداقل یک تکلیف را انتخاب کنید.');
            return;
        }
        
        // جمع‌آوری اطلاعات تکالیف انتخاب شده
        const homeworkTitles = [];
        const homeworkStudents = [];
        
        checkboxes.forEach(checkbox => {
            homeworkTitles.push(checkbox.getAttribute('data-title'));
            homeworkStudents.push(checkbox.getAttribute('data-student'));
        });
        
        // ایجاد لیست منحصر به فرد از دانش‌آموزان
        const uniqueStudents = [...new Set(homeworkStudents)];
        
        // پیام تایید
        let message = `⚠️  **هشدار: این عمل غیرقابل بازگشت است**\n\n`;
        message += `تعداد تکالیف انتخاب شده: ${checkboxes.length}\n`;
        message += `تعداد دانش‌آموزان درگیر: ${uniqueStudents.length}\n\n`;
        message += `تکالیف انتخاب شده:\n`;
        
        // نمایش ۵ تکلیف اول
        homeworkTitles.slice(0, 5).forEach((title, index) => {
            message += `${index + 1}. ${title} (${homeworkStudents[index]})\n`;
        });
        
        if (homeworkTitles.length > 5) {
            message += `... و ${homeworkTitles.length - 5} تکلیف دیگر\n`;
        }
        
        message += `\nآیا از حذف این تکالیف مطمئن هستید؟`;
        
        if (confirm(message)) {
            // آماده‌سازی فرم حذف گروهی
            const form = document.getElementById('bulkDeleteForm');
            
            // حذف فیلدهای قبلی
            const oldInputs = form.querySelectorAll('input[name="homework_ids[]"]');
            oldInputs.forEach(input => input.remove());
            
            // اضافه کردن فیلدهای جدید
            checkboxes.forEach(checkbox => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'homework_ids[]';
                input.value = checkbox.value;
                form.appendChild(input);
            });
            
            // نمایش پیام در حال پردازش
            showProcessingMessage(checkboxes.length);
            
            // ارسال فرم
            setTimeout(() => {
                form.submit();
            }, 1000);
        }
    }

    // نمایش پیام در حال پردازش
    function showProcessingMessage(count) {
        const message = `در حال حذف ${count} تکلیف...\nلطفاً صبر کنید.`;
        alert(message);
    }

    // فعال‌سازی قابلیت حذف گروهی
    $(document).ready(function() {
        // اطمینان از بارگذاری کامل صفحه
        setTimeout(updateBulkDeleteButton, 100);
        
        // تغییر فیلتر
        $('#student_filter').on('change', function() {
            if (this.value) {
                // اگر فیلتر تغییر کرد، انتخاب‌ها را پاک کن
                deselectAll();
                $('#filterForm').submit();
            }
        });
    });
    </script>
</body>
</html>
<?php ob_end_flush(); ?>