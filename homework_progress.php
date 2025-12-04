<?php
// File: homework_progress.php
ob_start();
session_start();
require 'db_connect.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit;
}

$conn = get_db_connection();

// دریافت لیست دانش‌آموزان
$students = $conn->query("SELECT id, name, code FROM users WHERE role = 'student' ORDER BY name");

$selected_student_id = isset($_GET['student_id']) ? intval($_GET['student_id']) : 0;
$student_homeworks = [];

if ($selected_student_id) {
    // دریافت تکالیف دانش‌آموز
    $stmt = $conn->prepare("
        SELECT h.*, u.name as teacher_name,
               COUNT(JSON_EXTRACT(h.progress_updates, '$')) as progress_count,
               h.grade,
               CASE 
                   WHEN h.grade IS NOT NULL THEN 'graded'
                   WHEN h.deadline < NOW() THEN 'expired'
                   ELSE 'active'
               END as status
        FROM homeworks h 
        JOIN users u ON h.created_by = u.id 
        WHERE h.student_id = ?
        ORDER BY h.deadline DESC
    ");
    $stmt->bind_param("i", $selected_student_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $student_homeworks[] = $row;
    }
    $stmt->close();
}

$conn->close();
?>

<div class="container-fluid">
    <div class="card">
        <div class="card-header bg-success text-white">
            <h5 class="mb-0"><i class="bi bi-graph-up-arrow"></i> پیگیری پیشرفت تکالیف دانش‌آموزان</h5>
        </div>
        <div class="card-body">
            <form method="get" class="mb-4">
                <input type="hidden" name="tab" value="homework_progress">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="student_id" class="form-label">انتخاب دانش‌آموز</label>
                        <select name="student_id" id="student_id" class="form-select" required onchange="this.form.submit()">
                            <option value="">-- انتخاب دانش‌آموز --</option>
                            <?php while ($student = $students->fetch_assoc()): ?>
                                <option value="<?php echo $student['id']; ?>" <?php echo $student['id'] == $selected_student_id ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($student['name'] . ' (' . $student['code'] . ')'); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                </div>
            </form>

            <?php if ($selected_student_id): ?>
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card bg-primary text-white">
                            <div class="card-body text-center">
                                <h6>کل تکالیف</h6>
                                <div class="display-6"><?php echo count($student_homeworks); ?></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-success text-white">
                            <div class="card-body text-center">
                                <h6>تکالیف تصحیح شده</h6>
                                <div class="display-6">
                                    <?php echo count(array_filter($student_homeworks, function($hw) { 
                                        return $hw['grade'] !== null; 
                                    })); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-warning text-white">
                            <div class="card-body text-center">
                                <h6>در حال انجام</h6>
                                <div class="display-6">
                                    <?php echo count(array_filter($student_homeworks, function($hw) { 
                                        return $hw['status'] === 'active'; 
                                    })); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-danger text-white">
                            <div class="card-body text-center">
                                <h6>تکالیف منقضی</h6>
                                <div class="display-6">
                                    <?php echo count(array_filter($student_homeworks, function($hw) { 
                                        return $hw['status'] === 'expired'; 
                                    })); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead class="table-dark">
                            <tr>
                                <th>عنوان تکلیف</th>
                                <th>معلم</th>
                                <th>مهلت تحویل</th>
                                <th>تعداد به‌روزرسانی‌ها</th>
                                <th>وضعیت</th>
                                <th>نمره</th>
                                <th>عملیات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($student_homeworks) > 0): ?>
                                <?php foreach ($student_homeworks as $homework): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($homework['title']); ?></strong>
                                        </td>
                                        <td><?php echo htmlspecialchars($homework['teacher_name']); ?></td>
                                        <td>
                                            <?php echo date('Y/m/d H:i', strtotime($homework['deadline'])); ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-info"><?php echo $homework['progress_count']; ?> بار</span>
                                        </td>
                                        <td>
                                            <?php if ($homework['status'] === 'graded'): ?>
                                                <span class="badge bg-success">تصحیح شده</span>
                                            <?php elseif ($homework['status'] === 'expired'): ?>
                                                <span class="badge bg-danger">منقضی شده</span>
                                            <?php else: ?>
                                                <span class="badge bg-warning">در حال انجام</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($homework['grade'] !== null): ?>
                                                <span class="badge bg-primary"><?php echo $homework['grade']; ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <button type="button" class="btn btn-sm btn-info" 
                                                    onclick="showHomeworkProgress(<?php echo $homework['id']; ?>)">
                                                <i class="bi bi-eye"></i> مشاهده پیشرفت
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">
                                        <i class="bi bi-journal-x display-4"></i>
                                        <h5>هیچ تکلیفی یافت نشد</h5>
                                        <p>این دانش‌آموز هنوز هیچ تکلیفی دریافت نکرده است.</p>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="text-center py-5">
                    <i class="bi bi-person display-1 text-muted"></i>
                    <h5 class="text-muted mt-3">لطفاً یک دانش‌آموز انتخاب کنید</h5>
                    <p class="text-muted">برای مشاهده پیشرفت تکالیف، ابتدا یک دانش‌آموز انتخاب نمایید.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- مودال نمایش پیشرفت -->
<div class="modal fade" id="progressModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">تاریخچه پیشرفت تکلیف</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="progressModalBody">
                <!-- محتوای پیشرفت اینجا لود می‌شود -->
            </div>
        </div>
    </div>
</div>

<script>
function showHomeworkProgress(homeworkId) {
    fetch(`get_homework_progress.php?homework_id=${homeworkId}`)
        .then(response => response.text())
        .then(data => {
            document.getElementById('progressModalBody').innerHTML = data;
            new bootstrap.Modal(document.getElementById('progressModal')).show();
        })
        .catch(error => {
            document.getElementById('progressModalBody').innerHTML = '<div class="alert alert-danger">خطا در بارگذاری اطلاعات</div>';
            new bootstrap.Modal(document.getElementById('progressModal')).show();
        });
}
</script>
<?php ob_end_flush(); ?>