<?php
// File: logout.php
session_start();
require 'db_connect.php';
log_activity(isset($_SESSION['admin_id']) ? $_SESSION['admin_id'] : (isset($_SESSION['student_id']) ? $_SESSION['student_id'] : NULL), "Logout");
session_destroy();
header("Location: index.php");
exit;
?>