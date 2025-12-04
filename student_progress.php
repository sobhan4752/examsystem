<?php
// File: student_progress.php
ob_start();
session_start();
require 'db_connect.php';

if (!isset($_SESSION['student_id'])) {
    header("Location: student_login.php");
    exit;
}

$student_id = $_SESSION['student_id'];

// دریافت آزمون‌های موجود
$conn = get_db_connection();
$exams = $conn->query("SELECT id, name, jalali_date FROM exams WHERE status = 'active' ORDER BY jalali_date DESC");
$conn->close();

// پردازش انتخاب آزمون‌ها
$selected_exams = [];
$comparison_data = [];

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['compare_exams'])) {
    $exam_ids = [
        intval($_POST['exam1']),
        intval($_POST['exam2']),
        intval($_POST['exam3'])
    ];
    
    if (count(array_unique($exam_ids)) != 3) {
        $error_message = 'لطفاً سه آزمون متفاوت انتخاب کنید.';
    } else {
        $conn = get_db_connection();
        
        // دریافت نمرات برای هر سه آزمون
        foreach ($exam_ids as $index => $exam_id) {
            if ($exam_id > 0) {
                $stmt = $conn->prepare("
                    SELECT l.name as lesson_name, s.percent 
                    FROM scores s 
                    JOIN lessons l ON s.lesson_id = l.id 
                    WHERE s.user_id = ? AND s.exam_id = ? AND s.approved = 1
                ");
                $stmt->bind_param("ii", $student_id, $exam_id);
                $stmt->execute();
                $result = $stmt->get_result();
                
                $exam_data = [];
                while ($row = $result->fetch_assoc()) {
                    $exam_data[$row['lesson_name']] = $row['percent'];
                }
                $selected_exams[$index] = [
                    'id' => $exam_id,
                    'data' => $exam_data
                ];
                $stmt->close();
            }
        }
        
        // دریافت نام آزمون‌ها
        $exam_names = [];
        foreach ($exam_ids as $exam_id) {
            $stmt = $conn->prepare("SELECT name, jalali_date FROM exams WHERE id = ?");
            $stmt->bind_param("i", $exam_id);
            $stmt->execute();
            $stmt->bind_result($name, $date);
            $stmt->fetch();
            $exam_names[$exam_id] = $name . ' - ' . $date;
            $stmt->close();
        }
        
        $conn->close();
        
        // تحلیل و مقایسه داده‌ها
        $all_lessons = [];
        foreach ($selected_exams as $exam) {
            $all_lessons = array_merge($all_lessons, array_keys($exam['data']));
        }
        $all_lessons = array_unique($all_lessons);
        
        foreach ($all_lessons as $lesson) {
            $percentages = [];
            foreach ($selected_exams as $exam) {
                $percentages[] = $exam['data'][$lesson] ?? null;
            }
            
            // تحلیل روند
            $trend = analyze_trend($percentages);
            
            $comparison_data[$lesson] = [
                'percentages' => $percentages,
                'trend' => $trend
            ];
        }
    }
}

// تابع تحلیل روند
function analyze_trend($percentages) {
    $valid_percentages = array_filter($percentages, function($p) { return !is_null($p); });
    
    if (count($valid_percentages) < 2) {
        return ['type' => 'not_enough_data', 'message' => 'داده کافی برای تحلیل موجود نیست'];
    }
    
    // حذف مقادیر null و محاسبه تغییرات
    $changes = [];
    $prev = null;
    foreach ($percentages as $p) {
        if (!is_null($p)) {
            if (!is_null($prev)) {
                $changes[] = $p - $prev;
            }
            $prev = $p;
        }
    }
    
    $avg_change = array_sum($changes) / count($changes);
    $total_change = end($valid_percentages) - reset($valid_percentages);
    
    if ($total_change > 5) {
        return [
            'type' => 'improving',
            'message' => '🎉 پیشرفت عالی دارید! روند صعودی ادامه دار باشد.',
            'change' => $total_change
        ];
    } elseif ($total_change > 2) {
        return [
            'type' => 'slightly_improving', 
            'message' => '📈 خوبه! کمی پیشرفت داشتید.',
            'change' => $total_change
        ];
    } elseif ($total_change >= -2) {
        return [
            'type' => 'stable',
            'message' => '⚖️ وضعیت پایدار است. نیاز به تلاش بیشتر.',
            'change' => $total_change
        ];
    } elseif ($total_change >= -5) {
        return [
            'type' => 'slightly_declining',
            'message' => '📉 کمی افت داشتید. نیاز به بررسی دارد.',
            'change' => $total_change
        ];
    } else {
        return [
            'type' => 'declining',
            'message' => '⚠️ افت محسوس! نیاز به تمرین و پیگیری فوری.',
            'change' => $total_change
        ];
    }
}
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مقایسه پیشرفت تحصیلی</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700&display=swap" rel="stylesheet">
    <link href="style.css" rel="stylesheet">
    <style>
        .trend-improving { background: linear-gradient(135deg, #d4edda, #c3e6cb); border-right: 4px solid #28a745; }
        .trend-slightly-improving { background: #e2f0fd; border-right: 4px solid #17a2b8; }
        .trend-stable { background: #fff3cd; border-right: 4px solid #ffc107; }
        .trend-slightly-declining { background: #f8d7da; border-right: 4px solid #e83e8c; }
        .trend-declining { background: linear-gradient(135deg, #f8d7da, #f5c6cb); border-right: 4px solid #dc3545; }
        
        .percentage-change {
            font-weight: bold;
            padding: 2px 8px;
            border-radius: 15px;
            font-size: 0.9rem;
        }
        .change-positive { background: #28a745; color: white; }
        .change-negative { background: #dc3545; color: white; }
        .change-neutral { background: #6c757d; color: white; }
        
        .chart-container {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin: 15px 0;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="card p-4">
            <h2 class="text-center mb-4 text-primary">📊 مقایسه پیشرفت تحصیلی</h2>
            
            <a href="student_login.php" class="btn btn-primary mb-4">← بازگشت به پنل دانش‌آموز</a>

            <!-- فرم انتخاب آزمون‌ها -->
            <div class="card mb-4">
                <div class="card-header bg-info text-white">
                    <h5 class="mb-0">🎯 انتخاب آزمون‌ها برای مقایسه</h5>
                </div>
                <div class="card-body">
                    <form method="post">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">آزمون اول</label>
                                <select name="exam1" class="form-select" required>
                                    <option value="">-- انتخاب کنید --</option>
                                    <?php while ($exam = $exams->fetch_assoc()): ?>
                                        <option value="<?php echo $exam['id']; ?>">
                                            <?php echo htmlspecialchars($exam['name'] . ' - ' . $exam['jalali_date']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">آزمون دوم</label>
                                <select name="exam2" class="form-select" required>
                                    <option value="">-- انتخاب کنید --</option>
                                    <?php $exams->data_seek(0); while ($exam = $exams->fetch_assoc()): ?>
                                        <option value="<?php echo $exam['id']; ?>">
                                            <?php echo htmlspecialchars($exam['name'] . ' - ' . $exam['jalali_date']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">آزمون سوم</label>
                                <select name="exam3" class="form-select" required>
                                    <option value="">-- انتخاب کنید --</option>
                                    <?php $exams->data_seek(0); while ($exam = $exams->fetch_assoc()): ?>
                                        <option value="<?php echo $exam['id']; ?>">
                                            <?php echo htmlspecialchars($exam['name'] . ' - ' . $exam['jalali_date']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                        </div>
                        <button type="submit" name="compare_exams" class="btn btn-success mt-3 w-100">
                            🔍 تحلیل و مقایسه
                        </button>
                    </form>
                </div>
            </div>

            <!-- نتایج مقایسه -->
            <?php if (!empty($comparison_data)): ?>
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">📈 نتایج تحلیل پیشرفت</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped table-hover">
                                <thead class="table-dark">
                                    <tr>
                                        <th>نام درس</th>
                                        <?php foreach ($selected_exams as $index => $exam): ?>
                                            <th class="text-center">
                                                آزمون <?php echo $index + 1; ?><br>
                                                <small><?php echo $exam_names[$exam['id']]; ?></small>
                                            </th>
                                        <?php endforeach; ?>
                                        <th>تحلیل روند</th>
                                        <th>تغییر کلی</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($comparison_data as $lesson => $data): ?>
                                        <tr class="trend-<?php echo $data['trend']['type']; ?>">
                                            <td><strong><?php echo htmlspecialchars($lesson); ?></strong></td>
                                            <?php foreach ($data['percentages'] as $percentage): ?>
                                                <td class="text-center">
                                                    <?php if (!is_null($percentage)): ?>
                                                        <span class="fw-bold <?php echo $percentage >= 50 ? 'text-success' : 'text-danger'; ?>">
                                                            <?php echo number_format($percentage, 1); ?>%
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="text-muted">-</span>
                                                    <?php endif; ?>
                                                </td>
                                            <?php endforeach; ?>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <?php 
                                                    $icon = '';
                                                    if ($data['trend']['type'] == 'improving') $icon = '📈';
                                                    elseif ($data['trend']['type'] == 'slightly_improving') $icon = '↗️';
                                                    elseif ($data['trend']['type'] == 'stable') $icon = '➡️';
                                                    elseif ($data['trend']['type'] == 'slightly_declining') $icon = '↘️';
                                                    else $icon = '📉';
                                                    ?>
                                                    <span class="me-2"><?php echo $icon; ?></span>
                                                    <span><?php echo $data['trend']['message']; ?></span>
                                                </div>
                                            </td>
                                            <td class="text-center">
                                                <?php if (isset($data['trend']['change'])): 
                                                    $change = $data['trend']['change'];
                                                    $class = $change > 0 ? 'change-positive' : ($change < 0 ? 'change-negative' : 'change-neutral');
                                                    $sign = $change > 0 ? '+' : '';
                                                ?>
                                                    <span class="percentage-change <?php echo $class; ?>">
                                                        <?php echo $sign . number_format($change, 1); ?>%
                                                    </span>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- خلاصه کلی -->
                        <div class="chart-container mt-4">
                            <h5 class="text-center mb-3">📊 نمودار تغییرات میانگین درصدها</h5>
                            <div class="row text-center">
                                <?php 
                                $avg_percentages = [];
                                foreach ($selected_exams as $index => $exam) {
                                    $valid_scores = array_filter($exam['data']);
                                    $avg_percentages[] = count($valid_scores) > 0 ? 
                                        array_sum($valid_scores) / count($valid_scores) : 0;
                                }
                                ?>
                                <?php foreach ($avg_percentages as $index => $avg): ?>
                                    <div class="col-md-4">
                                        <div class="card">
                                            <div class="card-body">
                                                <h6>آزمون <?php echo $index + 1; ?></h6>
                                                <div class="display-4 fw-bold 
                                                    <?php echo $avg >= 50 ? 'text-success' : 'text-danger'; ?>">
                                                    <?php echo number_format($avg, 1); ?>%
                                                </div>
                                                <small class="text-muted">میانگین درصد</small>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- راهنمای تحلیل -->
                        <div class="alert alert-info mt-3">
                            <h6>💡 راهنمای تحلیل:</h6>
                            <div class="row text-center">
                                <div class="col-md-2 col-6 mb-2">
                                    <span class="badge bg-success">📈 پیشرفت عالی</span>
                                    <br><small>+5% و بیشتر</small>
                                </div>
                                <div class="col-md-3 col-6 mb-2">
                                    <span class="badge bg-info">↗️ پیشرفت جزئی</span>
                                    <br><small>+2% تا +5%</small>
                                </div>
                                <div class="col-md-2 col-6 mb-2">
                                    <span class="badge bg-warning">➡️ وضعیت پایدار</span>
                                    <br><small>±2%</small>
                                </div>
                                <div class="col-md-3 col-6 mb-2">
                                    <span class="badge bg-danger">↘️ افت جزئی</span>
                                    <br><small>-2% تا -5%</small>
                                </div>
                                <div class="col-md-2 col-6 mb-2">
                                    <span class="badge bg-dark">📉 افت محسوس</span>
                                    <br><small>-5% و کمتر</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php ob_end_flush(); ?>