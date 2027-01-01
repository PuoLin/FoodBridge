<?php
// Included by the food form on POST. Keep submitted values for validation errors.
if (!isset($saved, $errors)) {
    exit;
}
check_food_token();
foreach (['food_name','category','quantity','unit','expiry_date','hub_id','pickup_notes'] as $key) {
    $food[$key] = food_input($_POST, $key);
}
if ($food['food_name'] === '' || mb_strlen($food['food_name']) > 150) {
    $errors[] = 'Enter a food name of up to 150 characters.';
}
if (!in_array($food['category'], $categories, true)) {
    $errors[] = 'Choose a category.';
}
if (!food_id($food['quantity'])) {
    $errors[] = 'Quantity must be a positive whole number up to 4294967295.';
}
if ($food['unit'] === '' || mb_strlen($food['unit']) > 30) {
    $errors[] = 'Enter a unit of up to 30 characters.';
}
$date = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $food['expiry_date'])
    ? DateTime::createFromFormat('!Y-m-d', $food['expiry_date']) : false;
if (!$date || $date->format('Y-m-d') !== $food['expiry_date'] ||
    ($food['expiry_date'] < $today && $food['expiry_date'] !== $saved['expiry_date'])) {
    $errors[] = 'Select a valid expiry date today or later.';
}
if (strlen($food['pickup_notes']) > 65535) {
    $errors[] = 'Pickup notes are too long. Please shorten them.';
}
$hubId = $food['hub_id'] === '' ? null : food_id($food['hub_id']);
if ($hubId === false) {
    $errors[] = 'Invalid hub.';
}

// Only accept USDA results previously returned by our authenticated proxy.
$match = food_input($_POST, 'match');
if ($match === 'keep' && (!$saved['usda_fdc_id'] || $food['food_name'] !== $saved['food_name'])) {
    $errors[] = 'The food name changed. Choose a new USDA match or clear nutrition.';
} elseif ($match === '') {
    foreach (['usda_fdc_id','calories_kcal','protein_g','carbs_g','fat_g'] as $key) {
        $food[$key] = null;
    }
} elseif ($match !== 'keep') {
    $result = $_SESSION['food_matches'][$match] ?? null;
    if (!$result || $result['expires'] < time()) {
        $errors[] = 'USDA selection expired. Search again or continue without nutrition.';
        $match = '';
    } else {
        $food = array_replace($food, $result['values']);
    }
}
if ($errors) {
    return;
}

try {
    mysqli_begin_transaction($conn);
    if ($id) {
        $current = lock_food($conn, $id);
        if (!$current || $current['updated_at'] !== food_input($_POST, 'version')) {
            $errors[] = 'This listing changed. Reload before editing.';
        } else {
            $changed = (int)$food['quantity'] !== (int)$current['quantity']
                || $food['unit'] !== $current['unit'] || $food['expiry_date'] !== $current['expiry_date']
                || $hubId !== ($current['hub_id'] === null ? null : (int)$current['hub_id']);
            if ($changed && (in_array($current['status'], ['Reserved','Claimed'], true)
                || food_has_claims($conn, $id, true))) {
                $errors[] = 'Existing claims protect the quantity, unit, expiry date and pickup hub.';
            }
        }
    }
    if ($hubId !== null) {
        $stmt = mysqli_prepare($conn, 'SELECT status FROM hubs WHERE hub_id=? FOR UPDATE');
        mysqli_stmt_bind_param($stmt, 'i', $hubId);
        mysqli_stmt_execute($stmt);
        $hub = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if (!$hub || ($hub['status'] !== 'Open' && $hubId !== (int)$saved['hub_id'])) {
            $errors[] = 'Select an open hub or community pickup.';
        }
    }
    if ($errors) {
        mysqli_rollback($conn);
        return;
    }

    if ($id) {
        // Donor and status are deliberately excluded from admin edits.
        $sql = 'UPDATE foods SET food_name=?, category=?, quantity=?, unit=?, expiry_date=?,
            hub_id=?, pickup_notes=?, usda_fdc_id=?, calories_kcal=?, protein_g=?, carbs_g=?, fat_g=?
            WHERE food_id=?';
        $recordId = $id;
    } else {
        $sql = 'INSERT INTO foods (food_name, category, quantity, unit, expiry_date,
            hub_id, pickup_notes, usda_fdc_id, calories_kcal, protein_g, carbs_g, fat_g, donor_id)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)';
        $recordId = current_user_id();
    }
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'ssississddddi',
        $food['food_name'], $food['category'], $food['quantity'], $food['unit'],
        $food['expiry_date'], $hubId, $food['pickup_notes'], $food['usda_fdc_id'],
        $food['calories_kcal'], $food['protein_g'], $food['carbs_g'], $food['fat_g'], $recordId);
    mysqli_stmt_execute($stmt);
    $savedId = $id ?: mysqli_insert_id($conn);
    mysqli_commit($conn);
    food_redirect('success', $id ? 'Food updated.' : 'Thank you for sharing food with your community!',
        'detail.php?id=' . $savedId);
} catch (mysqli_sql_exception $error) {
    mysqli_rollback($conn);
    $errors[] = 'Could not save this listing. Please check the fields and try again.';
}
