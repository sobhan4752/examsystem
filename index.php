<?php
// File: index.php
ob_start();
session_start();
require 'db_connect.php';
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>سیستم تصحیح آزمون دبیرستان فرهنگ جیرفت</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;700&display=swap" rel="stylesheet">
    <link href="style.css" rel="stylesheet">
    <style>
        .hero-section {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 4rem 0;
            border-radius: 0 0 30px 30px;
            margin-bottom: 3rem;
        }
        .feature-card {
            background: white;
            border-radius: 20px;
            padding: 2rem;
            text-align: center;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
            height: 100%;
            border: none;
        }
        .feature-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 20px 40px rgba(0,0,0,0.15);
        }
        .feature-icon {
            font-size: 3rem;
            margin-bottom: 1rem;
        }
    </style>
</head>
<body>
    <div class="hero-section">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-lg-8">
                    <h1 class="display-4 fw-bold mb-3 animate-fade-in">
                        سیستم تصحیح آزمون دبیرستان فرهنگ جیرفت
                    </h1>
                    <p class="lead mb-4 animate-slide-up">
                        سامانه جامع مدیریت آزمون‌ها، کارنامه‌های هوشمند و تحلیل پیشرفت تحصیلی
                    </p>
                </div>
                <div class="col-lg-4 text-center animate-slide-down">
                    <div class="school-logo">
                        <div style="font-size: 4rem;">🎓</div>
                        <h4>دبیرستان فرهنگ</h4>
                        <p class="mb-0">جیرفت</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="container">
        <div class="row mb-5">
            <div class="col-md-4 mb-4">
                <div class="feature-card animate-fade-in" style="animation-delay: 0.1s">
                    <div class="feature-icon">📊</div>
                    <h5>کارنامه‌های پیشرفته</h5>
                    <p>مشاهده کارنامه با محاسبه هوشمند تراز و رتبه بر اساس ضرایب دروس</p>
                </div>
            </div>
            <div class="col-md-4 mb-4">
                <div class="feature-card animate-fade-in" style="animation-delay: 0.2s">
                    <div class="feature-icon">⚡</div>
                    <h5>محاسبات دقیق</h5>
                    <p>محاسبه خودکار نمرات با در نظر گرفتن ضریب هر درس و تحلیل پیشرفت</p>
                </div>
            </div>
            <div class="col-md-4 mb-4">
                <div class="feature-card animate-fade-in" style="animation-delay: 0.3s">
                    <div class="feature-icon">🔒</div>
                    <h5>مدیریت آسان</h5>
                    <p>پنل مدیریت حرفه‌ای برای نظارت کامل بر روند آموزشی و نتایج</p>
                </div>
            </div>
        </div>

        <div class="card p-4 animate-slide-up">
            <div class="row">
                <div class="col-lg-8 mx-auto text-center">
                    <h3 class="mb-4">ورود به سامانه</h3>
                    <?php if (isset($_SESSION['student_id'])): ?>
                        <div class="alert alert-success mb-4">
                            <h5>خوش آمدید! شما وارد شده‌اید</h5>
                        </div>
                        <div class="d-grid gap-3">
                            <a href="report_card.php" class="btn btn-primary btn-custom btn-lg">📋 مشاهده کارنامه</a>
                            <a href="enter_scores.php" class="btn btn-success btn-custom btn-lg">📝 ورود نمرات</a>
                            <a href="logout.php" class="btn btn-danger btn-custom btn-lg">🚪 خروج</a>
                        </div>
                    <?php elseif (isset($_SESSION['admin_id'])): ?>
                        <div class="alert alert-info mb-4">
                            <h5>پنل مدیریت - خوش آمدید</h5>
                        </div>
                        <div class="d-grid gap-3">
                            <a href="admin_panel.php" class="btn btn-primary btn-custom btn-lg">⚙️ پنل مدیریت</a>
                            <a href="logout.php" class="btn btn-danger btn-custom btn-lg">🚪 خروج</a>
                        </div>
                    <?php else: ?>
                        <div class="d-grid gap-3 col-lg-8 mx-auto">
                            <a href="student_login.php" class="btn btn-primary btn-custom btn-lg">🎒 ورود دانش‌آموز</a>
                            <a href="admin_login.php" class="btn btn-success btn-custom btn-lg">⚙️ ورود مدیر</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- اطلاعات تماس -->
        <div class="card mt-4 p-4 text-center animate-fade-in">
            <h5 class="mb-3">📞 پشتیبانی</h5>
            <p class="mb-2">در صورت بروز مشکل با مدیریت آموزشگاه تماس بگیرید</p>
            <small class="text-muted">سامانه آزمون دبیرستان فرهنگ جیرفت</small>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // انیمیشن برای المان‌های صفحه اصلی
        document.addEventListener('DOMContentLoaded', function() {
            // انیمیشن برای کارت‌های ویژگی
            const featureCards = document.querySelectorAll('.feature-card');
            featureCards.forEach((card, index) => {
                card.style.animationDelay = `${0.1 + (index * 0.1)}s`;
            });

            // افکت hover برای دکمه‌ها
            const buttons = document.querySelectorAll('.btn-custom');
            buttons.forEach(btn => {
                btn.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-3px)';
                });
                btn.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0)';
                });
            });
        });
    </script>
</body>
</html>
<?php ob_end_flush(); ?>