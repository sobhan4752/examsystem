<?php
// File: captcha_ajax.php
session_start();

header('Content-Type: application/json');

if (isset($_GET['action']) && $_GET['action'] == 'refresh') {
    $num1 = rand(1, 9);
    $num2 = rand(1, 9);
    $_SESSION['captcha'] = $num1 + $num2;
    $_SESSION['captcha_display'] = "$num1 + $num2";
    
    echo json_encode([
        'success' => true,
        'captcha_display' => $_SESSION['captcha_display']
    ]);
} else {
    echo json_encode(['success' => false]);
}
?>