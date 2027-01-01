<?php
// Load local database and API configuration
$configPath = __DIR__ . '/config.php';
if (!file_exists($configPath)) {
    die('Missing config.php. Copy config.example.php to config.php and fill in your database settings.');
}
require_once $configPath;

// Start session for login and flash alerts
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Connect to MySQL
$conn = mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME) or die('Database connection failed: ' . mysqli_connect_error());

mysqli_set_charset($conn, 'utf8mb4');
date_default_timezone_set('Asia/Kuala_Lumpur');
mysqli_query($conn, "SET SESSION time_zone = '+08:00'");

// Build full URL using BASE_URL 
function base_url($path = '')
{
    $base = rtrim(BASE_URL, '/');
    $cleanPath = ltrim($path, '/');
    if ($cleanPath === '') {
        return $base !== '' ? $base : '/';
    }
    return $base . '/' . $cleanPath;
}

// Escape output to prevent XSS
function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function status_badge_class($status)
{
    switch ($status) {
        case 'Available':
        case 'Open':
        case 'Approved':
            return 'badge-available';
        case 'Pending':
        case 'Reserved':
            return 'badge-pending';
        case 'Full':
        case 'Closed':
            return 'badge-full';
        case 'Cancelled':
        case 'Rejected':
        case 'Expired':
            return 'badge-cancel';
        case 'Claimed':
        case 'Completed':
        default:
            return 'badge-claimed';
    }
}
