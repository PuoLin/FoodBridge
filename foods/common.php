<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/auth_check.php';

$activeNav = 'foods';
$categories = ['Fresh Produce', 'Cooked Meals', 'Dry Goods', 'Bakery', 'Beverages', 'Other'];
$today = date('Y-m-d'); // Same date rule as claims/request.php
$_SESSION['food_token'] ??= bin2hex(random_bytes(32));

function food_input($source, $key)
{
    return is_string($source[$key] ?? null) ? trim($source[$key]) : '';
}

function food_id($value)
{
    return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 4294967295]]);
}

function food_redirect($type, $message, $page = 'index.php')
{
    set_flash($type, $message);
    header('Location: ' . base_url('foods/' . $page));
    exit;
}

function check_food_token()
{
    if (!hash_equals($_SESSION['food_token'], food_input($_POST, 'token'))) {
        food_redirect('danger', 'Form expired. Please open the form again.');
    }
}

// Lock the parent before checking claims. InnoDB also checks this row on claim inserts.
function lock_food($conn, $id)
{
    $stmt = mysqli_prepare($conn, 'SELECT * FROM foods WHERE food_id = ? FOR UPDATE');
    mysqli_stmt_execute($stmt, [$id]);
    return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}

function food_has_claims($conn, $id, $activeOnly = false)
{
    $sql = 'SELECT claim_id FROM claims WHERE food_id = ?';
    if ($activeOnly) {
        $sql .= " AND status IN ('Pending','Approved')";
    }
    $stmt = mysqli_prepare($conn, $sql . ' LIMIT 1 FOR UPDATE');
    mysqli_stmt_execute($stmt, [$id]);
    return mysqli_num_rows(mysqli_stmt_get_result($stmt)) > 0;
}
