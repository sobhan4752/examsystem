<?php
// File: student_download_content.php
session_start();
require 'db_connect.php';

$student_id = $_SESSION['student_id'];
$conn = get_db_connection();

// دریافت تاریخ و زمان فعلی به شمسی
$now = time();
$g_date = explode('-', date('Y-m-d', $now));
$j_date_current = gregorian_to_jalali($g_date[0], $g_date[1], $g_date[2]);
$current_jalali = sprintf('%04d/%02d/%02d %s', 
    $j_date_current[0], $j_date_current[1], $j_date_current[2], 
    date('H:i:s', $now));

// دریافت فایل‌های قابل دانلود
$exam_files = $conn->query("
    SELECT ef.*, e.name as exam_name, e.jalali_date as exam_date
    FROM exam_files ef
    JOIN exams e ON ef.exam_id = e.id
    WHERE ef.is_active = 1 
    AND (ef.download_schedule IS NULL OR ef.download_schedule <= NOW())
    ORDER BY ef.download_schedule DESC, ef.created_at DESC
");

// دریافت فایل‌های زمان‌بندی شده
$future_files = $conn->query("
    SELECT ef.*, e.name as exam_name, e.jalali_date as exam_date,
           ef.download_schedule
    FROM exam_files ef
    JOIN exams e ON ef.exam_id = e.id
    WHERE ef.is_active = 1 
    AND ef.download_schedule > NOW()
    ORDER BY ef.download_schedule ASC
");

$conn->close();
?>

<!-- نمایش زمان فعلی -->
<div class="card mb-4">
    <div class="card-body current-time-box">
        <div class="row">
            <div class="col-md-6">
                <i class="bi bi-clock"></i>
                <strong>تاریخ و زمان فعلی (شمسی):</strong><br>
                <span id="current-time" class="h4"><?php echo $current_jalali; ?></span>
            </div>
            <div class="col-md-6">
                <i class="bi bi-calendar-event"></i>
                <strong>زمان سرور:</strong><br>
                <span class="h4"><?php echo date('Y/m/d H:i:s'); ?></span>
            </div>
        </div>
    </div>
</div>

<!-- فایل‌های قابل دانلود -->
<div class="card mb-4">
    <div class="card-header bg-success text-white">
        <h5 class="mb-0"><i class="bi bi-check-circle"></i> فایل‌های آماده دانلود</h5>
    </div>
    <div class="card-body">
        <?php if ($exam_files->num_rows > 0): ?>
            <div class="row">
                <?php while ($file = $exam_files->fetch_assoc()): ?>
                    <div class="col-md-6 mb-3">
                        <div class="card file-card card-hover h-100">
                            <div class="card-body">
                                <div class="d-flex align-items-start">
                                    <div class="me-3">
                                        <i class="bi bi-file-earmark-pdf file-icon"></i>
                                    </div>
                                    <div class="flex-grow-1">
                                        <h6 class="card-title"><?php echo htmlspecialchars($file['exam_name']); ?></h6>
                                        <p class="card-text small text-muted mb-1">
                                            <i class="bi bi-calendar"></i>
                                            تاریخ آزمون: <?php echo $file['exam_date']; ?>
                                        </p>
                                        <p class="card-text small text-muted mb-1">
                                            <i class="bi bi-file-earmark"></i>
                                            <?php echo htmlspecialchars($file['original_name']); ?>
                                            (<?php echo format_file_size($file['file_size']); ?>)
                                        </p>
                                        <p class="card-text small">
                                            <i class="bi bi-download"></i>
                                            تعداد دانلود: <span class="badge bg-info"><?php echo $file['download_count']; ?></span>
                                        </p>
                                        <a href="student_download_exam.php?download_file=<?php echo $file['id']; ?>" 
                                           class="btn btn-success btn-sm mt-2">
                                            <i class="bi bi-download"></i> دانلود فایل
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endwhile; ?>
            </div>
        <?php else: ?>
            <div class="alert alert-info text-center py-4">
                <i class="bi bi-info-circle display-4"></i>
                <h5>هیچ فایلی برای دانلود موجود نیست</h5>
                <p>در حال حاضر فایل آزمونی برای دانلود وجود ندارد.</p>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- فایل‌های زمان‌بندی شده -->
<?php if ($future_files->num_rows > 0): ?>
<div class="card mb-4">
    <div class="card-header bg-warning text-dark">
        <h5 class="mb-0"><i class="bi bi-clock-history"></i> فایل‌های زمان‌بندی شده</h5>
    </div>
    <div class="card-body">
        <div class="alert alert-warning">
            <i class="bi bi-info-circle"></i>
            فایل‌های زیر در تاریخ و زمان مشخص شده قابل دانلود خواهند شد.
        </div>
        
        <div class="row">
            <?php while ($file = $future_files->fetch_assoc()): 
                $schedule_timestamp = strtotime($file['download_schedule']);
                $remaining = $schedule_timestamp - time();
                
                // تبدیل تاریخ به شمسی برای نمایش
                $g_date = explode('-', date('Y-m-d', $schedule_timestamp));
                $j_date = gregorian_to_jalali($g_date[0], $g_date[1], $g_date[2]);
                $schedule_jalali = sprintf('%04d/%02d/%02d %s', 
                    $j_date[0], $j_date[1], $j_date[2], 
                    date('H:i:s', $schedule_timestamp));
            ?>
                <div class="col-md-6 mb-3">
                    <div class="card border-warning card-hover h-100">
                        <div class="card-body">
                            <h6 class="card-title">
                                <i class="bi bi-file-earmark-pdf text-warning"></i>
                                <?php echo htmlspecialchars($file['exam_name']); ?>
                            </h6>
                            <p class="card-text small text-muted mb-2">
                                <i class="bi bi-calendar-event"></i>
                                فعال‌سازی در: <?php echo $schedule_jalali; ?>
                            </p>
                            
                            <!-- تایمر معکوس -->
                            <div class="countdown-box mb-3" id="timer-<?php echo $file['id']; ?>">
                                <div class="countdown-item">
                                    <div class="countdown-value days">00</div>
                                    <div class="countdown-label">روز</div>
                                </div>
                                <div class="countdown-item">
                                    <div class="countdown-value hours">00</div>
                                    <div class="countdown-label">ساعت</div>
                                </div>
                                <div class="countdown-item">
                                    <div class="countdown-value minutes">00</div>
                                    <div class="countdown-label">دقیقه</div>
                                </div>
                                <div class="countdown-item">
                                    <div class="countdown-value seconds">00</div>
                                    <div class="countdown-label">ثانیه</div>
                                </div>
                            </div>
                            
                            <button class="btn btn-outline-warning btn-sm w-100" disabled>
                                <i class="bi bi-clock"></i> در انتظار زمان‌بندی
                            </button>
                        </div>
                    </div>
                </div>
            <?php endwhile; ?>
        </div>
    </div>
</div>

<script>
// تایمرهای معکوس
function updateCountdownTimers() {
    <?php 
    $future_files->data_seek(0);
    while ($file = $future_files->fetch_assoc()): 
        $end_time = strtotime($file['download_schedule']) * 1000;
    ?>
        var timerElement = document.getElementById('timer-<?php echo $file['id']; ?>');
        if (!timerElement) return;
        
        var endTime = <?php echo $end_time; ?>;
        var now = new Date().getTime();
        var distance = endTime - now;
        
        if (distance < 0) {
            timerElement.innerHTML = '<div class="text-success">آماده دانلود</div>';
            location.reload(); // رفرش صفحه
            return;
        }
        
        var days = Math.floor(distance / (1000 * 60 * 60 * 24));
        var hours = Math.floor((distance % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
        var minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
        var seconds = Math.floor((distance % (1000 * 60)) / 1000);
        
        timerElement.querySelector('.days').textContent = days.toString().padStart(2, '0');
        timerElement.querySelector('.hours').textContent = hours.toString().padStart(2, '0');
        timerElement.querySelector('.minutes').textContent = minutes.toString().padStart(2, '0');
        timerElement.querySelector('.seconds').textContent = seconds.toString().padStart(2, '0');
    <?php endwhile; ?>
}

setInterval(updateCountdownTimers, 1000);
updateCountdownTimers();
</script>
<?php endif; ?>

<script>
// به روز رسانی زمان فعلی
function updateCurrentTime() {
    var now = new Date();
    var persianDate = new persianDate(now);
    var formattedDate = persianDate.format('YYYY/MM/DD HH:mm:ss');
    document.getElementById('current-time').textContent = formattedDate;
}

setInterval(updateCurrentTime, 1000);
</script>