<?php
// File: update_access.php - New file for AJAX updates
session_start();
require 'db_connect.php';

if (!isset($_SESSION['admin_id'])) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

if (!validate_csrf_token($_POST['csrf_token'])) {
    echo json_encode(['success' => false, 'error' => 'Invalid CSRF token']);
    exit;
}

$user_id = intval($_POST['user_id']);
$page = filter_input(INPUT_POST, 'page', FILTER_SANITIZE_STRING);
$allowed = intval($_POST['allowed']);

$conn = get_db_connection();
$stmt = $conn->prepare("INSERT INTO access_controls (user_id, page, allowed) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE allowed = ?");
$stmt->bind_param("isii", $user_id, $page, $allowed, $allowed);
if ($stmt->execute()) {
    log_activity($_SESSION['admin_id'], "Updated access via AJAX", "User: $user_id, Page: $page, Allowed: $allowed");
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'error' => $stmt->error]);
}
$stmt->close();
$conn->close();
?>