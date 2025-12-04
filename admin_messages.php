<?php
// File: admin_messages.php
ob_start();
//session_start();
require 'db_connect.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit;
}

$admin_id = $_SESSION['admin_id'];
$success_message = '';
$error_message = '';

// ارسال پیام جدید
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['send_message'])) {
    $student_id = intval($_POST['student_id']);
    $subject = filter_input(INPUT_POST, 'subject', FILTER_SANITIZE_STRING);
    $message = filter_input(INPUT_POST, 'message', FILTER_SANITIZE_STRING);
    
    if (empty($student_id) || empty($subject) || empty($message)) {
        $error_message = 'لطفاً تمام فیلدها را پر کنید.';
    } else {
        if (send_message($admin_id, $student_id, $subject, $message)) {
            log_activity($admin_id, "Sent message to student", "Student ID: $student_id, Subject: $subject");
            $success_message = 'پیام شما با موفقیت ارسال شد.';
        } else {
            $error_message = 'خطا در ارسال پیام. لطفاً مجدداً تلاش کنید.';
        }
    }
}

// علامت‌گذاری پیام به عنوان خوانده شده
if (isset($_GET['mark_read'])) {
    $message_id = intval($_GET['mark_read']);
    if (mark_message_as_read($message_id)) {
        $success_message = 'پیام به عنوان خوانده شده علامت‌گذاری شد.';
    }
}

// دریافت پیام‌های ادمین
$messages = get_user_messages($admin_id);
$unread_count = count_unread_messages($admin_id);

// دریافت لیست دانش‌آموزان
$conn = get_db_connection();
$students = $conn->query("SELECT id, name, code FROM users WHERE role = 'student' ORDER BY name");
$conn->close();
?>

<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <!-- هدر صفحه -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h4 class="text-primary mb-1">
                        <i class="bi bi-chat-dots"></i>
                        سیستم پیام‌رسانی
                    </h4>
                    <p class="text-muted mb-0">ارتباط با دانش‌آموزان و مدیریت مکالمات</p>
                </div>
                <?php if ($unread_count > 0): ?>
                    <div class="badge bg-danger fs-6 p-2">
                        <i class="bi bi-envelope"></i>
                        <?php echo $unread_count; ?> پیام خوانده نشده
                    </div>
                <?php endif; ?>
            </div>

            <!-- نمایش پیام‌های موفقیت/خطا -->
            <?php if ($success_message): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <i class="bi bi-check-circle-fill"></i>
                    <?php echo $success_message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($error_message): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    <?php echo $error_message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="row">
                <!-- بخش ارسال پیام -->
                <div class="col-lg-4 mb-4">
                    <div class="card card-hover">
                        <div class="card-header bg-success text-white">
                            <h5 class="mb-0">
                                <i class="bi bi-send"></i>
                                ارسال پیام جدید
                            </h5>
                        </div>
                        <div class="card-body">
                            <form method="post">
                                <div class="mb-3">
                                    <label for="student_id" class="form-label">دانش‌آموز مقصد</label>
                                    <select name="student_id" id="student_id" class="form-select" required>
                                        <option value="">-- انتخاب دانش‌آموز --</option>
                                        <?php while ($student = $students->fetch_assoc()): ?>
                                            <option value="<?php echo $student['id']; ?>">
                                                <?php echo htmlspecialchars($student['name'] . ' (' . $student['code'] . ')'); ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="subject" class="form-label">موضوع پیام</label>
                                    <input type="text" name="subject" id="subject" class="form-control" required 
                                           placeholder="موضوع پیام را وارد کنید">
                                </div>
                                
                                <div class="mb-3">
                                    <label for="message" class="form-label">متن پیام</label>
                                    <textarea name="message" id="message" class="form-control" rows="6" required 
                                              placeholder="متن پیام خود را اینجا بنویسید..."></textarea>
                                    <div class="form-text">
                                        <i class="bi bi-info-circle"></i>
                                        پیام شما برای دانش‌آموز انتخاب شده ارسال خواهد شد.
                                    </div>
                                </div>
                                
                                <button type="submit" name="send_message" class="btn btn-success w-100 py-2">
                                    <i class="bi bi-send-check"></i>
                                    ارسال پیام
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- آمار سریع -->
                    <div class="card mt-4">
                        <div class="card-header bg-info text-white">
                            <h6 class="mb-0">
                                <i class="bi bi-graph-up"></i>
                                آمار پیام‌ها
                            </h6>
                        </div>
                        <div class="card-body">
                            <div class="list-group list-group-flush">
                                <div class="list-group-item d-flex justify-content-between align-items-center">
                                    <span>کل پیام‌ها</span>
                                    <span class="badge bg-primary rounded-pill"><?php echo count($messages); ?></span>
                                </div>
                                <div class="list-group-item d-flex justify-content-between align-items-center">
                                    <span>پیام‌های خوانده نشده</span>
                                    <span class="badge bg-danger rounded-pill"><?php echo $unread_count; ?></span>
                                </div>
                                <div class="list-group-item d-flex justify-content-between align-items-center">
                                    <span>پیام‌های ارسالی</span>
                                    <span class="badge bg-success rounded-pill">
                                        <?php 
                                        $sent_count = array_filter($messages, function($msg) use ($admin_id) {
                                            return $msg['sender_id'] == $admin_id;
                                        });
                                        echo count($sent_count);
                                        ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- بخش لیست پیام‌ها -->
                <div class="col-lg-8">
                    <div class="card">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0">
                                <i class="bi bi-chat-left-text"></i>
                                تاریخچه پیام‌ها
                            </h5>
                        </div>
                        <div class="card-body">
                            <?php if (empty($messages)): ?>
                                <div class="text-center py-5">
                                    <i class="bi bi-chat-square-text display-1 text-muted"></i>
                                    <h5 class="text-muted mt-3">هیچ پیامی یافت نشد</h5>
                                    <p class="text-muted">هنوز پیامی ارسال یا دریافت نکرده‌اید.</p>
                                </div>
                            <?php else: ?>
                                <div class="messages-list">
                                    <?php foreach ($messages as $message): 
                                        $is_sent = $message['sender_id'] == $admin_id;
                                        $is_unread = !$message['is_read'] && !$is_sent;
                                    ?>
                                        <div class="message-card <?php echo $is_unread ? 'unread' : ''; ?>">
                                            <div class="message-header">
                                                <div class="d-flex justify-content-between align-items-center">
                                                    <div>
                                                        <h6 class="mb-1">
                                                            <?php if ($is_sent): ?>
                                                                <i class="bi bi-send-check text-warning"></i>
                                                                ارسال به: <?php echo htmlspecialchars($message['receiver_name']); ?>
                                                            <?php else: ?>
                                                                <i class="bi bi-envelope text-info"></i>
                                                                دریافت از: <?php echo htmlspecialchars($message['sender_name']); ?>
                                                            <?php endif; ?>
                                                        </h6>
                                                        <small class="opacity-75">
                                                            <i class="bi bi-clock"></i>
                                                            <?php echo date('Y/m/d H:i', strtotime($message['created_at'])); ?>
                                                        </small>
                                                    </div>
                                                    <?php if ($is_unread): ?>
                                                        <span class="badge bg-warning">
                                                            <i class="bi bi-star"></i>
                                                            جدید
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <div class="card-body">
                                                <h6 class="card-title text-dark mb-3">
                                                    <i class="bi bi-chat-square-quote text-primary"></i>
                                                    <?php echo htmlspecialchars($message['subject']); ?>
                                                </h6>
                                                <p class="card-text text-secondary lh-lg">
                                                    <?php echo nl2br(htmlspecialchars($message['message'])); ?>
                                                </p>
                                                
                                                <?php if ($is_unread): ?>
                                                    <div class="d-flex justify-content-between align-items-center mt-3 pt-3 border-top">
                                                        <span class="badge bg-info">
                                                            <i class="bi bi-eye-slash"></i>
                                                            خوانده نشده
                                                        </span>
                                                        <a href="?tab=messages&mark_read=<?php echo $message['id']; ?>" 
                                                           class="btn btn-success btn-sm">
                                                            <i class="bi bi-check-lg"></i>
                                                            علامت‌گذاری به عنوان خوانده شده
                                                        </a>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    // اتورایز textarea
    document.addEventListener('DOMContentLoaded', function() {
        const textarea = document.getElementById('message');
        if (textarea) {
            textarea.addEventListener('input', function() {
                this.style.height = 'auto';
                this.style.height = (this.scrollHeight) + 'px';
            });
        }

        // اسکرول به پیام‌های جدید
        const unreadMessages = document.querySelectorAll('.message-card.unread');
        if (unreadMessages.length > 0) {
            unreadMessages[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
        }

        // انیمیشن برای کارت‌های پیام
        const messageCards = document.querySelectorAll('.message-card');
        messageCards.forEach((card, index) => {
            card.style.animationDelay = `${index * 0.1}s`;
            card.classList.add('fade-in');
        });
    });
</script>