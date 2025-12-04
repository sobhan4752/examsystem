<?php
// File: repair_scores.php
ob_start();
session_start();
require 'db_connect.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit;
}

$conn = get_db_connection();

echo "<h3>ترمیم نمرات و محاسبات</h3>";

// محاسبه مجدد تمام نمرات تأیید شده
$scores_query = $conn->query("
    SELECT s.id, s.correct, s.wrong, s.unanswered, l.total_questions, l.coefficient 
    FROM scores s 
    JOIN lessons l ON s.lesson_id = l.id 
    WHERE s.approved = 1
");

$updated_count = 0;
$errors = [];

while ($score = $scores_query->fetch_assoc()) {
    // محاسبه درصد
    $total_questions = $score['total_questions'];
    $correct = $score['correct'];
    $wrong = $score['wrong'];
    
    $percent = ($total_questions > 0) ? (($correct - ($wrong / 3)) / $total_questions) * 100 : 0;
    $percent = round($percent, 2);
    
    // محاسبه تراز با ضریب
    $traz = calculate_traz_with_coefficient($percent, $score['coefficient']);
    $traz = round($traz, 0);
    
    // آپدیت در دیتابیس
    $update_stmt = $conn->prepare("UPDATE scores SET percent = ?, traz = ? WHERE id = ?");
    $update_stmt->bind_param("ddi", $percent, $traz, $score['id']);
    
    if ($update_stmt->execute()) {
        $updated_count++;
        echo "<p style='color:green'>✅ نمره ID {$score['id']} بروزرسانی شد - درصد: {$percent}% - تراز: {$traz}</p>";
    } else {
        $errors[] = "خطا در بروزرسانی نمره ID {$score['id']}";
        echo "<p style='color:red'>❌ خطا در بروزرسانی نمره ID {$score['id']}</p>";
    }
    $update_stmt->close();
}

echo "<h4>نتیجه:</h4>";
echo "<p>تعداد نمرات بروزرسانی شده: <strong>{$updated_count}</strong></p>";

if (!empty($errors)) {
    echo "<h4>خطاها:</h4>";
    foreach ($errors as $error) {
        echo "<p style='color:red'>{$error}</p>";
    }
}

$conn->close();

echo "<br><a href='admin_panel.php' class='btn btn-primary'>بازگشت به پنل مدیریت</a>";
?>