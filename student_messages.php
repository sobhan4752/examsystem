<?php
// File: student_messages.php
ob_start();
session_start();
require 'db_connect.php';

if (!isset($_SESSION['student_id'])) {
    header("Location: student_login.php");
    exit;
}

$student_id = $_SESSION['student_id'];
$success_message = '';
$error_message = '';

// ارسال پیام جدید
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['send_message'])) {
    $subject = filter_input(INPUT_POST, 'subject', FILTER_SANITIZE_STRING);
    $message = filter_input(INPUT_POST, 'message', FILTER_SANITIZE_STRING);
    
    if (empty($subject) || empty($message)) {
        $error_message = 'لطفاً موضوع و متن پیام را وارد کنید.';
    } else {
        // پیدا کردن ادمین (اولین ادمین موجود)
        $conn = get_db_connection();
        $stmt = $conn->prepare("SELECT id FROM users WHERE role = 'admin' LIMIT 1");
        $stmt->execute();
        $result = $stmt->get_result();
        $admin = $result->fetch_assoc();
        $stmt->close();
        $conn->close();
        
        if ($admin) {
            $admin_id = $admin['id'];
            if (send_message($student_id, $admin_id, $subject, $message)) {
                log_activity($student_id, "Sent message to admin", "Subject: $subject");
                $success_message = 'پیام شما با موفقیت ارسال شد.';
            } else {
                $error_message = 'خطا در ارسال پیام. لطفاً مجدداً تلاش کنید.';
            }
        } else {
            $error_message = 'هیچ ادمینی در سیستم وجود ندارد.';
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

// دریافت پیام‌های دانش‌آموز
$messages = get_user_messages($student_id);
$unread_count = count_unread_messages($student_id);
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>سیستم پیام‌رسانی</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700&display=swap" rel="stylesheet">
    <link href="style.css" rel="stylesheet">
    <style>
        .message-card {
            border: 1px solid #dee2e6;
            border-radius: 10px;
            margin-bottom: 15px;
            transition: all 0.3s ease;
        }
        .message-card.unread {
            background-color: #f8f9fa;
            border-left: 4px solid #007bff;
        }
        .message-card:hover {
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            transform: translateY(-2px);
        }
        .message-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px;
            border-radius: 10px 10px 0 0;
        }
        .badge-unread {
            background-color: #dc3545;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="card p-4">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2 class="text-primary">📨 سیستم پیام‌رسانی</h2>
                <?php if ($unread_count > 0): ?>
                    <span class="badge badge-unread bg-danger fs-6">
                        <?php echo $unread_count; ?> پیام خوانده نشده
                    </span>
                <?php endif; ?>
            </div>

            <!-- نمایش پیام‌های موفقیت/خطا -->
            <?php if ($success_message): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <?php echo $success_message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($error_message): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <?php echo $error_message; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="row">
                <!-- بخش ارسال پیام -->
                <div class="col-md-4 mb-4">
                    <div class="card">
                        <div class="card-header bg-success text-white">
                            <h5 class="mb-0">✉️ ارسال پیام جدید</h5>
                        </div>
                        <div class="card-body">
                            <form method="post">
                                <div class="mb-3">
                                    <label for="subject" class="form-label">موضوع پیام</label>
                                    <input type="text" name="subject" id="subject" class="form-control" required 
                                           placeholder="موضوع پیام خود را وارد کنید">
                                </div>
                                <div class="mb-3">
                                    <label for="message" class="form-label">متن پیام</label>
                                    <textarea name="message" id="message" class="form-control" rows="5" required 
                                              placeholder="متن پیام خود را اینجا بنویسید..."></textarea>
                                </div>
                                <button type="submit" name="send_message" class="btn btn-primary w-100">
                                    📤 ارسال پیام
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- بخش لیست پیام‌ها -->
                <div class="col-md-8">
                    <div class="card">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0">📋 تاریخچه پیام‌ها</h5>
                        </div>
                        <div class="card-body">
                            <?php if (empty($messages)): ?>
                                <div class="alert alert-info text-center">
                                    <h6>📭 هیچ پیامی یافت نشد</h6>
                                    <p class="mb-0">هنوز پیامی ارسال یا دریافت نکرده‌اید.</p>
                                </div>
                            <?php else: ?>
                                <div class="messages-list">
                                    <?php foreach ($messages as $message): 
                                        $is_sent = $message['sender_id'] == $student_id;
                                        $is_unread = !$message['is_read'] && !$is_sent;
                                    ?>
                                        <div class="message-card <?php echo $is_unread ? 'unread' : ''; ?>">
                                            <div class="message-header">
                                                <div class="d-flex justify-content-between align-items-center">
                                                    <h6 class="mb-0">
                                                        <?php if ($is_sent): ?>
                                                            📤 به: <?php echo htmlspecialchars($message['receiver_name']); ?>
                                                        <?php else: ?>
                                                            📥 از: <?php echo htmlspecialchars($message['sender_name']); ?>
                                                        <?php endif; ?>
                                                    </h6>
                                                    <small><?php echo $message['created_at']; ?></small>
                                                </div>
                                            </div>
                                            <div class="card-body">
                                                <h6 class="card-title text-dark"><?php echo htmlspecialchars($message['subject']); ?></h6>
                                                <p class="card-text"><?php echo nl2br(htmlspecialchars($message['message'])); ?></p>
                                                
                                                <?php if ($is_unread): ?>
                                                    <div class="d-flex justify-content-between align-items-center">
                                                        <span class="badge bg-warning">جدید</span>
                                                        <a href="?mark_read=<?php echo $message['id']; ?>" 
                                                           class="btn btn-sm btn-outline-success">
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

            <div class="mt-4 text-center">
                <a href="student_login.php" class="btn btn-secondary">← بازگشت به پنل دانش‌آموز</a>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // اتورایز textarea
        document.addEventListener('DOMContentLoaded', function() {
            const textarea = document.getElementById('message');
            textarea.addEventListener('input', function() {
                this.style.height = 'auto';
                this.style.height = (this.scrollHeight) + 'px';
            });

            // اسکرول به پیام‌های جدید
            const unreadMessages = document.querySelectorAll('.message-card.unread');
            if (unreadMessages.length > 0) {
                unreadMessages[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        });
    </script>
</body>
</html>
<?php ob_end_flush(); ?>