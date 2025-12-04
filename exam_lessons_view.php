<?php
// File: exam_lessons_view.php
ob_start();
session_start();
require 'db_connect.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit;
}

$conn = get_db_connection();

// دریافت لیست آزمون‌ها
$exams = $conn->query("SELECT * FROM exams ORDER BY jalali_date DESC");

$selected_exam_id = isset($_GET['exam_id']) ? intval($_GET['exam_id']) : 0;
$exam_lessons = [];

if ($selected_exam_id) {
    // دریافت دروس اختصاص داده شده به آزمون
    $stmt = $conn->prepare("
        SELECT l.id, l.name, l.total_questions, l.coefficient 
        FROM exam_lessons el 
        JOIN lessons l ON el.lesson_id = l.id 
        WHERE el.exam_id = ?
        ORDER BY l.name
    ");
    $stmt->bind_param("i", $selected_exam_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $exam_lessons[] = $row;
    }
    $stmt->close();
}

$conn->close();
?>

<div class="container-fluid">
    <div class="card">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0"><i class="bi bi-journal-bookmark"></i> دروس اختصاص داده شده به آزمون‌ها</h5>
        </div>
        <div class="card-body">
            <form method="get" class="mb-4">
                <input type="hidden" name="tab" value="exam_lessons_view">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="exam_id" class="form-label">انتخاب آزمون</label>
                        <select name="exam_id" id="exam_id" class="form-select" required onchange="this.form.submit()">
                            <option value="">-- انتخاب آزمون --</option>
                            <?php while ($exam = $exams->fetch_assoc()): ?>
                                <option value="<?php echo $exam['id']; ?>" <?php echo $exam['id'] == $selected_exam_id ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($exam['name'] . ' - ' . $exam['jalali_date']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                </div>
            </form>

            <?php if ($selected_exam_id): ?>
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead class="table-dark">
                            <tr>
                                <th>#</th>
                                <th>نام درس</th>
                                <th>تعداد سوالات</th>
                                <th>ضریب درس</th>
                                <th>تعداد دانش‌آموزان وارد کرده</th>
                                <th>عملیات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($exam_lessons) > 0): ?>
                                <?php foreach ($exam_lessons as $index => $lesson): 
                                    // تعداد دانش‌آموزانی که این درس را وارد کرده‌اند
                                    $conn = get_db_connection();
                                    $student_count_stmt = $conn->prepare("
                                        SELECT COUNT(DISTINCT user_id) as student_count 
                                        FROM scores 
                                        WHERE lesson_id = ? AND exam_id = ?
                                    ");
                                    $student_count_stmt->bind_param("ii", $lesson['id'], $selected_exam_id);
                                    $student_count_stmt->execute();
                                    $student_count_stmt->bind_result($student_count);
                                    $student_count_stmt->fetch();
                                    $student_count_stmt->close();
                                    $conn->close();
                                ?>
                                    <tr>
                                        <td><?php echo $index + 1; ?></td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($lesson['name']); ?></strong>
                                        </td>
                                        <td>
                                            <span class="badge bg-secondary"><?php echo $lesson['total_questions']; ?> سوال</span>
                                        </td>
                                        <td>
                                            <span class="badge bg-warning text-dark"><?php echo $lesson['coefficient']; ?></span>
                                        </td>
                                        <td>
                                            <span class="badge bg-info"><?php echo $student_count; ?> دانش‌آموز</span>
                                        </td>
                                        <td>
                                            <a href="manage_exam_lessons.php?exam_id=<?php echo $selected_exam_id; ?>" 
                                               class="btn btn-sm btn-warning">
                                               <i class="bi bi-pencil"></i> ویرایش
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">
                                        <i class="bi bi-journal-x display-4"></i>
                                        <h5>هیچ درسی به این آزمون اختصاص داده نشده</h5>
                                        <p>لطفاً از قسمت مدیریت آزمون‌ها، دروس مورد نظر را به این آزمون اضافه کنید.</p>
                                        <a href="manage_exam_lessons.php?exam_id=<?php echo $selected_exam_id; ?>" class="btn btn-primary">
                                            <i class="bi bi-plus-circle"></i> اختصاص دروس به آزمون
                                        </a>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <div class="row mt-4">
                    <div class="col-md-4">
                        <div class="card bg-light">
                            <div class="card-body text-center">
                                <h6>تعداد دروس</h6>
                                <div class="display-6 text-primary"><?php echo count($exam_lessons); ?></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card bg-light">
                            <div class="card-body text-center">
                                <h6>میانگین ضریب</h6>
                                <div class="display-6 text-success">
                                    <?php 
                                    $total_coefficient = array_sum(array_column($exam_lessons, 'coefficient'));
                                    $avg_coefficient = count($exam_lessons) > 0 ? $total_coefficient / count($exam_lessons) : 0;
                                    echo round($avg_coefficient, 2);
                                    ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card bg-light">
                            <div class="card-body text-center">
                                <h6>کل سوالات</h6>
                                <div class="display-6 text-info">
                                    <?php echo array_sum(array_column($exam_lessons, 'total_questions')); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="text-center py-5">
                    <i class="bi bi-journal-text display-1 text-muted"></i>
                    <h5 class="text-muted mt-3">لطفاً یک آزمون انتخاب کنید</h5>
                    <p class="text-muted">برای مشاهده دروس اختصاص داده شده، ابتدا یک آزمون انتخاب نمایید.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php ob_end_flush(); ?>