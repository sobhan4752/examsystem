<?php
// File: admin_exam_files.php
ob_start();
session_start();
require 'db_connect.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit;
}

$conn = get_db_connection();

// تنظیمات آپلود
$upload_dir = "uploads/exam_files/";
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

$success_msg = '';
$error_msg = '';

// ==================== پردازش فرم‌ها ====================

// 1. آپلود فایل جدید
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['upload_exam_file'])) {
    if (!validate_csrf_token($_POST['csrf_token'])) die("CSRF invalid");
    
    $exam_id = intval($_POST['exam_id']);
    $description = trim($_POST['description'] ?? '');
    $download_date = trim($_POST['download_date'] ?? '');
    $download_time = trim($_POST['download_time'] ?? '08:00');
    $end_date = trim($_POST['end_date'] ?? '');
    $end_time = trim($_POST['end_time'] ?? '23:59');
    $max_downloads = intval($_POST['max_downloads'] ?? 0);
    
    // تبدیل تاریخ‌های شمسی به میلادی
    $schedule_datetime = null;
    if (!empty($download_date)) {
        // تبدیل اعداد فارسی به انگلیسی
        $download_date = strtr($download_date, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9'
        ]);
        
        if (preg_match('/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/', $download_date, $matches)) {
            list(, $year, $month, $day) = $matches;
            $gregorian = jalali_to_gregorian($year, $month, $day);
            if ($gregorian) {
                list($g_year, $g_month, $g_day) = $gregorian;
                $schedule_datetime = sprintf('%04d-%02d-%02d %s:00', $g_year, $g_month, $g_day, $download_time);
            }
        }
    }
    
    $end_datetime = null;
    if (!empty($end_date)) {
        $end_date = strtr($end_date, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9'
        ]);
        
        if (preg_match('/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/', $end_date, $matches)) {
            list(, $year, $month, $day) = $matches;
            $gregorian = jalali_to_gregorian($year, $month, $day);
            if ($gregorian) {
                list($g_year, $g_month, $g_day) = $gregorian;
                $end_datetime = sprintf('%04d-%02d-%02d %s:00', $g_year, $g_month, $g_day, $end_time);
            }
        }
    }
    
    // آپلود فایل
    if (isset($_FILES['exam_file']) && $_FILES['exam_file']['error'] == 0) {
        $file = $_FILES['exam_file'];
        $original_name = basename($file['name']);
        $file_ext = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
        $allowed_ext = ['pdf', 'zip', 'rar', 'doc', 'docx', 'txt', 'pptx', 'xlsx'];
        
        if (in_array($file_ext, $allowed_ext)) {
            $new_filename = uniqid() . '_' . time() . '.' . $file_ext;
            $file_path = $upload_dir . $new_filename;
            
            if (move_uploaded_file($file['tmp_name'], $file_path)) {
                $stmt = $conn->prepare("
                    INSERT INTO exam_files 
                    (exam_id, file_name, original_name, file_path, file_size, file_type,
                     download_schedule, download_end_date, created_by, max_downloads, description) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                
                $stmt->bind_param(
                    "isssissssis",
                    $exam_id,
                    $new_filename,
                    $original_name,
                    $file_path,
                    $file['size'],
                    $file_ext,
                    $schedule_datetime,
                    $end_datetime,
                    $_SESSION['admin_id'],
                    $max_downloads,
                    $description
                );
                
                if ($stmt->execute()) {
                    log_activity($_SESSION['admin_id'], "آپلود فایل آزمون", 
                               "فایل: $original_name | آزمون ID: $exam_id");
                    $success_msg = 'فایل با موفقیت آپلود شد.';
                } else {
                    $error_msg = 'خطا در ذخیره اطلاعات: ' . $stmt->error;
                }
                $stmt->close();
            } else {
                $error_msg = 'خطا در آپلود فایل.';
            }
        } else {
            $error_msg = 'فرمت فایل مجاز نیست.';
        }
    }
}

// 2. ویرایش فایل
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['edit_exam_file'])) {
    if (!validate_csrf_token($_POST['csrf_token'])) die("CSRF invalid");
    
    $file_id = intval($_POST['file_id']);
    $exam_id = intval($_POST['exam_id']);
    $description = trim($_POST['description'] ?? '');
    $download_date = trim($_POST['download_date'] ?? '');
    $download_time = trim($_POST['download_time'] ?? '08:00');
    $end_date = trim($_POST['end_date'] ?? '');
    $end_time = trim($_POST['end_time'] ?? '23:59');
    $max_downloads = intval($_POST['max_downloads'] ?? 0);
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    
    // تبدیل تاریخ‌ها
    $schedule_datetime = null;
    if (!empty($download_date)) {
        $download_date = strtr($download_date, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9'
        ]);
        
        if (preg_match('/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/', $download_date, $matches)) {
            list(, $year, $month, $day) = $matches;
            $gregorian = jalali_to_gregorian($year, $month, $day);
            if ($gregorian) {
                list($g_year, $g_month, $g_day) = $gregorian;
                $schedule_datetime = sprintf('%04d-%02d-%02d %s:00', $g_year, $g_month, $g_day, $download_time);
            }
        }
    }
    
    $end_datetime = null;
    if (!empty($end_date)) {
        $end_date = strtr($end_date, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9'
        ]);
        
        if (preg_match('/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/', $end_date, $matches)) {
            list(, $year, $month, $day) = $matches;
            $gregorian = jalali_to_gregorian($year, $month, $day);
            if ($gregorian) {
                list($g_year, $g_month, $g_day) = $gregorian;
                $end_datetime = sprintf('%04d-%02d-%02d %s:00', $g_year, $g_month, $g_day, $end_time);
            }
        }
    }
    
    // بررسی آیا فایل جدید آپلود شده
    if (isset($_FILES['new_file']) && $_FILES['new_file']['error'] == 0) {
        $file = $_FILES['new_file'];
        $original_name = basename($file['name']);
        $file_ext = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
        $allowed_ext = ['pdf', 'zip', 'rar', 'doc', 'docx', 'txt', 'pptx', 'xlsx'];
        
        if (in_array($file_ext, $allowed_ext)) {
            // حذف فایل قدیمی
            $stmt = $conn->prepare("SELECT file_path FROM exam_files WHERE id = ?");
            $stmt->bind_param("i", $file_id);
            $stmt->execute();
            $stmt->bind_result($old_file_path);
            $stmt->fetch();
            $stmt->close();
            
            if (file_exists($old_file_path)) {
                unlink($old_file_path);
            }
            
            // آپلود فایل جدید
            $new_filename = uniqid() . '_' . time() . '.' . $file_ext;
            $file_path = $upload_dir . $new_filename;
            
            if (move_uploaded_file($file['tmp_name'], $file_path)) {
                // آپدیت با فایل جدید
                $stmt = $conn->prepare("
                    UPDATE exam_files 
                    SET exam_id = ?, 
                        file_name = ?,
                        original_name = ?,
                        file_path = ?,
                        file_size = ?,
                        file_type = ?,
                        download_schedule = ?,
                        download_end_date = ?,
                        max_downloads = ?,
                        description = ?,
                        is_active = ?,
                        updated_at = NOW()
                    WHERE id = ?
                ");
                
                $stmt->bind_param(
                    "isssissssisii",
                    $exam_id,
                    $new_filename,
                    $original_name,
                    $file_path,
                    $file['size'],
                    $file_ext,
                    $schedule_datetime,
                    $end_datetime,
                    $max_downloads,
                    $description,
                    $is_active,
                    $file_id
                );
            }
        }
    } else {
        // آپدیت بدون تغییر فایل
        $stmt = $conn->prepare("
            UPDATE exam_files 
            SET exam_id = ?, 
                download_schedule = ?,
                download_end_date = ?,
                max_downloads = ?,
                description = ?,
                is_active = ?,
                updated_at = NOW()
            WHERE id = ?
        ");
        
        $stmt->bind_param(
            "issisii",
            $exam_id,
            $schedule_datetime,
            $end_datetime,
            $max_downloads,
            $description,
            $is_active,
            $file_id
        );
    }
    
    if (empty($error_msg)) {
        if ($stmt->execute()) {
            log_activity($_SESSION['admin_id'], "ویرایش فایل آزمون", "فایل ID: $file_id");
            $success_msg = 'تغییرات با موفقیت ذخیره شد.';
        } else {
            $error_msg = 'خطا در ذخیره تغییرات: ' . $stmt->error;
        }
        $stmt->close();
    }
}

// 3. حذف فایل
if (isset($_GET['delete_file'])) {
    $file_id = intval($_GET['delete_file']);
    $csrf_token = $_GET['csrf_token'] ?? '';
    
    if (!validate_csrf_token($csrf_token)) die("CSRF invalid");
    
    // دریافت مسیر فایل
    $stmt = $conn->prepare("SELECT file_path FROM exam_files WHERE id = ?");
    $stmt->bind_param("i", $file_id);
    $stmt->execute();
    $stmt->bind_result($file_path);
    $stmt->fetch();
    $stmt->close();
    
    // حذف فایل فیزیکی
    if (file_exists($file_path)) {
        unlink($file_path);
    }
    
    // حذف از دیتابیس
    $stmt = $conn->prepare("DELETE FROM exam_files WHERE id = ?");
    $stmt->bind_param("i", $file_id);
    
    if ($stmt->execute()) {
        log_activity($_SESSION['admin_id'], "حذف فایل آزمون", "فایل ID: $file_id");
        $success_msg = 'فایل با موفقیت حذف شد.';
    } else {
        $error_msg = 'خطا در حذف فایل.';
    }
    
    $stmt->close();
}

// 4. تغییر وضعیت فعال/غیرفعال
if (isset($_GET['toggle_file'])) {
    $file_id = intval($_GET['toggle_file']);
    $csrf_token = $_GET['csrf_token'] ?? '';
    
    if (!validate_csrf_token($csrf_token)) die("CSRF invalid");
    
    $stmt = $conn->prepare("UPDATE exam_files SET is_active = NOT is_active WHERE id = ?");
    $stmt->bind_param("i", $file_id);
    
    if ($stmt->execute()) {
        log_activity($_SESSION['admin_id'], "تغییر وضعیت فایل", "فایل ID: $file_id");
        $success_msg = 'وضعیت فایل تغییر کرد.';
    } else {
        $error_msg = 'خطا در تغییر وضعیت.';
    }
    
    $stmt->close();
}

// ==================== دریافت داده‌ها ====================

// دریافت آزمون‌ها
$exams_result = $conn->query("SELECT id, name, jalali_date FROM exams ORDER BY jalali_date DESC");

// دریافت فایل‌ها
$files_result = $conn->query("
    SELECT ef.*, 
           e.name as exam_name,
           e.jalali_date as exam_date,
           u.name as creator_name
    FROM exam_files ef
    LEFT JOIN exams e ON ef.exam_id = e.id
    LEFT JOIN users u ON ef.created_by = u.id
    ORDER BY ef.created_at DESC
");

// دریافت فایل برای ویرایش
$edit_file = null;
if (isset($_GET['edit_file'])) {
    $file_id = intval($_GET['edit_file']);
    $stmt = $conn->prepare("SELECT * FROM exam_files WHERE id = ?");
    $stmt->bind_param("i", $file_id);
    $stmt->execute();
    $edit_file = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مدیریت فایل‌های آزمون</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://unpkg.com/persian-datepicker@1.2.0/dist/css/persian-datepicker.min.css" rel="stylesheet">
    <style>
        body {
            font-family: 'Vazirmatn', sans-serif;
            background-color: #f8f9fa;
            padding: 20px;
        }
        
        .container {
            max-width: 1400px;
        }
        
        .card {
            border-radius: 15px;
            border: none;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        
        .card-header {
            border-radius: 15px 15px 0 0 !important;
            font-weight: 600;
        }
        
        .file-icon {
            width: 40px;
            height: 40px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            color: white;
        }
        
        .file-icon.pdf { background: #dc3545; }
        .file-icon.zip { background: #0d6efd; }
        .file-icon.rar { background: #fd7e14; }
        .file-icon.doc { background: #198754; }
        .file-icon.docx { background: #198754; }
        .file-icon.txt { background: #6c757d; }
        .file-icon.pptx { background: #ffc107; color: #000; }
        .file-icon.xlsx { background: #20c997; }
        
        .table th {
            font-weight: 600;
            background-color: #f8f9fa;
        }
        
        .btn-group-sm .btn {
            padding: 0.25rem 0.5rem;
            font-size: 0.875rem;
        }
        
        .persian-date-input {
            background-color: white !important;
            cursor: pointer !important;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-cloud-upload me-2"></i>مدیریت فایل‌های آزمون</h5>
                <a href="admin_panel.php" class="btn btn-light btn-sm">
                    <i class="bi bi-arrow-right"></i> بازگشت به پنل ادمین
                </a>
            </div>
            <div class="card-body">
                <!-- پیام‌های موفقیت/خطا -->
                <?php if ($success_msg): ?>
                    <div class="alert alert-success alert-dismissible fade show">
                        <i class="bi bi-check-circle-fill me-2"></i>
                        <?php echo $success_msg; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <?php if ($error_msg): ?>
                    <div class="alert alert-danger alert-dismissible fade show">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i>
                        <?php echo $error_msg; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <!-- فرم آپلود فایل جدید -->
                <?php if (!$edit_file): ?>
                <div class="card mb-4">
                    <div class="card-header bg-success text-white">
                        <h6 class="mb-0"><i class="bi bi-plus-circle me-2"></i>آپلود فایل جدید</h6>
                    </div>
                    <div class="card-body">
                        <form method="post" enctype="multipart/form-data">
                            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                            
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">آزمون</label>
                                    <select name="exam_id" class="form-select" required>
                                        <option value="">-- انتخاب آزمون --</option>
                                        <?php while ($exam = $exams_result->fetch_assoc()): ?>
                                            <option value="<?php echo $exam['id']; ?>">
                                                <?php echo htmlspecialchars($exam['name'] . ' - ' . $exam['jalali_date']); ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                
                                <div class="col-md-6">
                                    <label class="form-label">فایل آزمون</label>
                                    <input type="file" name="exam_file" class="form-control" required>
                                    <small class="text-muted">حداکثر حجم: 20MB. فرمت‌های مجاز: PDF, ZIP, RAR, DOC, DOCX, TXT, PPTX, XLSX</small>
                                </div>
                                
                                <div class="col-md-6">
    <label class="form-label">تاریخ شروع دانلود (شمسی)</label>
    <input type="text" name="download_date" id="download_date" 
           class="form-control persian-date-input-start" 
           placeholder="برای انتخاب تاریخ کلیک کنید">
</div>
                                
                                <div class="col-md-6">
                                    <label class="form-label">ساعت شروع (24 ساعته)</label>
                                    <input type="time" name="download_time" class="form-control" value="08:00">
                                </div>
                                
                                <div class="col-md-6">
    <label class="form-label">تاریخ پایان دانلود (شمسی)</label>
    <input type="text" name="end_date" id="end_date" 
           class="form-control persian-date-input-end" 
           placeholder="برای انتخاب تاریخ کلیک کنید">
</div>

                                
                                <div class="col-md-6">
                                    <label class="form-label">ساعت پایان (24 ساعته)</label>
                                    <input type="time" name="end_time" class="form-control" value="23:59">
                                    <small class="text-muted">خالی = بدون محدودیت</small>
                                </div>
                                
                                <div class="col-md-6">
                                    <label class="form-label">حداکثر تعداد دانلود</label>
                                    <input type="number" name="max_downloads" class="form-control" min="0" value="0">
                                    <small class="text-muted">0 = بدون محدودیت</small>
                                </div>
                                
                                <div class="col-12">
                                    <label class="form-label">توضیحات</label>
                                    <textarea name="description" class="form-control" rows="2" 
                                              placeholder="توضیحات درباره فایل آزمون..."></textarea>
                                </div>
                            </div>
                            
                            <button type="submit" name="upload_exam_file" class="btn btn-success mt-3">
                                <i class="bi bi-upload"></i> آپلود فایل
                            </button>
                        </form>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- فرم ویرایش فایل -->
                <?php if ($edit_file): ?>
                <div class="card mb-4 border-warning">
                    <div class="card-header bg-warning text-dark">
                        <h6 class="mb-0"><i class="bi bi-pencil me-2"></i>ویرایش فایل: <?php echo htmlspecialchars($edit_file['original_name']); ?></h6>
                    </div>
                    <div class="card-body">
                        <form method="post" enctype="multipart/form-data">
                            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                            <input type="hidden" name="file_id" value="<?php echo $edit_file['id']; ?>">
                            
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">آزمون</label>
                                    <select name="exam_id" class="form-select" required>
                                        <option value="">-- انتخاب آزمون --</option>
                                        <?php 
                                        $exams_result->data_seek(0);
                                        while ($exam = $exams_result->fetch_assoc()): 
                                        ?>
                                            <option value="<?php echo $exam['id']; ?>" 
                                                <?php echo $edit_file['exam_id'] == $exam['id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($exam['name'] . ' - ' . $exam['jalali_date']); ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                
                                <div class="col-md-6">
                                    <label class="form-label">تغییر فایل (اختیاری)</label>
                                    <input type="file" name="new_file" class="form-control">
                                    <small class="text-muted">فایل فعلی: <?php echo htmlspecialchars($edit_file['original_name']); ?></small>
                                </div>
                                
                                <?php 
                                $start_date = $edit_file['download_schedule'] ? 
                                    date('Y/m/d', strtotime($edit_file['download_schedule'])) : '';
                                $start_time = $edit_file['download_schedule'] ? 
                                    date('H:i', strtotime($edit_file['download_schedule'])) : '08:00';
                                    
                                $end_date = $edit_file['download_end_date'] ? 
                                    date('Y/m/d', strtotime($edit_file['download_end_date'])) : '';
                                $end_time = $edit_file['download_end_date'] ? 
                                    date('H:i', strtotime($edit_file['download_end_date'])) : '23:59';
                                ?>
                                
                                <div class="col-md-6">
    <label class="form-label">تاریخ شروع دانلود (شمسی)</label>
    <input type="text" name="download_date" id="download_date_edit" 
           class="form-control persian-date-input-start-edit" 
           value="<?php echo $start_date; ?>"
           placeholder="برای انتخاب تاریخ کلیک کنید">
</div>
                                
                                <div class="col-md-6">
                                    <label class="form-label">ساعت شروع (24 ساعته)</label>
                                    <input type="time" name="download_time" class="form-control" 
                                           value="<?php echo $start_time; ?>">
                                </div>
                                
                                <div class="col-md-6">
    <label class="form-label">تاریخ پایان دانلود (شمسی)</label>
    <input type="text" name="end_date" id="end_date_edit" 
           class="form-control persian-date-input-end-edit" 
           value="<?php echo $end_date; ?>"
           placeholder="برای انتخاب تاریخ کلیک کنید">
</div>
                                
                                <div class="col-md-6">
                                    <label class="form-label">ساعت پایان (24 ساعته)</label>
                                    <input type="time" name="end_time" class="form-control" 
                                           value="<?php echo $end_time; ?>">
                                </div>
                                
                                <div class="col-md-6">
                                    <label class="form-label">حداکثر تعداد دانلود</label>
                                    <input type="number" name="max_downloads" class="form-control" 
                                           min="0" value="<?php echo $edit_file['max_downloads']; ?>">
                                </div>
                                
                                <div class="col-12">
                                    <label class="form-label">توضیحات</label>
                                    <textarea name="description" class="form-control" rows="2"><?php 
                                        echo htmlspecialchars($edit_file['description'] ?? ''); 
                                    ?></textarea>
                                </div>
                                
                                <div class="col-12">
                                    <div class="form-check">
                                        <input type="checkbox" name="is_active" id="is_active" 
                                               class="form-check-input" 
                                               <?php echo $edit_file['is_active'] ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="is_active">
                                            فایل فعال باشد
                                        </label>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="mt-3">
                                <button type="submit" name="edit_exam_file" class="btn btn-warning">
                                    <i class="bi bi-check-lg"></i> ذخیره تغییرات
                                </button>
                                <a href="admin_exam_files.php" class="btn btn-secondary">
                                    <i class="bi bi-x-lg"></i> انصراف
                                </a>
                            </div>
                        </form>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- لیست فایل‌ها -->
                <div class="card">
                    <div class="card-header bg-info text-white">
                        <h6 class="mb-0"><i class="bi bi-list-ul me-2"></i>لیست فایل‌های آزمون</h6>
                    </div>
                    <div class="card-body">
                        <?php if ($files_result->num_rows > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-striped table-hover">
                                    <thead>
                                        <tr>
                                            <th>فایل</th>
                                            <th>آزمون</th>
                                            <th>وضعیت</th>
                                            <th>زمان‌بندی</th>
                                            <th>دانلود‌ها</th>
                                            <th>عملیات</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php 
                                        $files_result->data_seek(0);
                                        while ($file = $files_result->fetch_assoc()): 
                                            // محاسبه وضعیت
                                            $status_class = 'secondary';
                                            $status_text = 'غیرفعال';
                                            
                                            if ($file['is_active']) {
                                                $now = time();
                                                $schedule = strtotime($file['download_schedule']);
                                                $end = strtotime($file['download_end_date']);
                                                
                                                if (!$schedule || $schedule <= $now) {
                                                    if (!$end || $end >= $now) {
                                                        $status_class = 'success';
                                                        $status_text = 'فعال';
                                                    } else {
                                                        $status_class = 'danger';
                                                        $status_text = 'منقضی شده';
                                                    }
                                                } else {
                                                    $status_class = 'warning';
                                                    $status_text = 'در انتظار';
                                                }
                                            }
                                        ?>
                                            <tr>
                                                <td>
                                                    <div class="d-flex align-items-center">
                                                        <div class="file-icon <?php echo $file['file_type']; ?> me-3">
                                                            <i class="bi bi-file-earmark-<?php echo $file['file_type']; ?>"></i>
                                                        </div>
                                                        <div>
                                                            <div class="fw-bold"><?php echo htmlspecialchars($file['original_name']); ?></div>
                                                            <small class="text-muted"><?php echo format_file_size($file['file_size']); ?></small>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div><?php echo htmlspecialchars($file['exam_name']); ?></div>
                                                    <small class="text-muted"><?php echo $file['exam_date']; ?></small>
                                                </td>
                                                <td>
                                                    <span class="badge bg-<?php echo $status_class; ?>">
                                                        <?php echo $status_text; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <small>
                                                        <?php if ($file['download_schedule']): ?>
                                                            <div><strong>شروع:</strong> <?php echo date('Y/m/d H:i', strtotime($file['download_schedule'])); ?></div>
                                                        <?php endif; ?>
                                                        <?php if ($file['download_end_date']): ?>
                                                            <div><strong>پایان:</strong> <?php echo date('Y/m/d H:i', strtotime($file['download_end_date'])); ?></div>
                                                        <?php endif; ?>
                                                    </small>
                                                </td>
                                                <td>
                                                    <span class="badge bg-info">
                                                        <?php echo $file['download_count']; ?>
                                                        <?php if ($file['max_downloads'] > 0): ?>
                                                            / <?php echo $file['max_downloads']; ?>
                                                        <?php endif; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="btn-group btn-group-sm">
                                                        <a href="admin_exam_files.php?edit_file=<?php echo $file['id']; ?>" 
                                                           class="btn btn-warning" title="ویرایش">
                                                            <i class="bi bi-pencil"></i>
                                                        </a>
                                                        
                                                        <a href="<?php echo $file['file_path']; ?>" 
                                                           target="_blank"
                                                           class="btn btn-info" title="مشاهده">
                                                            <i class="bi bi-eye"></i>
                                                        </a>
                                                        
                                                        <a href="admin_exam_files.php?toggle_file=<?php echo $file['id']; ?>&csrf_token=<?php echo generate_csrf_token(); ?>" 
                                                           class="btn btn-<?php echo $file['is_active'] ? 'secondary' : 'success'; ?>" 
                                                           title="<?php echo $file['is_active'] ? 'غیرفعال کردن' : 'فعال کردن'; ?>">
                                                            <i class="bi bi-power"></i>
                                                        </a>
                                                        
                                                        <a href="admin_exam_files.php?delete_file=<?php echo $file['id']; ?>&csrf_token=<?php echo generate_csrf_token(); ?>" 
                                                           class="btn btn-danger" 
                                                           onclick="return confirm('آیا از حذف این فایل مطمئن هستید؟')"
                                                           title="حذف">
                                                            <i class="bi bi-trash"></i>
                                                        </a>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="text-center py-4">
                                <i class="bi bi-folder-x fs-1 text-muted"></i>
                                <h5 class="mt-3">هیچ فایلی یافت نشد</h5>
                                <p class="text-muted">هنوز هیچ فایل آزمونی آپلود نکرده‌اید.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://unpkg.com/persian-date@1.1.0/dist/persian-date.min.js"></script>
    <script src="https://unpkg.com/persian-datepicker@1.2.0/dist/js/persian-datepicker.min.js"></script>
    
    <script>
$(document).ready(function() {
    // فعال‌سازی تقویم شمسی برای فرم آپلود
    $(".persian-date-input-start").pDatepicker({
        format: 'YYYY/MM/DD',
        initialValue: false,
        autoClose: true,
        altField: '#download_date',
        altFormat: 'YYYY/MM/DD'
    });
    
    $(".persian-date-input-end").pDatepicker({
        format: 'YYYY/MM/DD',
        initialValue: false,
        autoClose: true,
        altField: '#end_date',
        altFormat: 'YYYY/MM/DD'
    });
    
    // فعال‌سازی تقویم شمسی برای فرم ویرایش
    $(".persian-date-input-start-edit").pDatepicker({
        format: 'YYYY/MM/DD',
        initialValue: false,
        autoClose: true,
        altField: '#download_date_edit',
        altFormat: 'YYYY/MM/DD'
    });
    
    $(".persian-date-input-end-edit").pDatepicker({
        format: 'YYYY/MM/DD',
        initialValue: false,
        autoClose: true,
        altField: '#end_date_edit',
        altFormat: 'YYYY/MM/DD'
    });
    
    // اعتبارسنجی فرم
    $('form').on('submit', function(e) {
        const fileInput = $(this).find('input[type="file"]');
        if (fileInput.length && fileInput[0].files.length > 0) {
            const file = fileInput[0].files[0];
            const maxSize = 20 * 1024 * 1024; // 20MB
            
            if (file.size > maxSize) {
                e.preventDefault();
                alert('حجم فایل نباید بیشتر از 20MB باشد.');
                return false;
            }
        }
        return true;
    });
});
</script>
</body>
</html>
<?php ob_end_flush(); ?>