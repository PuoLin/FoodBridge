<?php
// Session login, role checking, and flash message helpers
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function is_logged_in()
{
    return !empty($_SESSION['user_id']);
}

function is_admin()
{
    return is_logged_in() && isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

function current_user_id()
{
    return is_logged_in() ? (int) $_SESSION['user_id'] : null;
}

function current_user_name()
{
    return isset($_SESSION['full_name']) ? $_SESSION['full_name'] : 'Guest';
}

function set_flash($type, $message)
{
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

function get_flash()
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function require_login()
{
    if (!is_logged_in()) {
        set_flash('warning', 'Please log in first to access that page.');
        header('Location: ' . base_url('login.php'));
        exit;
    }
}

function require_admin()
{
    require_login();
    if (!is_admin()) {
        set_flash('danger', 'Access denied. Admin permission is required.');
        header('Location: ' . base_url('index.php'));
        exit;
    }
}
