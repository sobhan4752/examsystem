<?php
// File: get_homework_progress.php
ob_start();
session_start();
require 'db_connect.php';

if (!isset($_SESSION['admin_id']) && !isset($_SESSION['student_id'])) {
    header("Location: admin_login.php");
    exit;
}

$homework_id = isset($_GET['homework_id']) ? intval($_GET['homework_id']) : 0;

if ($homework_id <= 0) {
    die("Invalid homework ID");
}

$conn = get_db_connection();
$stmt = $conn->prepare("SELECT h.*, u.name as student_name, u.code as student_code 
                       FROM homeworks h 
                       JOIN users u ON h.student_id = u.id 
                       WHERE h.id = ?");
$stmt->bind_param("i", $homework_id);
$stmt->execute();
$result = $stmt->get_result();
$homework = $result->fetch_assoc();
$stmt->close();

if (!$homework) {
    die("Homework not found");
}

// دریافت تاریخچه پیشرفت
$progress_updates = [];
if (!empty($homework['progress_updates'])) {
    $progress_updates = json_decode($homework['progress_updates'], true);
    if (!is_array($progress_updates)) {
        $progress_updates = [];
    }
}

$conn->close();

// تابع تبدیل تاریخ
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
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تاریخچه پیشرفت تکلیف</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Vazirmatn', sans-serif; background: #f8f9fa; }
        .progress-item { border-right: 3px solid #007bff; padding-right: 15px; margin-bottom: 15px; }
    </style>
</head>
<body>
    <div class="container-fluid py-4">
        <div class="card shadow-lg">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0">تاریخچه پیشرفت تکلیف: <?php echo htmlspecialchars($homework['title']); ?></h5>
                <p class="mb-0">دانش‌آموز: <?php echo htmlspecialchars($homework['student_name'] . ' (' . $homework['student_code'] . ')'); ?></p>
            </div>
            <div class="card-body">
                <?php if (empty($progress_updates)): ?>
                    <div class="text-center py-4">
                        <p class="text-muted">هیچ گزارشی از پیشرفت ثبت نشده است.</p>
                    </div>
                <?php else: ?>
                    <div class="progress-history">
                        <?php foreach ($progress_updates as $index => $progress): ?>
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
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>
<?php ob_end_flush(); ?>