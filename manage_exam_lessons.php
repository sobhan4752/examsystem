<?php
// File: manage_exam_lessons.php
ob_start();
session_start();
require 'db_connect.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit;
}

$exam_id = isset($_GET['exam_id']) ? intval($_GET['exam_id']) : 0;

if (!$exam_id) {
    $_SESSION['error'] = 'آزمون مشخص نشده است.';
    header("Location: admin_panel.php?tab=exams");
    exit;
}

// دریافت اطلاعات آزمون
$conn = get_db_connection();
$exam_stmt = $conn->prepare("SELECT name, jalali_date FROM exams WHERE id = ?");
$exam_stmt->bind_param("i", $exam_id);
$exam_stmt->execute();
$exam_stmt->bind_result($exam_name, $exam_date);
$exam_stmt->fetch();
$exam_stmt->close();

if (!$exam_name) {
    $_SESSION['error'] = 'آزمون یافت نشد.';
    header("Location: admin_panel.php?tab=exams");
    exit;
}

// دریافت درس‌های انتخاب شده برای این آزمون
$selected_lessons = [];
$selected_stmt = $conn->prepare("SELECT lesson_id FROM exam_lessons WHERE exam_id = ?");
$selected_stmt->bind_param("i", $exam_id);
$selected_stmt->execute();
$selected_result = $selected_stmt->get_result();
while ($row = $selected_result->fetch_assoc()) {
    $selected_lessons[] = $row['lesson_id'];
}
$selected_stmt->close();

// دریافت تمام درس‌ها
$all_lessons = $conn->query("SELECT id, name, coefficient FROM lessons ORDER BY name");

// ذخیره درس‌های انتخاب شده
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_lessons'])) {
    if (!validate_csrf_token($_POST['csrf_token'])) {
        die("CSRF token invalid");
    }

    $new_lessons = isset($_POST['lessons']) ? $_POST['lessons'] : [];
    $new_lessons = array_map('intval', $new_lessons);

    // حذف درس‌های قبلی
    $delete_stmt = $conn->prepare("DELETE FROM exam_lessons WHERE exam_id = ?");
    $delete_stmt->bind_param("i", $exam_id);
    $delete_stmt->execute();
    $delete_stmt->close();

    // افزودن درس‌های جدید
    if (!empty($new_lessons)) {
        $insert_stmt = $conn->prepare("INSERT INTO exam_lessons (exam_id, lesson_id) VALUES (?, ?)");
        foreach ($new_lessons as $lesson_id) {
            $insert_stmt->bind_param("ii", $exam_id, $lesson_id);
            $insert_stmt->execute();
        }
        $insert_stmt->close();
    }

    log_activity($_SESSION['admin_id'], "Updated exam lessons", "Exam ID: $exam_id");
    $_SESSION['success'] = 'درس‌های آزمون با موفقیت به‌روزرسانی شد.';
    header("Location: manage_exam_lessons.php?exam_id=" . $exam_id);
    exit;
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مدیریت درس‌های آزمون</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700&display=swap" rel="stylesheet">
    <link href="style.css" rel="stylesheet">
    <style>
        .lesson-selection {
            max-height: 500px;
            overflow-y: auto;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 15px;
        }
        .coefficient-badge {
            background: #ffc107;
            color: #212529;
            padding: 0.2rem 0.5rem;
            border-radius: 15px;
            font-size: 0.8rem;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <div class="container mt-4">
        <div class="card">
            <div class="card-header bg-primary text-white">
                <h4 class="mb-0">مدیریت درس‌های آزمون</h4>
            </div>
            <div class="card-body">
                <h5>آزمون: <?php echo htmlspecialchars($exam_name); ?> (<?php echo htmlspecialchars($exam_date); ?>)</h5>
                
                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
                <?php endif; ?>
                
                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-danger"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
                <?php endif; ?>

                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    
                    <div class="mb-3">
                        <label class="form-label">انتخاب درس‌های این آزمون:</label>
                        <div class="lesson-selection">
                            <?php while ($lesson = $all_lessons->fetch_assoc()): ?>
                                <div class="form-check mb-3 p-2 border rounded">
                                    <input class="form-check-input" type="checkbox" 
                                           name="lessons[]" 
                                           value="<?php echo $lesson['id']; ?>"
                                           id="lesson_<?php echo $lesson['id']; ?>"
                                           <?php echo in_array($lesson['id'], $selected_lessons) ? 'checked' : ''; ?>>
                                    <label class="form-check-label w-100" for="lesson_<?php echo $lesson['id']; ?>">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <span class="fw-bold"><?php echo htmlspecialchars($lesson['name']); ?></span>
                                            <span class="coefficient-badge">ضریب: <?php echo $lesson['coefficient']; ?></span>
                                        </div>
                                    </label>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    </div>
                    
                    <div class="alert alert-info">
                        <strong>💡 راهنما:</strong> فقط درس‌های انتخاب شده در محاسبه تراز کلی این آزمون учиты می‌شوند.
                    </div>
                    
                    <button type="submit" name="update_lessons" class="btn btn-success btn-lg">
                        💾 ذخیره تغییرات درس‌ها
                    </button>
                    <a href="admin_panel.php?tab=exams" class="btn btn-secondary btn-lg">بازگشت به مدیریت آزمون‌ها</a>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php ob_end_flush(); ?>