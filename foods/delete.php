<?php
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Deletion requires a POST request.');
}
require_once __DIR__ . '/common.php';
require_admin();
check_food_token();
$id = food_id(food_input($_POST, 'id'));
if (!$id) {
    food_redirect('danger', 'Invalid food ID.');
}

try {
    mysqli_begin_transaction($conn);
    // Keep the parent locked until commit so a new claim cannot slip past the check.
    if (!lock_food($conn, $id)) {
        mysqli_rollback($conn);
        food_redirect('warning', 'Food listing no longer exists.');
    }
    if (food_has_claims($conn, $id)) {
        mysqli_rollback($conn);
        food_redirect('warning', 'Cannot delete a listing with claim history.', 'edit.php?id=' . $id);
    }
    $stmt = mysqli_prepare($conn, 'DELETE FROM foods WHERE food_id=?');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    mysqli_commit($conn);
    food_redirect('success', 'Food listing deleted.');
} catch (mysqli_sql_exception $error) {
    mysqli_rollback($conn);
    food_redirect('danger', 'Could not delete the listing. Please try again.');
}
