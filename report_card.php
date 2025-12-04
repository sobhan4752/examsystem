<?php
// File: report_card.php
ob_start();
session_start();
require 'db_connect.php';

if (!isset($_SESSION['student_id']) && !isset($_SESSION['admin_id'])) {
    header("Location: index.php");
    exit;
}

$conn = get_db_connection();
$user_id = isset($_SESSION['student_id']) ? $_SESSION['student_id'] : (isset($_GET['user_id']) ? intval($_GET['user_id']) : 0);

// دیباگ: لاگ اطلاعات
error_log("=== REPORT CARD DEBUG ===");
error_log("User ID: " . $user_id);

// Fetch student details
$stmt = $conn->prepare("SELECT name, code FROM users WHERE id = ? AND role = 'student'");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$stmt->bind_result($student_name, $student_code);
$student_data = $stmt->fetch();
$stmt->close();

if (!$student_data) {
    echo "<script>alert('دانش‌آموز یافت نشد'); window.location.href='admin_panel.php';</script>";
    exit;
}

error_log("Student: " . $student_name . " (" . $student_code . ")");

// Fetch exams for selection
$exams_query = $conn->prepare("SELECT DISTINCT e.id, e.name, e.jalali_date, e.status
                               FROM scores s
                               JOIN exams e ON s.exam_id = e.id
                               WHERE s.user_id = ? AND s.approved = 1
                               ORDER BY e.jalali_date DESC");
$exams_query->bind_param("i", $user_id);
$exams_query->execute();
$exams_result = $exams_query->get_result();

$exam_list = [];
while ($exam = $exams_result->fetch_assoc()) {
    $exam_list[] = $exam;
}
$exams_query->close();

error_log("Available exams: " . count($exam_list));

// Handle selected exam
$selected_exam_id = isset($_GET['exam_id']) ? intval($_GET['exam_id']) : (empty($exam_list) ? 0 : $exam_list[0]['id']);
error_log("Selected exam ID: " . $selected_exam_id);

// ابتدا داده‌های دانش‌آموز جاری را مستقیماً از دیتابیس بگیریم
$current_student_lessons = [];
$current_student_raw_data = [];

if ($selected_exam_id) {
    // دیباگ: دریافت مستقیم داده‌های دانش‌آموز جاری
    $current_student_query = $conn->prepare("
        SELECT 
            s.lesson_id,
            s.correct,
            s.wrong,
            s.unanswered,
            s.percent,
            l.name as lesson_name,
            l.total_questions,
            l.coefficient
        FROM scores s
        JOIN lessons l ON s.lesson_id = l.id
        WHERE s.user_id = ? AND s.exam_id = ? AND s.approved = 1
    ");
    $current_student_query->bind_param("ii", $user_id, $selected_exam_id);
    $current_student_query->execute();
    $current_student_result = $current_student_query->get_result();
    
    error_log("Current student scores found: " . $current_student_result->num_rows);
    
    while ($row = $current_student_result->fetch_assoc()) {
        error_log("Lesson: " . $row['lesson_name'] . " - Correct: " . $row['correct'] . " - Wrong: " . $row['wrong'] . " - Unanswered: " . $row['unanswered'] . " - Percent: " . $row['percent']);
        
        $current_student_raw_data[$row['lesson_id']] = $row;
        
        // Calculate raw score for this lesson: (correct * 3) - wrong
        $raw_score = ($row['correct'] * 3) - $row['wrong'];
        $weighted_score = $raw_score * $row['coefficient'];
        
        // Determine status
        $percentage = $row['percent'];
        $status = '';
        $status_class = '';
        
        if ($percentage >= 81) {
            $status = 'عالی';
            $status_class = 'excellent';
        } elseif ($percentage >= 60) {
            $status = 'خوب';
            $status_class = 'good';
        } elseif ($percentage >= 46) {
            $status = 'متوسط';
            $status_class = 'average';
        } elseif ($percentage >= 31) {
            $status = 'نیاز به تلاش بیشتر';
            $status_class = 'need-effort';
        } else {
            $status = 'نیاز به مدرسه';
            $status_class = 'need-school';
        }
        
        $current_student_lessons[] = [
            'lesson_id' => $row['lesson_id'],
            'lesson_name' => $row['lesson_name'],
            'correct' => $row['correct'],
            'wrong' => $row['wrong'],
            'unanswered' => $row['unanswered'],
            'percentage' => $percentage,
            'status' => $status,
            'status_class' => $status_class,
            'total_questions' => $row['total_questions'],
            'coefficient' => $row['coefficient'],
            'raw_score' => $raw_score,
            'weighted_score' => $weighted_score
        ];
    }
    $current_student_query->close();
    
    error_log("Processed lessons: " . count($current_student_lessons));

    // Step 1: Calculate raw scores for all students in this exam (برای محاسبه تراز و رتبه)
    $all_students_scores_query = $conn->prepare("
        SELECT 
            s.user_id,
            s.lesson_id,
            s.correct,
            s.wrong,
            l.coefficient
        FROM scores s
        JOIN lessons l ON s.lesson_id = l.id
        WHERE s.exam_id = ? AND s.approved = 1
    ");
    $all_students_scores_query->bind_param("i", $selected_exam_id);
    $all_students_scores_query->execute();
    $all_students_scores_result = $all_students_scores_query->get_result();

    $student_scores = [];
    $current_student_weighted_total = 0;
    
    while ($row = $all_students_scores_result->fetch_assoc()) {
        $student_user_id = $row['user_id'];
        if (!isset($student_scores[$student_user_id])) {
            $student_scores[$student_user_id] = [
                'total_weighted_score' => 0,
                'lessons' => []
            ];
        }
        
        // Calculate raw score for this lesson: (correct * 3) - wrong
        $raw_score = ($row['correct'] * 3) - $row['wrong'];
        
        // Apply coefficient and add to total weighted score
        $weighted_score = $raw_score * $row['coefficient'];
        $student_scores[$student_user_id]['total_weighted_score'] += $weighted_score;
        
        // اگر دانش‌آموز جاری است، مجموع وزنی را ذخیره کن
        if ($student_user_id == $user_id) {
            $current_student_weighted_total += $weighted_score;
        }
    }
    $all_students_scores_query->close();

    error_log("Total students in exam: " . count($student_scores));
    error_log("Current student weighted total: " . $current_student_weighted_total);

    // Step 2: Calculate population parameters (μ and σ)
    $mean = 0;
    $standard_deviation = 1;
    $z_score = 0;
    $t_score = 5000;
    
    if (!empty($student_scores)) {
        $total_students = count($student_scores);
        
        // Calculate mean (μ)
        $total_scores_sum = 0;
        foreach ($student_scores as $score_data) {
            $total_scores_sum += $score_data['total_weighted_score'];
        }
        $mean = $total_scores_sum / $total_students;
        
        // Calculate standard deviation (σ)
        $variance_sum = 0;
        foreach ($student_scores as $score_data) {
            $variance_sum += pow($score_data['total_weighted_score'] - $mean, 2);
        }
        $standard_deviation = sqrt($variance_sum / $total_students);
        
        // Avoid division by zero
        if ($standard_deviation == 0) {
            $standard_deviation = 1;
        }
        
        // Calculate Z-score and T-score for current student
        $X = $current_student_weighted_total;
        $z_score = ($X - $mean) / $standard_deviation;
        $t_score = ($z_score * 1000) + 5000;
        $t_score = round($t_score, 0);
        
        error_log("Mean: " . $mean . ", Std Dev: " . $standard_deviation . ", Z-score: " . $z_score . ", T-score: " . $t_score);
    }

    // Calculate rank
    $rank = 1;
    if (!empty($student_scores)) {
        // Sort students by weighted total score descending
        uasort($student_scores, function($a, $b) {
            return $b['total_weighted_score'] <=> $a['total_weighted_score'];
        });
        
        // Find current student's rank
        foreach ($student_scores as $student_user_id => $score_data) {
            if ($student_user_id == $user_id) {
                break;
            }
            $rank++;
        }
    }

    error_log("Rank: " . $rank);

    // Get exam details
    $exam_query = $conn->prepare("SELECT name, jalali_date FROM exams WHERE id = ?");
    $exam_query->bind_param("i", $selected_exam_id);
    $exam_query->execute();
    $exam_query->bind_result($exam_name, $exam_date);
    $exam_query->fetch();
    $exam_query->close();
    
    error_log("Exam: " . $exam_name . " - " . $exam_date);
} else {
    $current_student_lessons = [];
    $current_student_weighted_total = 0;
    $rank = 1;
    $exam_name = '';
    $exam_date = '';
    $t_score = 5000;
    $mean = 0;
    $standard_deviation = 1;
    $z_score = 0;
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>کارنامه دانش‌آموز</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700&display=swap" rel="stylesheet">
    <link href="style.css" rel="stylesheet">
    <style>
        .report-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 2rem;
            border-radius: 15px 15px 0 0;
            margin-bottom: 0;
        }
        .report-card {
            border: 2px solid #667eea;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
        }
        .stats-card {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            border-left: 4px solid #007bff;
        }
        .coefficient-badge {
            background: #ffc107;
            color: #212529;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: bold;
        }
        .traz-display {
            font-size: 1.2rem;
            font-weight: bold;
            color: #28a745;
        }
        .rank-display {
            font-size: 1.2rem;
            font-weight: bold;
            color: #dc3545;
        }
        .score-details {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 0.5rem;
            font-size: 0.85rem;
        }
        .correct-score { color: #28a745; font-weight: bold; }
        .wrong-score { color: #dc3545; font-weight: bold; }
        .unanswered-score { color: #6c757d; font-weight: bold; }
        
        /* استایل‌های وضعیت دروس */
        .status-excellent {
            background: linear-gradient(135deg, #28a745, #20c997);
            color: white;
            padding: 0.4rem 0.8rem;
            border-radius: 20px;
            font-weight: bold;
            font-size: 0.85rem;
        }
        .status-good {
            background: linear-gradient(135deg, #17a2b8, #6f42c1);
            color: white;
            padding: 0.4rem 0.8rem;
            border-radius: 20px;
            font-weight: bold;
            font-size: 0.85rem;
        }
        .status-average {
            background: linear-gradient(135deg, #ffc107, #fd7e14);
            color: white;
            padding: 0.4rem 0.8rem;
            border-radius: 20px;
            font-weight: bold;
            font-size: 0.85rem;
        }
        .status-need-effort {
            background: linear-gradient(135deg, #ff6b6b, #e83e8c);
            color: white;
            padding: 0.4rem 0.8rem;
            border-radius: 20px;
            font-weight: bold;
            font-size: 0.85rem;
        }
        .status-need-school {
            background: linear-gradient(135deg, #dc3545, #c82333);
            color: white;
            padding: 0.4rem 0.8rem;
            border-radius: 20px;
            font-weight: bold;
            font-size: 0.85rem;
        }
        
        .lesson-info {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 0.5rem;
        }
        .lesson-name {
            font-weight: bold;
            font-size: 1.1rem;
        }
        .calculation-info {
            background: linear-gradient(135deg, #e3f2fd, #bbdefb);
            border-radius: 10px;
            padding: 1rem;
            margin-top: 1rem;
        }
        
        .nav-pills .nav-link.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
        .percentage-display {
            font-size: 1.1rem;
            font-weight: bold;
        }
        
        /* استایل دیباگ */
        .debug-info {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: 5px;
            padding: 10px;
            margin: 10px 0;
            font-family: monospace;
            font-size: 12px;
        }
    </style>
</head>
<body>
    <div class="container py-4">
        <div class="report-card">
            <!-- هدر کارنامه -->
            <div class="report-header text-center">
                <h1 class="mb-3">📊 کارنامه تحصیلی</h1>
                <div class="row">
                    <div class="col-md-4">
                        <h4 class="mb-2">نام: <?php echo htmlspecialchars($student_name); ?></h4>
                    </div>
                    <div class="col-md-4">
                        <h4 class="mb-2">کد: <?php echo htmlspecialchars($student_code); ?></h4>
                    </div>
                    <div class="col-md-4">
                        <h4 class="mb-2">آزمون: <?php echo htmlspecialchars($exam_name . ' - ' . $exam_date); ?></h4>
                    </div>
                </div>
            </div>

            <div class="card-body">
                <!-- ناوبری آزمون‌ها -->
                <?php if (!empty($exam_list)): ?>
                <div class="mb-4">
                    <h5 class="mb-3">انتخاب آزمون:</h5>
                    <div class="d-flex flex-wrap gap-2">
                        <?php foreach ($exam_list as $exam): ?>
                            <a class="btn btn-sm <?php echo $exam['id'] == $selected_exam_id ? 'btn-primary' : 'btn-outline-primary'; ?>" 
                               href="?exam_id=<?php echo $exam['id']; ?><?php echo isset($_GET['user_id']) ? '&user_id=' . $_GET['user_id'] : ''; ?>">
                                <?php echo htmlspecialchars($exam['name']); ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <a href="<?php echo isset($_SESSION['admin_id']) ? 'admin_panel.php' : 'student_login.php'; ?>" 
                   class="btn btn-primary mb-4">
                   ← بازگشت
                </a>

                <?php if (empty($exam_list)): ?>
                    <div class="alert alert-info text-center py-4">
                        <h4>📝 هیچ آزمون با نمره تأییدشده‌ای موجود نیست</h4>
                        <p class="mb-0">لطفاً پس از تأیید نمرات توسط مدیر، مجدداً مراجعه فرمایید.</p>
                    </div>
                <?php elseif ($selected_exam_id && !empty($current_student_lessons)): ?>
                    
                    <!-- بخش دیباگ (فقط برای توسعه) -->
                    <?php if (isset($_GET['debug'])): ?>
                    <div class="debug-info">
                        <strong>اطلاعات دیباگ:</strong><br>
                        دانش‌آموز: <?php echo $user_id; ?><br>
                        آزمون: <?php echo $selected_exam_id; ?><br>
                        تعداد دروس: <?php echo count($current_student_lessons); ?><br>
                        <?php foreach ($current_student_lessons as $lesson): ?>
                            درس: <?php echo $lesson['lesson_name']; ?> - 
                            صحیح: <?php echo $lesson['correct']; ?> - 
                            غلط: <?php echo $lesson['wrong']; ?> - 
                            نزده: <?php echo $lesson['unanswered']; ?><br>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>

                    <!-- آمار کلی -->
                    <div class="row mb-4">
                        <div class="col-md-4">
                            <div class="stats-card text-center">
                                <h6 class="text-muted">تراز استاندارد</h6>
                                <div class="traz-display"><?php echo number_format($t_score); ?></div>
                                <small class="text-muted">T-Score</small>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="stats-card text-center">
                                <h6 class="text-muted">رتبه</h6>
                                <div class="rank-display"><?php echo $rank; ?></div>
                                <small class="text-muted">در بین دانش‌آموزان</small>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="stats-card text-center">
                                <h6 class="text-muted">نمره وزنی کل</h6>
                                <div class="text-primary" style="font-size: 1.2rem; font-weight: bold;">
                                    <?php echo number_format($current_student_weighted_total, 2); ?>
                                </div>
                                <small class="text-muted">Weighted Total</small>
                            </div>
                        </div>
                    </div>

                    <!-- جدول نتایج دروس -->
                    <div class="table-responsive">
                        <table class="table table-striped table-hover">
                            <thead class="table-dark">
                                <tr>
                                    <th>نام درس</th>
                                    <th>وضعیت</th>
                                    <th>ضریب</th>
                                    <th>درصد</th>
                                    <th>نمره خام</th>
                                    <th>نمره وزنی</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($current_student_lessons as $lesson): ?>
                                <tr>
                                    <td>
                                        <div class="lesson-info">
                                            <div class="lesson-name"><?php echo htmlspecialchars($lesson['lesson_name']); ?></div>
                                        </div>
                                        <div class="score-details">
                                            <div class="row text-center">
                                                <div class="col-4">
                                                    <span class="correct-score">✅ <?php echo $lesson['correct']; ?></span>
                                                    <br><small class="text-muted">صحیح</small>
                                                </div>
                                                <div class="col-4">
                                                    <span class="wrong-score">❌ <?php echo $lesson['wrong']; ?></span>
                                                    <br><small class="text-muted">غلط</small>
                                                </div>
                                                <div class="col-4">
                                                    <span class="unanswered-score">⚪ <?php echo $lesson['unanswered']; ?></span>
                                                    <br><small class="text-muted">نزده</small>
                                                </div>
                                            </div>
                                            <div class="text-center mt-1">
                                                <small class="text-muted">کل سوالات: <?php echo $lesson['total_questions']; ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="status-<?php echo $lesson['status_class']; ?>">
                                            <?php echo $lesson['status']; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="coefficient-badge"><?php echo $lesson['coefficient']; ?></span>
                                    </td>
                                    <td>
                                        <span class="fw-bold percentage-display <?php echo $lesson['percentage'] >= 60 ? 'text-success' : 'text-danger'; ?>">
                                            <?php echo round($lesson['percentage'], 2); ?>%
                                        </span>
                                    </td>
                                    <td>
                                        <span class="fw-bold text-info"><?php echo $lesson['raw_score']; ?></span>
                                    </td>
                                    <td>
                                        <span class="fw-bold text-primary"><?php echo round($lesson['weighted_score'], 2); ?></span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- اطلاعات محاسبات -->
                    <div class="calculation-info">
                        <h6>🧮 اطلاعات محاسبات تراز:</h6>
                        <div class="row">
                            <div class="col-md-4">
                                <strong>میانگین کل (μ):</strong> <?php echo number_format($mean, 2); ?>
                            </div>
                            <div class="col-md-4">
                                <strong>انحراف معیار (σ):</strong> <?php echo number_format($standard_deviation, 2); ?>
                            </div>
                            <div class="col-md-4">
                                <strong>نمره Z:</strong> <?php echo number_format($z_score, 2); ?>
                            </div>
                        </div>
                    </div>

                    <!-- راهنمای وضعیت دروس -->
                    <div class="alert alert-info mt-4">
                        <h6>📊 راهنمای وضعیت دروس:</h6>
                        <div class="row text-center mt-3">
                            <div class="col-md-2 col-6 mb-2">
                                <span class="status-excellent d-inline-block mb-1">عالی</span>
                                <br><small>81% - 100%</small>
                            </div>
                            <div class="col-md-2 col-6 mb-2">
                                <span class="status-good d-inline-block mb-1">خوب</span>
                                <br><small>60% - 80%</small>
                            </div>
                            <div class="col-md-3 col-6 mb-2">
                                <span class="status-average d-inline-block mb-1">متوسط</span>
                                <br><small>46% - 59%</small>
                            </div>
                            <div class="col-md-3 col-6 mb-2">
                                <span class="status-need-effort d-inline-block mb-1">نیاز به تلاش بیشتر</span>
                                <br><small>31% - 45%</small>
                            </div>
                            <div class="col-md-2 col-6 mb-2">
                                <span class="status-need-school d-inline-block mb-1">نیاز به مدرسه</span>
                                <br><small>0% - 30%</small>
                            </div>
                        </div>
                    </div>

                <?php elseif ($selected_exam_id): ?>
                    <div class="alert alert-warning text-center py-4">
                        <h4>⚠️ داده‌ای یافت نشد</h4>
                        <p class="mb-0">هیچ داده‌ای برای آزمون انتخاب‌شده موجود نیست.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php ob_end_flush(); ?>