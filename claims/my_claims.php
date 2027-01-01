<?php
// TanPuoLin - User claims dashboard (Read, Search/Filter, Update, API)
require_once '../db.php';
require_once '../includes/auth_check.php';

// check login
if (!is_logged_in()) {
    set_flash('warning', 'Please log in first to view your claims.');
    header('Location: ../login.php');
    exit;
}

$user_id = current_user_id();
$today = date('Y-m-d');
$errors = [];
$day_names = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

// find which weekdays a hub is open from its operating_hours text (0=Sun ... 6=Sat)
function get_open_days($hours)
{
    $all_days = [0, 1, 2, 3, 4, 5, 6];
    $text = strtolower(trim((string) $hours));
    if ($text === '') {
        return $all_days;
    }
    if (strpos($text, 'daily') !== false || strpos($text, 'every day') !== false || strpos($text, 'everyday') !== false) {
        return $all_days;
    }

    $text = str_replace(['–', '—', ' to '], ['-', '-', '-'], $text);
    $day_map = ['sun' => 0, 'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6];
    $days = [];

    if (strpos($text, 'weekday') !== false) {
        $days = [1, 2, 3, 4, 5];
    }
    if (strpos($text, 'weekend') !== false) {
        $days[] = 0;
        $days[] = 6;
    }

    // match day ranges like Mon-Sat or Tue-Sun
    if (preg_match_all('/\b(sun|mon|tue|wed|thu|fri|sat)[a-z]*\s*-\s*(sun|mon|tue|wed|thu|fri|sat)[a-z]*\b/', $text, $ranges, PREG_SET_ORDER)) {
        foreach ($ranges as $r) {
            $d = $day_map[$r[1]];
            $end = $day_map[$r[2]];
            while (true) {
                $days[] = $d;
                if ($d === $end) {
                    break;
                }
                $d = ($d + 1) % 7;
            }
            $text = str_replace($r[0], ' ', $text);
        }
    }

    // match single days like Mon, Wed, Fri
    if (preg_match_all('/\b(sun|mon|tue|wed|thu|fri|sat)(?:day|sday|nesday|rsday|urday)?\b/', $text, $singles)) {
        foreach ($singles[1] as $s) {
            $days[] = $day_map[$s];
        }
    }

    $days = array_values(array_unique($days));
    return empty($days) ? $all_days : $days;
}

// preserved values if edit validation fails
$edit_open_id = 0;
$edit_food_name = '';
$edit_max_qty = 1;
$edit_expiry = '';
$edit_qty = '';
$edit_date = '';
$edit_notes = '';
$edit_open_days = '0,1,2,3,4,5,6';
$edit_hours = '';

// handle user claim updates
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['post_action']) ? $_POST['post_action'] : '';
    $claim_id = isset($_POST['claim_id']) ? (int) $_POST['claim_id'] : 0;

    if ($action === 'edit_claim') {
        $edit_qty = isset($_POST['requested_qty']) ? trim($_POST['requested_qty']) : '';
        $edit_date = isset($_POST['pickup_date']) ? trim($_POST['pickup_date']) : '';
        $edit_notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';

        // fetch claim belonging to logged-in user
        $sql_chk = "SELECT c.claim_id, c.status, f.food_name, f.quantity, f.unit, f.expiry_date,
                           f.status AS food_status, h.operating_hours
                    FROM claims c
                    JOIN foods f ON c.food_id = f.food_id
                    LEFT JOIN hubs h ON f.hub_id = h.hub_id
                    WHERE c.claim_id = ? AND c.user_id = ?";
        $stmt_chk = mysqli_prepare($conn, $sql_chk);
        mysqli_stmt_bind_param($stmt_chk, 'ii', $claim_id, $user_id);
        mysqli_stmt_execute($stmt_chk);
        $res_chk = mysqli_stmt_get_result($stmt_chk);
        $row_chk = mysqli_fetch_assoc($res_chk);
        mysqli_stmt_close($stmt_chk);

        if (!$row_chk) {
            $errors[] = 'Claim record not found or you do not have permission to edit it.';
        } elseif ($row_chk['status'] !== 'Pending') {
            $errors[] = 'Only Pending claims can be edited.';
        } elseif ($row_chk['food_status'] !== 'Available' || (int) $row_chk['quantity'] <= 0) {
            $errors[] = 'This food listing is no longer available to edit. You may cancel this claim instead.';
        } elseif ($row_chk['expiry_date'] < $today) {
            $errors[] = 'This food item expired on ' . $row_chk['expiry_date'] . ' and can no longer be edited.';
        } else {
            $edit_open_id = $claim_id;
            $edit_food_name = $row_chk['food_name'];
            $edit_max_qty = (int) $row_chk['quantity'];
            $edit_expiry = $row_chk['expiry_date'];
            $edit_hours = $row_chk['operating_hours'] ?? '';
            $allowed_days = get_open_days($edit_hours);
            $edit_open_days = implode(',', $allowed_days);

            if ($edit_qty === '' || !ctype_digit($edit_qty)) {
                $errors[] = 'Requested quantity must be a whole number.';
            } else {
                $qty_num = (int) $edit_qty;
                if ($qty_num < 1 || $qty_num > $edit_max_qty) {
                    $errors[] = 'Requested quantity must be between 1 and ' . $edit_max_qty . ' ' . $row_chk['unit'] . '.';
                }
            }

            if ($edit_date === '') {
                $errors[] = 'Pickup date is required.';
            } else {
                $parts = explode('-', $edit_date);
                if (count($parts) !== 3 || !checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])) {
                    $errors[] = 'Please enter a valid pickup date.';
                } else {
                    if ($edit_date < $today) {
                        $errors[] = 'Pickup date cannot be in the past.';
                    }
                    if ($edit_date > $edit_expiry) {
                        $errors[] = 'Pickup date cannot be after the food expiry date (' . $edit_expiry . ').';
                    }
                    // check if hub is open on the chosen day
                    $picked_day = (int) date('w', strtotime($edit_date));
                    if (!in_array($picked_day, $allowed_days, true)) {
                        $errors[] = 'Pickup date cannot be on a ' . $day_names[$picked_day] . ' because this hub is closed (' . $edit_hours . ').';
                    }
                }
            }

            if (strlen($edit_notes) > 500) {
                $errors[] = 'Pickup notes must be 500 characters or fewer.';
            }

            if (empty($errors)) {
                $qty_num = (int) $edit_qty;
                $notes_val = $edit_notes !== '' ? $edit_notes : null;

                $sql_upd = "UPDATE claims
                            SET requested_qty = ?, pickup_date = ?, notes = ?
                            WHERE claim_id = ? AND user_id = ? AND status = 'Pending'";
                $stmt_upd = mysqli_prepare($conn, $sql_upd);
                mysqli_stmt_bind_param($stmt_upd, 'issii', $qty_num, $edit_date, $notes_val, $claim_id, $user_id);
                if (mysqli_stmt_execute($stmt_upd)) {
                    mysqli_stmt_close($stmt_upd);
                    set_flash('success', 'Claim #' . $claim_id . ' pickup details updated successfully.');
                    header('Location: my_claims.php');
                    exit;
                } else {
                    $errors[] = 'Could not update claim right now. Please try again.';
                    mysqli_stmt_close($stmt_upd);
                }
            }
        }
    } elseif ($action === 'cancel_claim') {
        $sql_chk = "SELECT c.claim_id, c.food_id, c.requested_qty, c.status,
                           f.quantity AS food_qty, f.expiry_date
                    FROM claims c
                    JOIN foods f ON c.food_id = f.food_id
                    WHERE c.claim_id = ? AND c.user_id = ?";
        $stmt_chk = mysqli_prepare($conn, $sql_chk);
        mysqli_stmt_bind_param($stmt_chk, 'ii', $claim_id, $user_id);
        mysqli_stmt_execute($stmt_chk);
        $res_chk = mysqli_stmt_get_result($stmt_chk);
        $row_chk = mysqli_fetch_assoc($res_chk);
        mysqli_stmt_close($stmt_chk);

        if (!$row_chk) {
            $errors[] = 'Claim record not found.';
        } elseif ($row_chk['status'] !== 'Pending' && $row_chk['status'] !== 'Approved') {
            $errors[] = 'Only Pending or Approved claims can be cancelled.';
        } else {
            $sql_can = "UPDATE claims SET status = 'Cancelled' WHERE claim_id = ? AND user_id = ?";
            $stmt_can = mysqli_prepare($conn, $sql_can);
            mysqli_stmt_bind_param($stmt_can, 'ii', $claim_id, $user_id);
            mysqli_stmt_execute($stmt_can);
            mysqli_stmt_close($stmt_can);

            // restore food stock and status if an Approved claim was cancelled
            if ($row_chk['status'] === 'Approved') {
                $fid = (int) $row_chk['food_id'];
                $new_qty = (int) $row_chk['food_qty'] + (int) $row_chk['requested_qty'];
                if ($row_chk['expiry_date'] < $today) {
                    $restored_status = 'Expired';
                } else {
                    $restored_status = 'Available';
                }

                $sql_food_rst = "UPDATE foods SET quantity = ?, status = ? WHERE food_id = ?";
                $stmt_rst = mysqli_prepare($conn, $sql_food_rst);
                mysqli_stmt_bind_param($stmt_rst, 'isi', $new_qty, $restored_status, $fid);
                mysqli_stmt_execute($stmt_rst);
                mysqli_stmt_close($stmt_rst);
            }

            set_flash('success', 'Claim #' . $claim_id . ' has been cancelled.');
            header('Location: my_claims.php');
            exit;
        }
    } elseif ($action === 'complete_claim') {
        $sql_chk = "SELECT c.claim_id, c.food_id, c.status, f.quantity AS food_qty, f.expiry_date
                    FROM claims c
                    JOIN foods f ON c.food_id = f.food_id
                    WHERE c.claim_id = ? AND c.user_id = ?";
        $stmt_chk = mysqli_prepare($conn, $sql_chk);
        mysqli_stmt_bind_param($stmt_chk, 'ii', $claim_id, $user_id);
        mysqli_stmt_execute($stmt_chk);
        $res_chk = mysqli_stmt_get_result($stmt_chk);
        $row_chk = mysqli_fetch_assoc($res_chk);
        mysqli_stmt_close($stmt_chk);

        if (!$row_chk) {
            $errors[] = 'Claim record not found.';
        } elseif ($row_chk['status'] !== 'Approved') {
            $errors[] = 'Only Approved claims can be marked as Completed.';
        } else {
            $sql_done = "UPDATE claims SET status = 'Completed' WHERE claim_id = ? AND user_id = ? AND status = 'Approved'";
            $stmt_done = mysqli_prepare($conn, $sql_done);
            mysqli_stmt_bind_param($stmt_done, 'ii', $claim_id, $user_id);
            mysqli_stmt_execute($stmt_done);
            mysqli_stmt_close($stmt_done);

            // only mark food as Claimed when remaining stock is 0 and no other Approved claim waits for pickup
            $fid = (int) $row_chk['food_id'];
            $rem_qty = (int) $row_chk['food_qty'];
            if ($rem_qty > 0) {
                if ($row_chk['expiry_date'] < $today) {
                    $food_status = 'Expired';
                } else {
                    $food_status = 'Available';
                }
            } else {
                $sql_other = "SELECT claim_id FROM claims WHERE food_id = ? AND status = 'Approved' LIMIT 1";
                $stmt_other = mysqli_prepare($conn, $sql_other);
                mysqli_stmt_bind_param($stmt_other, 'i', $fid);
                mysqli_stmt_execute($stmt_other);
                $res_other = mysqli_stmt_get_result($stmt_other);
                $has_approved = mysqli_fetch_assoc($res_other);
                mysqli_stmt_close($stmt_other);

                if ($has_approved) {
                    $food_status = 'Reserved';
                } else {
                    $food_status = 'Claimed';
                }
            }

            $sql_f = "UPDATE foods SET status = ? WHERE food_id = ?";
            $stmt_f = mysqli_prepare($conn, $sql_f);
            mysqli_stmt_bind_param($stmt_f, 'si', $food_status, $fid);
            mysqli_stmt_execute($stmt_f);
            mysqli_stmt_close($stmt_f);

            set_flash('success', 'Claim #' . $claim_id . ' marked as Completed. Thank you for preventing food waste!');
            header('Location: my_claims.php');
            exit;
        }
    }
}

// load summary counts for logged-in user
$total_claims = 0;
$count_pending = 0;
$count_approved = 0;
$count_completed = 0;

$sql_cnt = "SELECT status, COUNT(*) AS cnt FROM claims WHERE user_id = ? GROUP BY status";
$stmt_cnt = mysqli_prepare($conn, $sql_cnt);
mysqli_stmt_bind_param($stmt_cnt, 'i', $user_id);
mysqli_stmt_execute($stmt_cnt);
$res_cnt = mysqli_stmt_get_result($stmt_cnt);
while ($row = mysqli_fetch_assoc($res_cnt)) {
    $c = (int) $row['cnt'];
    $total_claims += $c;
    if ($row['status'] === 'Pending') {
        $count_pending = $c;
    } elseif ($row['status'] === 'Approved') {
        $count_approved = $c;
    } elseif ($row['status'] === 'Completed') {
        $count_completed = $c;
    }
}
mysqli_stmt_close($stmt_cnt);

// read GET filters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? trim($_GET['status']) : '';
$sort = isset($_GET['sort']) ? trim($_GET['sort']) : 'newest';
$allowed_statuses = ['Pending', 'Approved', 'Completed', 'Rejected', 'Cancelled'];

// fetch user's claims with search, filter, and sort
$sql = "SELECT c.*, f.food_name, f.category, f.quantity AS food_qty, f.unit, f.expiry_date,
               f.pickup_notes, f.calories_kcal, f.protein_g, f.carbs_g, f.fat_g,
               h.hub_name, h.address, h.city, h.state, h.latitude, h.longitude,
               h.operating_hours, h.contact_phone
        FROM claims c
        JOIN foods f ON c.food_id = f.food_id
        LEFT JOIN hubs h ON f.hub_id = h.hub_id
        WHERE c.user_id = ?";
$types = 'i';
$params = [$user_id];

if ($search !== '') {
    $sql .= " AND (f.food_name LIKE ? OR h.hub_name LIKE ? OR h.city LIKE ? OR c.notes LIKE ?)";
    $like = '%' . $search . '%';
    $types .= 'ssss';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if (in_array($status_filter, $allowed_statuses, true)) {
    $sql .= " AND c.status = ?";
    $types .= 's';
    $params[] = $status_filter;
}

if ($sort === 'oldest') {
    $sql .= " ORDER BY c.created_at ASC, c.claim_id ASC";
} else {
    $sort = 'newest';
    $sql .= " ORDER BY c.created_at DESC, c.claim_id DESC";
}

$claims = [];
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, $types, ...$params);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($res)) {
    $claims[] = $row;
}
mysqli_stmt_close($stmt);

$pageTitle = 'My Claims — FoodBridge';
$activeNav = 'claims';
$useLeaflet = true;
include '../includes/navbar.php';
?>

<!-- Page header -->
<div class="sdg-banner p-3 p-md-4 mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
      <h1 class="h3 fw-bold mb-1">My Food Claims</h1>
      <p class="text-muted-fb mb-0">Track your food pickup requests, check hub locations, and manage pending claims responsibly.</p>
    </div>
    <div class="d-flex gap-2">
      <a href="../foods/index.php" class="btn btn-outline-primary btn-sm">
        <i class="bi bi-search me-1"></i>Browse Listings
      </a>
      <a href="request.php" class="btn btn-primary btn-sm">
        <i class="bi bi-plus-circle me-1"></i>New Food Request
      </a>
    </div>
  </div>
</div>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger" role="alert">
    <strong>Unable to process request:</strong>
    <ul class="mb-0 mt-1">
      <?php foreach ($errors as $err): ?>
        <li><?php echo htmlspecialchars($err); ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<!-- Summary cards -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="stat-card p-3 h-100">
      <div class="small text-muted-fb">Total Claims</div>
      <div class="h3 fw-bold mb-0"><?php echo $total_claims; ?></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card p-3 h-100">
      <div class="small text-muted-fb">Pending Review</div>
      <div class="h3 fw-bold text-warning-emphasis mb-0"><?php echo $count_pending; ?></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card p-3 h-100">
      <div class="small text-muted-fb">Approved for Pickup</div>
      <div class="h3 fw-bold text-success mb-0"><?php echo $count_approved; ?></div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card p-3 h-100">
      <div class="small text-muted-fb">Completed / Collected</div>
      <div class="h3 fw-bold text-primary mb-0"><?php echo $count_completed; ?></div>
    </div>
  </div>
</div>

<!-- Search, filter & sort bar -->
<div class="card card-fb p-3 mb-4">
  <form method="get" action="my_claims.php" class="row g-2 align-items-end">
    <div class="col-12 col-lg-4">
      <label for="search" class="form-label small fw-semibold mb-1">Search</label>
      <input
        type="text"
        name="search"
        id="search"
        class="form-control"
        placeholder="Search food name, hub/city, or notes..."
        value="<?php echo htmlspecialchars($search); ?>"
      >
    </div>
    <div class="col-sm-4 col-lg-3">
      <label for="status" class="form-label small fw-semibold mb-1">Status</label>
      <select name="status" id="status" class="form-select">
        <option value="">All Statuses</option>
        <?php foreach ($allowed_statuses as $st): ?>
          <option value="<?php echo htmlspecialchars($st); ?>" <?php echo ($status_filter === $st) ? 'selected' : ''; ?>>
            <?php echo htmlspecialchars($st); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-sm-4 col-lg-2">
      <label for="sort" class="form-label small fw-semibold mb-1">Sort By</label>
      <select name="sort" id="sort" class="form-select">
        <option value="newest" <?php echo ($sort === 'newest') ? 'selected' : ''; ?>>Newest First</option>
        <option value="oldest" <?php echo ($sort === 'oldest') ? 'selected' : ''; ?>>Oldest First</option>
      </select>
    </div>
    <div class="col-12 col-sm-4 col-lg-3 d-flex gap-2">
      <button type="submit" class="btn btn-primary flex-fill">Filter</button>
      <a href="my_claims.php" class="btn btn-outline-secondary flex-fill">Reset</a>
    </div>
  </form>
</div>

<!-- Claims table -->
<div class="card card-fb p-0 overflow-hidden">
  <?php if (empty($claims)): ?>
    <div class="p-5 text-center">
      <i class="bi bi-inbox fs-1 text-muted-fb"></i>
      <h2 class="h5 fw-bold mt-2">No Claims Found</h2>
      <p class="text-muted-fb mb-3">
        <?php if ($search !== '' || $status_filter !== ''): ?>
          No claims match your current search or filter criteria.
        <?php else: ?>
          You have not submitted any food claims yet.
        <?php endif; ?>
      </p>
      <a href="../foods/index.php" class="btn btn-primary btn-sm">Browse Available Foods</a>
      <a href="request.php" class="btn btn-outline-primary btn-sm ms-1">Request Food</a>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th class="ps-3">ID</th>
            <th>Food Item</th>
            <th>Qty</th>
            <th>Pickup Hub</th>
            <th>Pickup Date</th>
            <th>Status</th>
            <th class="text-end pe-3">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($claims as $c): ?>
            <?php
            $cid = (int) $c['claim_id'];
            $hub_display = !empty($c['hub_name']) ? $c['hub_name'] : 'Direct Donor Pickup';
            $full_addr = trim(($c['address'] ?? '') . ', ' . ($c['city'] ?? '') . ', ' . ($c['state'] ?? ''), ', ');
            ?>
            <tr>
              <td class="ps-3 fw-semibold">#<?php echo $cid; ?></td>
              <td>
                <div class="fw-semibold"><?php echo htmlspecialchars($c['food_name']); ?></div>
                <div class="small text-muted-fb"><?php echo htmlspecialchars($c['category']); ?></div>
              </td>
              <td><?php echo (int) $c['requested_qty'] . ' ' . htmlspecialchars($c['unit']); ?></td>
              <td>
                <div><?php echo htmlspecialchars($hub_display); ?></div>
                <?php if (!empty($c['city'])): ?>
                  <div class="small text-muted-fb"><?php echo htmlspecialchars($c['city']); ?></div>
                <?php endif; ?>
              </td>
              <td><?php echo htmlspecialchars($c['pickup_date']); ?></td>
              <td>
                <span class="badge <?php echo status_badge_class($c['status']); ?>">
                  <?php echo htmlspecialchars($c['status']); ?>
                </span>
              </td>
              <td class="text-end pe-3">
                <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                  <button
                    type="button"
                    class="btn btn-outline-primary btn-sm btn-view"
                    data-bs-toggle="modal"
                    data-bs-target="#detailModal"
                    data-id="<?php echo $cid; ?>"
                    data-food="<?php echo htmlspecialchars($c['food_name']); ?>"
                    data-category="<?php echo htmlspecialchars($c['category']); ?>"
                    data-qty="<?php echo (int) $c['requested_qty'] . ' ' . htmlspecialchars($c['unit']); ?>"
                    data-pickup="<?php echo htmlspecialchars($c['pickup_date']); ?>"
                    data-expiry="<?php echo htmlspecialchars($c['expiry_date']); ?>"
                    data-status="<?php echo htmlspecialchars($c['status']); ?>"
                    data-notes="<?php echo htmlspecialchars($c['notes'] ?? ''); ?>"
                    data-remarks="<?php echo htmlspecialchars($c['admin_remarks'] ?? ''); ?>"
                    data-hub="<?php echo htmlspecialchars($hub_display); ?>"
                    data-address="<?php echo htmlspecialchars($full_addr); ?>"
                    data-hours="<?php echo htmlspecialchars($c['operating_hours'] ?? ''); ?>"
                    data-phone="<?php echo htmlspecialchars($c['contact_phone'] ?? ''); ?>"
                    data-pnotes="<?php echo htmlspecialchars($c['pickup_notes'] ?? ''); ?>"
                    data-lat="<?php echo htmlspecialchars($c['latitude'] ?? ''); ?>"
                    data-lng="<?php echo htmlspecialchars($c['longitude'] ?? ''); ?>"
                    data-cal="<?php echo htmlspecialchars($c['calories_kcal'] ?? ''); ?>"
                    data-pro="<?php echo htmlspecialchars($c['protein_g'] ?? ''); ?>"
                    data-carb="<?php echo htmlspecialchars($c['carbs_g'] ?? ''); ?>"
                    data-fat="<?php echo htmlspecialchars($c['fat_g'] ?? ''); ?>"
                  >
                    View Details
                  </button>

                  <?php if ($c['status'] === 'Pending'): ?>
                    <button
                      type="button"
                      class="btn btn-outline-secondary btn-sm btn-edit"
                      data-bs-toggle="modal"
                      data-bs-target="#editModal"
                      data-id="<?php echo $cid; ?>"
                      data-food="<?php echo htmlspecialchars($c['food_name']); ?>"
                      data-qty="<?php echo (int) $c['requested_qty']; ?>"
                      data-max="<?php echo (int) $c['food_qty']; ?>"
                      data-unit="<?php echo htmlspecialchars($c['unit']); ?>"
                      data-pickup="<?php echo htmlspecialchars($c['pickup_date']); ?>"
                      data-expiry="<?php echo htmlspecialchars($c['expiry_date']); ?>"
                      data-hours="<?php echo htmlspecialchars($c['operating_hours'] ?? ''); ?>"
                      data-open-days="<?php echo htmlspecialchars(implode(',', get_open_days($c['operating_hours'] ?? ''))); ?>"
                      data-notes="<?php echo htmlspecialchars($c['notes'] ?? ''); ?>"
                    >
                      Edit
                    </button>
                  <?php endif; ?>

                  <?php if ($c['status'] === 'Approved'): ?>
                    <button
                      type="button"
                      class="btn btn-success btn-sm btn-complete"
                      data-bs-toggle="modal"
                      data-bs-target="#completeModal"
                      data-id="<?php echo $cid; ?>"
                      data-food="<?php echo htmlspecialchars($c['food_name']); ?>"
                    >
                      Mark Collected
                    </button>
                  <?php endif; ?>

                  <?php if ($c['status'] === 'Pending' || $c['status'] === 'Approved'): ?>
                    <button
                      type="button"
                      class="btn btn-outline-danger btn-sm btn-cancel"
                      data-bs-toggle="modal"
                      data-bs-target="#cancelModal"
                      data-id="<?php echo $cid; ?>"
                      data-food="<?php echo htmlspecialchars($c['food_name']); ?>"
                    >
                      Cancel
                    </button>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<!-- View Details Modal -->
<div class="modal fade" id="detailModal" tabindex="-1" aria-labelledby="detailModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="detailModalLabel">Claim Details</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3 mb-3">
          <div class="col-md-6">
            <div class="p-3 border rounded bg-light h-100 small">
              <h6 class="fw-bold mb-2">Claim Information</h6>
              <div><strong>Claim ID:</strong> #<span id="mdId"></span></div>
              <div><strong>Status:</strong> <span id="mdStatus" class="fw-semibold"></span></div>
              <div><strong>Food Item:</strong> <span id="mdFood"></span> (<span id="mdCategory"></span>)</div>
              <div><strong>Requested Qty:</strong> <span id="mdQty"></span></div>
              <div><strong>Pickup Date:</strong> <span id="mdPickup"></span></div>
              <div><strong>Expiry Date:</strong> <span id="mdExpiry"></span></div>
              <div class="mt-2"><strong>Your Notes:</strong> <span id="mdNotes"></span></div>
              <div><strong>Admin Remarks:</strong> <span id="mdRemarks"></span></div>
            </div>
          </div>
          <div class="col-md-6">
            <div class="p-3 border rounded bg-light h-100 small">
              <h6 class="fw-bold mb-2">Pickup Hub & Instructions</h6>
              <div><strong>Hub:</strong> <span id="mdHub"></span></div>
              <div><strong>Address:</strong> <span id="mdAddress"></span></div>
              <div><strong>Operating Hours:</strong> <span id="mdHours"></span></div>
              <div><strong>Contact Phone:</strong> <span id="mdPhone"></span></div>
              <div class="mt-2"><strong>Food Pickup Notes:</strong> <span id="mdPnotes"></span></div>
            </div>
          </div>
        </div>

        <!-- Nutrition summary -->
        <div class="mb-3">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <h6 class="fw-bold mb-0">Nutrition Summary (per 100g)</h6>
            <button type="button" id="mdBtnNutrition" class="btn btn-outline-primary btn-sm">Refresh via API</button>
          </div>
          <div id="mdNutritionAlert" class="alert alert-warning small py-2 d-none" role="alert">
            Nutrition API data could not be loaded right now. Claim and pickup details are still shown above.
          </div>
          <div class="row g-2 text-center small">
            <div class="col-3">
              <div class="p-2 border rounded"><div class="text-muted-fb">Calories</div><strong id="mdCal">-</strong></div>
            </div>
            <div class="col-3">
              <div class="p-2 border rounded"><div class="text-muted-fb">Protein</div><strong id="mdPro">-</strong></div>
            </div>
            <div class="col-3">
              <div class="p-2 border rounded"><div class="text-muted-fb">Carbs</div><strong id="mdCarb">-</strong></div>
            </div>
            <div class="col-3">
              <div class="p-2 border rounded"><div class="text-muted-fb">Fat</div><strong id="mdFat">-</strong></div>
            </div>
          </div>
        </div>

        <!-- Leaflet pickup map -->
        <div>
          <h6 class="fw-bold mb-2">Pickup Location Map</h6>
          <div id="mdMapAlert" class="alert alert-warning small py-2 d-none" role="alert">
            Map/geocode data could not be loaded right now. Written pickup hub address is shown above.
          </div>
          <div id="modalMap" class="map-box"></div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<!-- Edit Pending Claim Modal -->
<div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="my_claims.php" id="editForm" class="modal-content" novalidate>
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="editModalLabel">Edit Pending Claim</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div id="editJsErrors" class="alert alert-danger small py-2 d-none"></div>
        <input type="hidden" name="post_action" value="edit_claim">
        <input type="hidden" name="claim_id" id="edClaimId" value="<?php echo (int) $edit_open_id; ?>">

        <div class="mb-3">
          <label class="form-label fw-semibold">Food Item</label>
          <input type="text" id="edFoodName" class="form-control bg-light" value="<?php echo htmlspecialchars($edit_food_name); ?>" readonly>
        </div>

        <div class="mb-3">
          <label for="edQty" class="form-label fw-semibold">Requested Quantity <span class="text-danger">*</span></label>
          <input
            type="number"
            name="requested_qty"
            id="edQty"
            class="form-control"
            min="1"
            max="<?php echo (int) $edit_max_qty; ?>"
            value="<?php echo htmlspecialchars($edit_qty); ?>"
            required
          >
          <div class="form-text" id="edQtyHelp">Max available: <?php echo (int) $edit_max_qty; ?></div>
        </div>

        <div class="mb-3">
          <label for="edDate" class="form-label fw-semibold">Planned Pickup Date <span class="text-danger">*</span></label>
          <input
            type="date"
            name="pickup_date"
            id="edDate"
            class="form-control"
            min="<?php echo htmlspecialchars($today); ?>"
            <?php if ($edit_expiry >= $today): ?>
              max="<?php echo htmlspecialchars($edit_expiry); ?>"
            <?php endif; ?>
            value="<?php echo htmlspecialchars($edit_date); ?>"
            data-open-days="<?php echo htmlspecialchars($edit_open_days); ?>"
            data-hours="<?php echo htmlspecialchars($edit_hours); ?>"
            required
          >
          <div class="invalid-feedback" id="edDateError">The hub is closed on the selected day.</div>
          <div class="form-text" id="edDateHelp">
            <?php echo $edit_hours !== '' ? 'Hub operating hours: ' . htmlspecialchars($edit_hours) : ''; ?>
          </div>
        </div>

        <div class="mb-2">
          <label for="edNotes" class="form-label fw-semibold">Pickup Notes (Optional)</label>
          <textarea name="notes" id="edNotes" rows="3" maxlength="500" class="form-control"><?php echo htmlspecialchars($edit_notes); ?></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<!-- Cancel Confirmation Modal -->
<div class="modal fade" id="cancelModal" tabindex="-1" aria-labelledby="cancelModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="my_claims.php" class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="cancelModalLabel">Cancel Food Claim</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="post_action" value="cancel_claim">
        <input type="hidden" name="claim_id" id="canClaimId" value="">
        <p class="mb-0">
          Are you sure you want to cancel Claim <strong>#<span id="canClaimText"></span></strong> for
          <strong id="canFoodText"></strong>?
        </p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Keep Claim</button>
        <button type="submit" class="btn btn-danger">Confirm Cancel</button>
      </div>
    </form>
  </div>
</div>

<!-- Mark Collected Confirmation Modal -->
<div class="modal fade" id="completeModal" tabindex="-1" aria-labelledby="completeModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="my_claims.php" class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="completeModalLabel">Confirm Food Pickup</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="post_action" value="complete_claim">
        <input type="hidden" name="claim_id" id="compClaimId" value="">
        <p class="mb-0">
          Confirm that you have collected Claim <strong>#<span id="compClaimText"></span></strong>
          (<strong id="compFoodText"></strong>)? This will mark the claim as <strong>Completed</strong>.
        </p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Not Yet</button>
        <button type="submit" class="btn btn-success">Confirm Collected</button>
      </div>
    </form>
  </div>
</div>

<script>
// TanPuoLin - My Claims modals, client validation, Leaflet map, and API fallback
document.addEventListener('DOMContentLoaded', function () {
  var modalMap = null;
  var modalMarker = null;
  var currentMapData = { lat: '', lng: '', hub: '', address: '', food: '' };

  var mdBtnNut = document.getElementById('mdBtnNutrition');
  function fetchModalNutrition(foodName) {
    var alertBox = document.getElementById('mdNutritionAlert');
    alertBox.textContent = 'Nutrition API data could not be loaded right now. Claim and pickup details are still shown above.';
    alertBox.classList.add('d-none');
    mdBtnNut.disabled = true;
    mdBtnNut.textContent = 'Refreshing...';

    fetch('../api/api_nutrition.php?q=' + encodeURIComponent(foodName))
      .then(function (res) {
        if (res.status === 429) {
          alertBox.textContent = 'Please wait 2 seconds before refreshing again. Claim and pickup details are still shown above.';
        }
        if (!res.ok) {
          throw new Error('Nutrition API failed');
        }
        return res.json();
      })
      .then(function (data) {
        var item = null;
        if (data && Array.isArray(data.foods) && data.foods.length > 0 && data.foods[0].values) {
          item = data.foods[0].values;
        } else if (data && data.data) {
          item = data.data;
        } else if (data) {
          item = data;
        }
        var cal = item ? (item.calories_kcal !== undefined ? item.calories_kcal : item.calories) : undefined;
        var pro = item ? (item.protein_g !== undefined ? item.protein_g : item.protein) : undefined;
        var carb = item ? (item.carbs_g !== undefined ? item.carbs_g : item.carbs) : undefined;
        var fat = item ? (item.fat_g !== undefined ? item.fat_g : item.fat) : undefined;

        if (!item || data.error || (cal === undefined && pro === undefined)) {
          throw new Error('No data');
        }

        document.getElementById('mdCal').textContent = (cal !== null && cal !== undefined) ? cal + ' kcal' : '-';
        document.getElementById('mdPro').textContent = (pro !== null && pro !== undefined) ? pro + ' g' : '-';
        document.getElementById('mdCarb').textContent = (carb !== null && carb !== undefined) ? carb + ' g' : '-';
        document.getElementById('mdFat').textContent = (fat !== null && fat !== undefined) ? fat + ' g' : '-';
      })
      .catch(function () {
        alertBox.classList.remove('d-none');
      })
      .finally(function () {
        setTimeout(function () {
          mdBtnNut.disabled = false;
          mdBtnNut.textContent = 'Refresh via API';
        }, 800);
      });
  }

  mdBtnNut.addEventListener('click', function () {
    if (currentMapData.food) {
      fetchModalNutrition(currentMapData.food);
    }
  });

  function showModalPin(lat, lng, hubName, addressText) {
    var mapBox = document.getElementById('modalMap');
    var mapAlert = document.getElementById('mdMapAlert');

    if (typeof L === 'undefined') {
      mapAlert.classList.remove('d-none');
      mapBox.classList.add('d-none');
      return;
    }

    mapBox.classList.remove('d-none');
    if (!modalMap) {
      modalMap = L.map('modalMap').setView([lat, lng], 15);
      var tiles = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors'
      });
      tiles.on('tileerror', function () {
        mapAlert.classList.remove('d-none');
      });
      tiles.addTo(modalMap);
    } else {
      modalMap.setView([lat, lng], 15);
    }

    if (modalMarker) {
      modalMap.removeLayer(modalMarker);
    }

    var popupNode = document.createElement('div');
    var strong = document.createElement('strong');
    strong.textContent = hubName;
    popupNode.appendChild(strong);
    if (addressText) {
      popupNode.appendChild(document.createElement('br'));
      popupNode.appendChild(document.createTextNode(addressText));
    }

    modalMarker = L.marker([lat, lng]).addTo(modalMap).bindPopup(popupNode).openPopup();
    setTimeout(function () {
      modalMap.invalidateSize();
    }, 100);
  }

  // populate detail modal fields
  var viewButtons = document.querySelectorAll('.btn-view');
  viewButtons.forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.getElementById('mdId').textContent = this.getAttribute('data-id');
      document.getElementById('mdStatus').textContent = this.getAttribute('data-status');
      document.getElementById('mdFood').textContent = this.getAttribute('data-food');
      document.getElementById('mdCategory').textContent = this.getAttribute('data-category');
      document.getElementById('mdQty').textContent = this.getAttribute('data-qty');
      document.getElementById('mdPickup').textContent = this.getAttribute('data-pickup');
      document.getElementById('mdExpiry').textContent = this.getAttribute('data-expiry');
      document.getElementById('mdNotes').textContent = this.getAttribute('data-notes') || 'None';
      document.getElementById('mdRemarks').textContent = this.getAttribute('data-remarks') || 'None yet';
      document.getElementById('mdHub').textContent = this.getAttribute('data-hub');
      document.getElementById('mdAddress').textContent = this.getAttribute('data-address') || 'Not specified';
      document.getElementById('mdHours').textContent = this.getAttribute('data-hours') || 'Not specified';
      document.getElementById('mdPhone').textContent = this.getAttribute('data-phone') || 'Not specified';
      document.getElementById('mdPnotes').textContent = this.getAttribute('data-pnotes') || 'None';

      var cal = this.getAttribute('data-cal');
      var pro = this.getAttribute('data-pro');
      var carb = this.getAttribute('data-carb');
      var fat = this.getAttribute('data-fat');
      document.getElementById('mdCal').textContent = cal !== '' ? cal + ' kcal' : '-';
      document.getElementById('mdPro').textContent = pro !== '' ? pro + ' g' : '-';
      document.getElementById('mdCarb').textContent = carb !== '' ? carb + ' g' : '-';
      document.getElementById('mdFat').textContent = fat !== '' ? fat + ' g' : '-';
      document.getElementById('mdNutritionAlert').classList.add('d-none');
      document.getElementById('mdMapAlert').classList.add('d-none');

      currentMapData.lat = this.getAttribute('data-lat');
      currentMapData.lng = this.getAttribute('data-lng');
      currentMapData.hub = this.getAttribute('data-hub');
      currentMapData.address = this.getAttribute('data-address');
      currentMapData.food = this.getAttribute('data-food');

      if (cal === '' && pro === '') {
        fetchModalNutrition(currentMapData.food);
      }
    });
  });

  // load map after modal opens so tiles fit cleanly
  var detailModalEl = document.getElementById('detailModal');
  detailModalEl.addEventListener('shown.bs.modal', function () {
    var mapAlert = document.getElementById('mdMapAlert');
    var mapBox = document.getElementById('modalMap');

    if (currentMapData.lat !== '' && currentMapData.lng !== '' && !isNaN(currentMapData.lat) && !isNaN(currentMapData.lng)) {
      showModalPin(parseFloat(currentMapData.lat), parseFloat(currentMapData.lng), currentMapData.hub, currentMapData.address);
    } else if (currentMapData.address !== '') {
      fetch('../api/api_geocode.php?address=' + encodeURIComponent(currentMapData.address))
        .then(function (res) {
          if (!res.ok) {
            throw new Error('Geocode error');
          }
          return res.json();
        })
        .then(function (data) {
          var gLat = data.latitude !== undefined ? data.latitude : data.lat;
          var gLng = data.longitude !== undefined ? data.longitude : (data.lon !== undefined ? data.lon : data.lng);
          if (data.success === false || data.error || gLat === undefined || gLng === undefined) {
            throw new Error('Missing coords');
          }
          showModalPin(parseFloat(gLat), parseFloat(gLng), currentMapData.hub, currentMapData.address);
        })
        .catch(function () {
          mapAlert.classList.remove('d-none');
          mapBox.classList.add('d-none');
        });
    } else {
      mapAlert.classList.remove('d-none');
      mapBox.classList.add('d-none');
    }
  });

  // check if chosen date matches hub operating days
  var dayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
  function getClosedDayMessage(dateInput) {
    if (!dateInput || dateInput.value === '') {
      return '';
    }
    var rawDays = dateInput.getAttribute('data-open-days') || '0,1,2,3,4,5,6';
    var openDays = rawDays.split(',').map(function (n) { return parseInt(n, 10); });
    var parts = dateInput.value.split('-');
    var d = new Date(parts[0], parts[1] - 1, parts[2]);
    if (openDays.indexOf(d.getDay()) === -1) {
      var hoursText = dateInput.getAttribute('data-hours') || '';
      var msg = 'Pickup date cannot be on a ' + dayNames[d.getDay()] + ' because this hub is closed';
      if (hoursText !== '') {
        msg += ' (' + hoursText + ')';
      }
      return msg + '.';
    }
    return '';
  }

  // warn right away when a closed day is picked in edit modal
  var edDateEl = document.getElementById('edDate');
  var edDateErr = document.getElementById('edDateError');
  edDateEl.addEventListener('change', function () {
    var closedMsg = getClosedDayMessage(this);
    if (closedMsg !== '') {
      edDateErr.textContent = closedMsg;
      this.classList.add('is-invalid');
    } else {
      this.classList.remove('is-invalid');
    }
  });

  // populate edit modal
  var editButtons = document.querySelectorAll('.btn-edit');
  editButtons.forEach(function (btn) {
    btn.addEventListener('click', function () {
      var maxQty = this.getAttribute('data-max');
      var unit = this.getAttribute('data-unit');
      var expiry = this.getAttribute('data-expiry');
      var hours = this.getAttribute('data-hours') || '';
      var openDays = this.getAttribute('data-open-days') || '0,1,2,3,4,5,6';
      var minDate = edDateEl.getAttribute('min');

      document.getElementById('editJsErrors').classList.add('d-none');
      document.getElementById('edClaimId').value = this.getAttribute('data-id');
      document.getElementById('edFoodName').value = this.getAttribute('data-food');
      document.getElementById('edQty').value = this.getAttribute('data-qty');
      document.getElementById('edQty').setAttribute('max', maxQty);
      document.getElementById('edQtyHelp').textContent = 'Available stock: ' + maxQty + ' ' + unit;
      edDateEl.classList.remove('is-invalid');
      edDateEl.value = this.getAttribute('data-pickup');
      edDateEl.setAttribute('data-hours', hours);
      edDateEl.setAttribute('data-open-days', openDays);
      document.getElementById('edDateHelp').textContent = hours !== '' ? 'Hub operating hours: ' + hours : '';
      if (expiry >= minDate) {
        edDateEl.setAttribute('max', expiry);
      } else {
        edDateEl.removeAttribute('max');
      }
      document.getElementById('edNotes').value = this.getAttribute('data-notes');
    });
  });

  // client-side validation for edit modal
  document.getElementById('editForm').addEventListener('submit', function (e) {
    var msgs = [];
    var qtyEl = document.getElementById('edQty');
    var dateEl = document.getElementById('edDate');
    var notesEl = document.getElementById('edNotes');
    var errBox = document.getElementById('editJsErrors');

    var qVal = qtyEl.value.trim();
    var qMax = parseInt(qtyEl.getAttribute('max'), 10);
    if (qVal === '' || isNaN(qVal) || parseInt(qVal, 10) != Number(qVal) || parseInt(qVal, 10) < 1) {
      msgs.push('Quantity must be a whole number of at least 1.');
    } else if (!isNaN(qMax) && parseInt(qVal, 10) > qMax) {
      msgs.push('Quantity cannot exceed ' + qMax + '.');
    }

    if (dateEl.value === '') {
      msgs.push('Pickup date is required.');
    } else {
      var minD = dateEl.getAttribute('min');
      var maxD = dateEl.getAttribute('max');
      if (minD && dateEl.value < minD) {
        msgs.push('Pickup date cannot be in the past.');
      }
      if (maxD && dateEl.value > maxD) {
        msgs.push('Pickup date cannot be after expiry (' + maxD + ').');
      }
      var closedMsg = getClosedDayMessage(dateEl);
      if (closedMsg !== '') {
        msgs.push(closedMsg);
        edDateErr.textContent = closedMsg;
        dateEl.classList.add('is-invalid');
      }
    }

    if (notesEl.value.length > 500) {
      msgs.push('Notes must be 500 characters or fewer.');
    }

    if (msgs.length > 0) {
      e.preventDefault();
      errBox.textContent = '';
      msgs.forEach(function (msg, idx) {
        if (idx > 0) {
          errBox.appendChild(document.createElement('br'));
        }
        errBox.appendChild(document.createTextNode(msg));
      });
      errBox.classList.remove('d-none');
    } else {
      errBox.classList.add('d-none');
    }
  });

  // populate cancel modal
  document.querySelectorAll('.btn-cancel').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var id = this.getAttribute('data-id');
      document.getElementById('canClaimId').value = id;
      document.getElementById('canClaimText').textContent = id;
      document.getElementById('canFoodText').textContent = this.getAttribute('data-food');
    });
  });

  // populate complete modal
  document.querySelectorAll('.btn-complete').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var id = this.getAttribute('data-id');
      document.getElementById('compClaimId').value = id;
      document.getElementById('compClaimText').textContent = id;
      document.getElementById('compFoodText').textContent = this.getAttribute('data-food');
    });
  });

  <?php if ($edit_open_id > 0 && !empty($errors)): ?>
  // reopen edit modal with preserved inputs when server validation failed
  if (typeof bootstrap !== 'undefined') {
    var reopenModal = new bootstrap.Modal(document.getElementById('editModal'));
    reopenModal.show();
  }
  <?php endif; ?>
});
</script>

<?php include '../includes/footer.php'; ?>
