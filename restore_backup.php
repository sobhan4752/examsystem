<?php
// restore_backup.php
session_start();
require_once 'db_connect.php';

// فقط مدیران دسترسی داشته باشند
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    header('Location: 403.php');
    exit();
}

$page_title = "بازیابی از فایل پشتیبان";
$message = '';
$success = false;
$missing_tables = [];
$restored_tables = [];

// پردازش آپلود فایل
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['backup_file'])) {
    $upload_dir = 'backups/';
    
    // ایجاد پوشه backups اگر وجود ندارد
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    
    $file = $_FILES['backup_file'];
    $file_name = $file['name'];
    $file_tmp = $file['tmp_name'];
    $file_size = $file['size'];
    $file_error = $file['error'];
    
    // بررسی خطاهای آپلود
    if ($file_error !== UPLOAD_ERR_OK) {
        $message = "خطا در آپلود فایل: کد خطا $file_error";
    } elseif ($file_size > 50 * 1024 * 1024) { // 50MB limit
        $message = "حجم فایل نباید بیشتر از 50 مگابایت باشد";
    } elseif (pathinfo($file_name, PATHINFO_EXTENSION) !== 'sql') {
        $message = "فقط فایل‌های SQL مجاز هستند";
    } else {
        // آپلود فایل
        $new_file_name = 'backup_' . date('Y-m-d_H-i-s') . '.sql';
        $file_path = $upload_dir . $new_file_name;
        
        if (move_uploaded_file($file_tmp, $file_path)) {
            // پردازش فایل SQL
            list($success, $message, $restored_tables, $missing_tables) = processBackupFile($file_path, $pdo);
            
            // حذف فایل موقت پس از پردازش
            unlink($file_path);
        } else {
            $message = "خطا در ذخیره فایل آپلود شده";
        }
    }
}

/**
 * پردازش فایل بکاپ و بازیابی داده‌ها
 */
function processBackupFile($file_path, $pdo) {
    $restored_tables = [];
    $missing_tables = [];
    $success = false;
    
    try {
        // خواندن فایل SQL
        $sql_content = file_get_contents($file_path);
        if (!$sql_content) {
            return [false, "فایل SQL خالی یا قابل خواندن نیست", $restored_tables, $missing_tables];
        }
        
        // استخراج دستورات SQL
        $queries = parseSQLFile($sql_content);
        
        // جدول‌های موجود در سیستم فعلی
        $existing_tables = getExistingTables($pdo);
        
        // پردازش هر کوئری
        $processed_tables = [];
        foreach ($queries as $query) {
            if (preg_match('/INSERT INTO `?([^`\s]+)`?/i', $query, $matches)) {
                $table_name = $matches[1];
                
                if (in_array($table_name, $existing_tables)) {
                    // جدول وجود دارد - جایگزینی داده‌ها
                    if (restoreTableData($pdo, $table_name, $query)) {
                        $restored_tables[$table_name] = ($restored_tables[$table_name] ?? 0) + 1;
                        $processed_tables[$table_name] = true;
                    }
                } else {
                    // جدول وجود ندارد
                    $missing_tables[$table_name] = true;
                }
            }
        }
        
        $success = true;
        $message = "بازیابی با موفقیت انجام شد. " . count($restored_tables) . " جدول به‌روزرسانی شد.";
        
    } catch (Exception $e) {
        $message = "خطا در پردازش فایل: " . $e->getMessage();
    }
    
    return [$success, $message, $restored_tables, array_keys($missing_tables)];
}

/**
 * تجزیه فایل SQL به دستورات جداگانه
 */
function parseSQLFile($sql_content) {
    // حذف کامنت‌ها
    $sql_content = preg_replace('/--.*$/m', '', $sql_content);
    $sql_content = preg_replace('/\/\*.*?\*\//s', '', $sql_content);
    
    // تقسیم به دستورات جداگانه
    $queries = [];
    $current_query = '';
    $in_string = false;
    $string_char = '';
    
    for ($i = 0; $i < strlen($sql_content); $i++) {
        $char = $sql_content[$i];
        
        if (($char === "'" || $char === '"') && ($i === 0 || $sql_content[$i-1] !== '\\')) {
            if (!$in_string) {
                $in_string = true;
                $string_char = $char;
            } elseif ($string_char === $char) {
                $in_string = false;
            }
        }
        
        if (!$in_string && $char === ';') {
            $query = trim($current_query);
            if (!empty($query)) {
                $queries[] = $query;
            }
            $current_query = '';
        } else {
            $current_query .= $char;
        }
    }
    
    // آخرین کوئری
    $last_query = trim($current_query);
    if (!empty($last_query)) {
        $queries[] = $last_query;
    }
    
    return $queries;
}

/**
 * دریافت لیست جدول‌های موجود در دیتابیس
 */
function getExistingTables($pdo) {
    $stmt = $pdo->query("SHOW TABLES");
    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
    return $tables;
}

/**
 * بازیابی داده‌های یک جدول
 */
function restoreTableData($pdo, $table_name, $insert_query) {
    try {
        // حذف داده‌های موجود از جدول (اختیاری)
        // $pdo->exec("DELETE FROM $table_name");
        
        // اجرای دستور INSERT
        $pdo->exec($insert_query);
        return true;
    } catch (Exception $e) {
        // اگر INSERT با خطا مواجه شد، سعی می‌کنیم با IGNORE اجرا کنیم
        try {
            $insert_query = str_ireplace('INSERT INTO', 'INSERT IGNORE INTO', $insert_query);
            $pdo->exec($insert_query);
            return true;
        } catch (Exception $e2) {
            error_log("Error restoring table $table_name: " . $e2->getMessage());
            return false;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Tahoma', 'Arial', sans-serif;
        }
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }
        .container {
            max-width: 900px;
            margin: 0 auto;
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
        }
        .header {
            text-align: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #eee;
        }
        .header h1 {
            color: #333;
            margin-bottom: 10px;
        }
        .upload-area {
            border: 3px dashed #3498db;
            border-radius: 10px;
            padding: 40px;
            text-align: center;
            margin: 30px 0;
            background: #f8f9fa;
            transition: all 0.3s ease;
        }
        .upload-area:hover {
            background: #e3f2fd;
            border-color: #2980b9;
        }
        .upload-area.dragover {
            background: #d4edda;
            border-color: #27ae60;
        }
        .file-input {
            display: none;
        }
        .file-label {
            display: inline-block;
            padding: 15px 30px;
            background: #3498db;
            color: white;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 16px;
        }
        .file-label:hover {
            background: #2980b9;
            transform: translateY(-2px);
        }
        .btn {
            padding: 12px 30px;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            cursor: pointer;
            transition: all 0.3s ease;
            margin: 5px;
        }
        .btn-primary {
            background: #3498db;
            color: white;
        }
        .btn-success {
            background: #27ae60;
            color: white;
        }
        .btn-danger {
            background: #e74c3c;
            color: white;
        }
        .btn:disabled {
            background: #95a5a6;
            cursor: not-allowed;
        }
        .alert {
            padding: 15px;
            border-radius: 8px;
            margin: 15px 0;
        }
        .alert-success {
            background: #d4edda;
            border: 1px solid #c3e6cb;
            color: #155724;
        }
        .alert-danger {
            background: #f8d7da;
            border: 1px solid #f5c6cb;
            color: #721c24;
        }
        .alert-warning {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            color: #856404;
        }
        .alert-info {
            background: #d1ecf1;
            border: 1px solid #bee5eb;
            color: #0c5460;
        }
        .results {
            margin-top: 30px;
        }
        .table-section {
            margin: 20px 0;
        }
        .table-section h3 {
            margin-bottom: 15px;
            color: #333;
            border-bottom: 2px solid #eee;
            padding-bottom: 10px;
        }
        .table-list {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 10px;
        }
        .table-item {
            background: #f8f9fa;
            padding: 10px 15px;
            border-radius: 6px;
            text-align: center;
            border-left: 4px solid #3498db;
        }
        .table-item.success {
            border-left-color: #27ae60;
            background: #d4edda;
        }
        .table-item.warning {
            border-left-color: #f39c12;
            background: #fff3cd;
        }
        .table-item.danger {
            border-left-color: #e74c3c;
            background: #f8d7da;
        }
        .file-info {
            background: #e9ecef;
            padding: 10px 15px;
            border-radius: 6px;
            margin: 10px 0;
            font-family: 'Courier New', monospace;
        }
        .instructions {
            background: #e3f2fd;
            padding: 20px;
            border-radius: 8px;
            margin: 20px 0;
        }
        .instructions h4 {
            color: #1976d2;
            margin-bottom: 10px;
        }
        .instructions ol {
            margin-right: 20px;
        }
        .instructions li {
            margin-bottom: 8px;
            line-height: 1.5;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>📤 بازیابی از فایل پشتیبان</h1>
            <p>فایل SQL export شده از phpMyAdmin را آپلود کنید</p>
        </div>

        <?php if (!empty($message)): ?>
            <div class="alert <?php echo $success ? 'alert-success' : 'alert-danger'; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <div class="instructions">
            <h4>📝 راهنمای استفاده:</h4>
            <ol>
                <li>از phpMyAdmin به بخش Export بروید</li>
                <li>فرمت SQL را انتخاب کنید</li>
                <li>گزینه "Custom" را انتخاب و جدول‌های مورد نظر را export کنید</li>
                <li>فایل دریافتی را در اینجا آپلود کنید</li>
                <li>سیستم به طور خودکار داده‌های جدول‌های مشابه را جایگزین می‌کند</li>
            </ol>
        </div>

        <form method="POST" enctype="multipart/form-data" id="uploadForm">
            <div class="upload-area" id="uploadArea">
                <div style="font-size: 64px; margin-bottom: 20px;">📁</div>
                <h3>فایل SQL را اینجا رها کنید یا کلیک کنید</h3>
                <p style="color: #666; margin: 10px 0;">حداکثر حجم: 50MB | فرمت مجاز: .sql</p>
                
                <input type="file" name="backup_file" id="backupFile" class="file-input" accept=".sql" required>
                <label for="backupFile" class="file-label">انتخاب فایل</label>
                
                <div class="file-info" id="fileInfo" style="display: none;">
                    <strong>فایل انتخاب شده:</strong> <span id="fileName"></span>
                    <br><strong>حجم:</strong> <span id="fileSize"></span>
                </div>
            </div>

            <div style="text-align: center; margin: 30px 0;">
                <button type="submit" class="btn btn-success" id="submitBtn">شروع بازیابی</button>
                <button type="reset" class="btn btn-danger">پاک کردن</button>
                <a href="admin_panel.php" class="btn btn-primary">بازگشت به پنل</a>
            </div>
        </form>

        <?php if ($success || !empty($missing_tables)): ?>
        <div class="results">
            <?php if (!empty($restored_tables)): ?>
            <div class="table-section">
                <h3>✅ جدول‌های به‌روزرسانی شده:</h3>
                <div class="table-list">
                    <?php foreach ($restored_tables as $table => $count): ?>
                    <div class="table-item success">
                        <strong><?php echo $table; ?></strong>
                        <br><small><?php echo $count; ?> رکورد</small>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($missing_tables)): ?>
            <div class="table-section">
                <h3>⚠️ جدول‌های موجود در فایل اما عدم وجود در سیستم:</h3>
                <div class="alert alert-warning">
                    این جدول‌ها در فایل پشتیبان وجود دارند اما در سیستم فعلی تعریف نشده‌اند.
                    برای استفاده از داده‌های این جدول‌ها، ابتدا باید ساختار آن‌ها را در دیتابیس ایجاد کنید.
                </div>
                <div class="table-list">
                    <?php foreach ($missing_tables as $table): ?>
                    <div class="table-item warning">
                        <strong><?php echo $table; ?></strong>
                        <br><small>نیاز به ایجاد جدول</small>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const fileInput = document.getElementById('backupFile');
            const uploadArea = document.getElementById('uploadArea');
            const fileInfo = document.getElementById('fileInfo');
            const fileName = document.getElementById('fileName');
            const fileSize = document.getElementById('fileSize');
            const submitBtn = document.getElementById('submitBtn');
            const form = document.getElementById('uploadForm');

            // مدیریت drag and drop
            ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
                uploadArea.addEventListener(eventName, preventDefaults, false);
            });

            function preventDefaults(e) {
                e.preventDefault();
                e.stopPropagation();
            }

            ['dragenter', 'dragover'].forEach(eventName => {
                uploadArea.addEventListener(eventName, highlight, false);
            });

            ['dragleave', 'drop'].forEach(eventName => {
                uploadArea.addEventListener(eventName, unhighlight, false);
            });

            function highlight() {
                uploadArea.classList.add('dragover');
            }

            function unhighlight() {
                uploadArea.classList.remove('dragover');
            }

            // مدیریت drop
            uploadArea.addEventListener('drop', handleDrop, false);

            function handleDrop(e) {
                const dt = e.dataTransfer;
                const files = dt.files;
                fileInput.files = files;
                handleFiles(files);
            }

            // مدیریت تغییر فایل از طریق کلیک
            fileInput.addEventListener('change', function() {
                handleFiles(this.files);
            });

            function handleFiles(files) {
                if (files.length > 0) {
                    const file = files[0];
                    fileName.textContent = file.name;
                    fileSize.textContent = formatFileSize(file.size);
                    fileInfo.style.display = 'block';
                    submitBtn.disabled = false;
                }
            }

            function formatFileSize(bytes) {
                if (bytes === 0) return '0 Bytes';
                const k = 1024;
                const sizes = ['Bytes', 'KB', 'MB', 'GB'];
                const i = Math.floor(Math.log(bytes) / Math.log(k));
                return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
            }

            // جلوگیری از ارسال فرم اگر فایل انتخاب نشده
            form.addEventListener('submit', function(e) {
                if (!fileInput.files.length) {
                    e.preventDefault();
                    alert('لطفاً یک فایل انتخاب کنید');
                } else {
                    submitBtn.disabled = true;
                    submitBtn.innerHTML = 'در حال پردازش...';
                }
            });
        });
    </script>
</body>
</html>