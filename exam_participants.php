<?php
// File: exam_participants.php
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
$participants = [];

if ($selected_exam_id) {
    // دریافت شرکت‌کنندگان آزمون
    $stmt = $conn->prepare("
        SELECT DISTINCT u.id, u.name, u.code 
        FROM scores s 
        JOIN users u ON s.user_id = u.id 
        WHERE s.exam_id = ? AND u.role = 'student'
        ORDER BY u.name
    ");
    $stmt->bind_param("i", $selected_exam_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $participants[] = $row;
    }
    $stmt->close();
}

$conn->close();
?>

<div class="container-fluid">
    <div class="card">
        <div class="card-header bg-info text-white">
            <h5 class="mb-0"><i class="bi bi-people-check"></i> لیست شرکت‌کنندگان آزمون</h5>
        </div>
        <div class="card-body">
            <form method="get" class="mb-4">
                <input type="hidden" name="tab" value="exam_participants">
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
                                <th>نام دانش‌آموز</th>
                                <th>کد دانش‌آموزی</th>
                                <th>تعداد دروس وارد شده</th>
                                <th>عملیات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($participants) > 0): ?>
                                <?php foreach ($participants as $index => $participant): 
                                    // تعداد دروس وارد شده توسط دانش‌آموز
                                    $conn = get_db_connection();
                                    $lesson_count_stmt = $conn->prepare("
                                        SELECT COUNT(DISTINCT lesson_id) as lesson_count 
                                        FROM scores 
                                        WHERE user_id = ? AND exam_id = ?
                                    ");
                                    $lesson_count_stmt->bind_param("ii", $participant['id'], $selected_exam_id);
                                    $lesson_count_stmt->execute();
                                    $lesson_count_stmt->bind_result($lesson_count);
                                    $lesson_count_stmt->fetch();
                                    $lesson_count_stmt->close();
                                    $conn->close();
                                ?>
                                    <tr>
                                        <td><?php echo $index + 1; ?></td>
                                        <td><?php echo htmlspecialchars($participant['name']); ?></td>
                                        <td><?php echo htmlspecialchars($participant['code']); ?></td>
                                        <td>
                                            <span class="badge bg-primary"><?php echo $lesson_count; ?> درس</span>
                                        </td>
                                        <td>
                                            <a href="report_card.php?user_id=<?php echo $participant['id']; ?>&exam_id=<?php echo $selected_exam_id; ?>" 
                                               class="btn btn-sm btn-info" target="_blank">
                                               <i class="bi bi-eye"></i> مشاهده کارنامه
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">
                                        <i class="bi bi-people display-4"></i>
                                        <h5>هیچ شرکت‌کننده‌ای یافت نشد</h5>
                                        <p>هنوز هیچ دانش‌آموزی در این آزمون نمره وارد نکرده است.</p>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <div class="alert alert-info mt-3">
                    <strong>تعداد کل شرکت‌کنندگان:</strong> 
                    <span class="badge bg-success fs-6"><?php echo count($participants); ?> نفر</span>
                </div>
            <?php else: ?>
                <div class="text-center py-5">
                    <i class="bi bi-journal-text display-1 text-muted"></i>
                    <h5 class="text-muted mt-3">لطفاً یک آزمون انتخاب کنید</h5>
                    <p class="text-muted">برای مشاهده لیست شرکت‌کنندگان، ابتدا یک آزمون انتخاب نمایید.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php ob_end_flush(); ?>