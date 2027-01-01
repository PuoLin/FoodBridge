<?php
// TanPuoLin - Admin claims management (Read, Search/Filter, Update, Delete, API)
require_once '../db.php';
require_once '../includes/auth_check.php';

// admin access only
if (!is_logged_in()) {
    set_flash('warning', 'Please log in first to access admin pages.');
    header('Location: ../login.php');
    exit;
}
if (!is_admin()) {
    set_flash('danger', 'Access denied. Admin permission is required.');
    header('Location: ../index.php');
    exit;
}

$admin_id = current_user_id();
$today = date('Y-m-d');
$errors = [];

$allowed_statuses = ['Pending', 'Approved', 'Completed', 'Rejected', 'Cancelled'];
$allowed_categories = ['Fresh Produce', 'Cooked Meals', 'Dry Goods', 'Bakery', 'Beverages', 'Other'];

// preserved review modal fields on validation error
$review_open_id = 0;
$review_food_text = '';
$review_user_text = '';
$review_status = 'Approved';
$review_remarks = '';

// handle admin update or delete actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['post_action']) ? $_POST['post_action'] : '';
    $claim_id = isset($_POST['claim_id']) ? (int) $_POST['claim_id'] : 0;

    if ($action === 'update_status') {
        $new_status = isset($_POST['new_status']) ? trim($_POST['new_status']) : '';
        $remarks = isset($_POST['admin_remarks']) ? trim($_POST['admin_remarks']) : '';

        $sql_chk = "SELECT c.claim_id, c.food_id, c.requested_qty, c.status,
                           f.food_name, f.quantity AS food_qty, f.unit, f.status AS food_status, f.expiry_date,
                           u.full_name
                    FROM claims c
                    JOIN foods f ON c.food_id = f.food_id
                    JOIN users u ON c.user_id = u.user_id
                    WHERE c.claim_id = ?";
        $stmt_chk = mysqli_prepare($conn, $sql_chk);
        mysqli_stmt_bind_param($stmt_chk, 'i', $claim_id);
        mysqli_stmt_execute($stmt_chk);
        $res_chk = mysqli_stmt_get_result($stmt_chk);
        $row_chk = mysqli_fetch_assoc($res_chk);
        mysqli_stmt_close($stmt_chk);

        if (!$row_chk) {
            $errors[] = 'Selected claim record was not found.';
        } else {
            $review_open_id = $claim_id;
            $review_food_text = $row_chk['food_name'];
            $review_user_text = $row_chk['full_name'];
            $review_status = $new_status;
            $review_remarks = $remarks;

            if (!in_array($new_status, $allowed_statuses, true)) {
                $errors[] = 'Please choose a valid claim status.';
            }
            if (strlen($remarks) > 255) {
                $errors[] = 'Admin remarks must be 255 characters or fewer.';
            }
            if ($new_status === 'Approved' && ($row_chk['expiry_date'] < $today || $row_chk['food_status'] === 'Expired')) {
                $errors[] = 'Cannot approve this claim because the food item is expired (' . $row_chk['expiry_date'] . ').';
            }

            // check stock before approving or completing a claim
            $old_status = $row_chk['status'];
            $claim_qty = (int) $row_chk['requested_qty'];
            $food_qty = (int) $row_chk['food_qty'];
            $old_holds = ($old_status === 'Approved' || $old_status === 'Completed');
            $new_holds = ($new_status === 'Approved' || $new_status === 'Completed');
            $new_qty = $food_qty;

            if (!$old_holds && $new_holds) {
                if ($claim_qty > $food_qty) {
                    $errors[] = 'Not enough stock left for this claim (requested ' . $claim_qty . ' ' . $row_chk['unit'] . ', only ' . $food_qty . ' ' . $row_chk['unit'] . ' remaining).';
                } else {
                    $new_qty = $food_qty - $claim_qty;
                }
            } elseif ($old_holds && !$new_holds) {
                $new_qty = $food_qty + $claim_qty;
            }

            if (empty($errors)) {
                $remarks_val = $remarks !== '' ? $remarks : null;
                $sql_upd = "UPDATE claims
                            SET status = ?, admin_remarks = ?, reviewed_by = ?
                            WHERE claim_id = ?";
                $stmt_upd = mysqli_prepare($conn, $sql_upd);
                mysqli_stmt_bind_param($stmt_upd, 'ssii', $new_status, $remarks_val, $admin_id, $claim_id);

                if (mysqli_stmt_execute($stmt_upd)) {
                    mysqli_stmt_close($stmt_upd);

                    // update food remaining stock and status
                    $fid = (int) $row_chk['food_id'];
                    if ($new_qty > 0) {
                        if ($row_chk['expiry_date'] < $today || $row_chk['food_status'] === 'Expired') {
                            $food_status = 'Expired';
                        } else {
                            $food_status = 'Available';
                        }
                    } else {
                        // check remaining active claims when stock reaches 0
                        $has_completed = false;
                        $has_approved = false;
                        $sql_rem = "SELECT status FROM claims WHERE food_id = ? AND status IN ('Approved', 'Completed')";
                        $stmt_rem = mysqli_prepare($conn, $sql_rem);
                        mysqli_stmt_bind_param($stmt_rem, 'i', $fid);
                        mysqli_stmt_execute($stmt_rem);
                        $res_rem = mysqli_stmt_get_result($stmt_rem);
                        while ($rem = mysqli_fetch_assoc($res_rem)) {
                            if ($rem['status'] === 'Completed') {
                                $has_completed = true;
                            } elseif ($rem['status'] === 'Approved') {
                                $has_approved = true;
                            }
                        }
                        mysqli_stmt_close($stmt_rem);

                        if ($has_approved) {
                            $food_status = 'Reserved';
                        } elseif ($has_completed) {
                            $food_status = 'Claimed';
                        } elseif ($row_chk['expiry_date'] < $today) {
                            $food_status = 'Expired';
                        } else {
                            $food_status = 'Claimed';
                        }
                    }

                    $sql_f = "UPDATE foods SET quantity = ?, status = ? WHERE food_id = ?";
                    $stmt_f = mysqli_prepare($conn, $sql_f);
                    mysqli_stmt_bind_param($stmt_f, 'isi', $new_qty, $food_status, $fid);
                    mysqli_stmt_execute($stmt_f);
                    mysqli_stmt_close($stmt_f);

                    set_flash('success', 'Claim #' . $claim_id . ' status updated to ' . $new_status . '.');
                    header('Location: admin_claims.php');
                    exit;
                } else {
                    $errors[] = 'Failed to update claim status. Please try again.';
                    mysqli_stmt_close($stmt_upd);
                }
            }
        }
    } elseif ($action === 'delete_claim') {
        if ($claim_id <= 0) {
            $errors[] = 'Invalid claim ID provided for deletion.';
        } else {
            $sql_chk = "SELECT c.claim_id, c.food_id, c.requested_qty, c.status,
                               f.quantity AS food_qty, f.expiry_date
                        FROM claims c
                        JOIN foods f ON c.food_id = f.food_id
                        WHERE c.claim_id = ?";
            $stmt_chk = mysqli_prepare($conn, $sql_chk);
            mysqli_stmt_bind_param($stmt_chk, 'i', $claim_id);
            mysqli_stmt_execute($stmt_chk);
            $res_chk = mysqli_stmt_get_result($stmt_chk);
            $row_chk = mysqli_fetch_assoc($res_chk);
            mysqli_stmt_close($stmt_chk);

            if (!$row_chk) {
                $errors[] = 'Claim #' . $claim_id . ' was not found or was already deleted.';
            } else {
                $sql_del = "DELETE FROM claims WHERE claim_id = ?";
                $stmt_del = mysqli_prepare($conn, $sql_del);
                mysqli_stmt_bind_param($stmt_del, 'i', $claim_id);

                if (mysqli_stmt_execute($stmt_del)) {
                    mysqli_stmt_close($stmt_del);

                    // restore food stock and status if an Approved or Completed claim was removed
                    if ($row_chk['status'] === 'Approved' || $row_chk['status'] === 'Completed') {
                        $fid = (int) $row_chk['food_id'];
                        $new_qty = (int) $row_chk['food_qty'] + (int) $row_chk['requested_qty'];
                        if ($row_chk['expiry_date'] < $today) {
                            $food_status = 'Expired';
                        } else {
                            $food_status = 'Available';
                        }

                        $sql_f = "UPDATE foods SET quantity = ?, status = ? WHERE food_id = ?";
                        $stmt_f = mysqli_prepare($conn, $sql_f);
                        mysqli_stmt_bind_param($stmt_f, 'isi', $new_qty, $food_status, $fid);
                        mysqli_stmt_execute($stmt_f);
                        mysqli_stmt_close($stmt_f);
                    }

                    set_flash('success', 'Claim #' . $claim_id . ' has been deleted successfully.');
                    header('Location: admin_claims.php');
                    exit;
                } else {
                    $errors[] = 'Could not delete claim record. Please try again.';
                    mysqli_stmt_close($stmt_del);
                }
            }
        }
    }
}

// load live summary counts
$total_claims = 0;
$count_pending = 0;
$count_approved = 0;
$count_completed = 0;
$count_rejected_cancelled = 0;

$res_cnt = mysqli_query($conn, "SELECT status, COUNT(*) AS cnt FROM claims GROUP BY status");
if ($res_cnt) {
    while ($row = mysqli_fetch_assoc($res_cnt)) {
        $c = (int) $row['cnt'];
        $total_claims += $c;
        if ($row['status'] === 'Pending') {
            $count_pending = $c;
        } elseif ($row['status'] === 'Approved') {
            $count_approved = $c;
        } elseif ($row['status'] === 'Completed') {
            $count_completed = $c;
        } elseif ($row['status'] === 'Rejected' || $row['status'] === 'Cancelled') {
            $count_rejected_cancelled += $c;
        }
    }
}

// load hubs for filter dropdown
$hubs = [];
$res_hubs = mysqli_query($conn, "SELECT hub_id, hub_name FROM hubs ORDER BY hub_name ASC");
if ($res_hubs) {
    while ($h = mysqli_fetch_assoc($res_hubs)) {
        $hubs[] = $h;
    }
}

// read GET filters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? trim($_GET['status']) : '';
$cat_filter = isset($_GET['category']) ? trim($_GET['category']) : '';
$hub_filter = isset($_GET['hub_id']) ? (int) $_GET['hub_id'] : 0;
$sort = isset($_GET['sort']) ? trim($_GET['sort']) : 'newest';

// build filtered claims query
$sql = "SELECT c.*,
               f.food_name, f.category, f.quantity AS food_qty, f.unit, f.expiry_date,
               f.pickup_notes, f.status AS food_status,
               f.calories_kcal, f.protein_g, f.carbs_g, f.fat_g,
               u.full_name AS claimant_name, u.email AS claimant_email, u.phone AS claimant_phone,
               r.full_name AS reviewer_name,
               h.hub_name, h.address, h.city, h.state, h.latitude, h.longitude,
               h.operating_hours, h.contact_phone
        FROM claims c
        JOIN foods f ON c.food_id = f.food_id
        JOIN users u ON c.user_id = u.user_id
        LEFT JOIN users r ON c.reviewed_by = r.user_id
        LEFT JOIN hubs h ON f.hub_id = h.hub_id
        WHERE 1=1";
$types = '';
$params = [];

if ($search !== '') {
    $sql .= " AND (u.full_name LIKE ? OR u.email LIKE ? OR f.food_name LIKE ? OR h.hub_name LIKE ? OR h.city LIKE ?)";
    $like = '%' . $search . '%';
    $types .= 'sssss';
    $params[] = $like;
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

if (in_array($cat_filter, $allowed_categories, true)) {
    $sql .= " AND f.category = ?";
    $types .= 's';
    $params[] = $cat_filter;
}

if ($hub_filter > 0) {
    $sql .= " AND f.hub_id = ?";
    $types .= 'i';
    $params[] = $hub_filter;
}

if ($sort === 'oldest') {
    $sql .= " ORDER BY c.created_at ASC, c.claim_id ASC";
} elseif ($sort === 'pending_first') {
    $sql .= " ORDER BY (CASE WHEN c.status = 'Pending' THEN 0 ELSE 1 END) ASC, c.created_at DESC";
} else {
    $sort = 'newest';
    $sql .= " ORDER BY c.created_at DESC, c.claim_id DESC";
}

$claims = [];
$stmt = mysqli_prepare($conn, $sql);
if ($types !== '') {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($res)) {
    $claims[] = $row;
}
mysqli_stmt_close($stmt);

$pageTitle = 'Manage Food Claims — FoodBridge Admin';
$activeNav = 'admin';
$useLeaflet = true;
include '../includes/navbar.php';
?>

<!-- SDG admin header -->
<div class="sdg-banner p-3 p-md-4 mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
      <span class="badge bg-success mb-2">Admin Review &bull; SDG 2 &amp; SDG 12</span>
      <h1 class="h3 fw-bold mb-1">Manage Food Claims &amp; Requests</h1>
      <p class="text-muted-fb mb-0">Review community food requests fairly, coordinate hub pickups, and reduce surplus food waste.</p>
    </div>
    <div class="d-flex gap-2">
      <a href="../admin/dashboard.php" class="btn btn-outline-primary btn-sm">
        <i class="bi bi-speedometer2 me-1"></i>Admin Dashboard
      </a>
      <a href="../foods/index.php" class="btn btn-primary btn-sm">
        <i class="bi bi-basket2 me-1"></i>Food Listings
      </a>
    </div>
  </div>
</div>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger" role="alert">
    <strong>Please check the following errors:</strong>
    <ul class="mb-0 mt-1">
      <?php foreach ($errors as $err): ?>
        <li><?php echo htmlspecialchars($err); ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<!-- Status summary cards -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-4 col-lg">
    <div class="stat-card p-3 h-100">
      <div class="small text-muted-fb">Total Claims</div>
      <div class="h3 fw-bold mb-0"><?php echo $total_claims; ?></div>
    </div>
  </div>
  <div class="col-6 col-md-4 col-lg">
    <div class="stat-card p-3 h-100">
      <div class="small text-muted-fb">Pending</div>
      <div class="h3 fw-bold text-warning-emphasis mb-0"><?php echo $count_pending; ?></div>
    </div>
  </div>
  <div class="col-6 col-md-4 col-lg">
    <div class="stat-card p-3 h-100">
      <div class="small text-muted-fb">Approved</div>
      <div class="h3 fw-bold text-success mb-0"><?php echo $count_approved; ?></div>
    </div>
  </div>
  <div class="col-6 col-md-6 col-lg">
    <div class="stat-card p-3 h-100">
      <div class="small text-muted-fb">Completed / Collected</div>
      <div class="h3 fw-bold text-primary mb-0"><?php echo $count_completed; ?></div>
    </div>
  </div>
  <div class="col-12 col-md-6 col-lg">
    <div class="stat-card p-3 h-100">
      <div class="small text-muted-fb">Rejected / Cancelled</div>
      <div class="h3 fw-bold text-danger mb-0"><?php echo $count_rejected_cancelled; ?></div>
    </div>
  </div>
</div>

<!-- Search, filter & sort form -->
<div class="card card-fb p-3 mb-4">
  <form method="get" action="admin_claims.php" class="row g-2 align-items-end">
    <div class="col-12 col-md-8 col-lg-5">
      <label for="search" class="form-label small fw-semibold mb-1">Search</label>
      <input
        type="text"
        name="search"
        id="search"
        class="form-control"
        placeholder="Claimant, email, food, hub..."
        value="<?php echo htmlspecialchars($search); ?>"
      >
    </div>
    <div class="col-sm-6 col-md-4 col-lg-3">
      <label for="status" class="form-label small fw-semibold mb-1">Claim Status</label>
      <select name="status" id="status" class="form-select">
        <option value="">All Statuses</option>
        <?php foreach ($allowed_statuses as $st): ?>
          <option value="<?php echo htmlspecialchars($st); ?>" <?php echo ($status_filter === $st) ? 'selected' : ''; ?>>
            <?php echo htmlspecialchars($st); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-sm-6 col-md-4 col-lg-4">
      <label for="category" class="form-label small fw-semibold mb-1">Category</label>
      <select name="category" id="category" class="form-select">
        <option value="">All Categories</option>
        <?php foreach ($allowed_categories as $cat): ?>
          <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo ($cat_filter === $cat) ? 'selected' : ''; ?>>
            <?php echo htmlspecialchars($cat); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-sm-6 col-md-4 col-lg-5">
      <label for="hub_id" class="form-label small fw-semibold mb-1">Hub</label>
      <select name="hub_id" id="hub_id" class="form-select">
        <option value="0">All Hubs</option>
        <?php foreach ($hubs as $h): ?>
          <option value="<?php echo (int) $h['hub_id']; ?>" <?php echo ($hub_filter === (int) $h['hub_id']) ? 'selected' : ''; ?>>
            <?php echo htmlspecialchars($h['hub_name']); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-sm-6 col-md-4 col-lg-4">
      <label for="sort" class="form-label small fw-semibold mb-1">Sort</label>
      <select name="sort" id="sort" class="form-select">
        <option value="newest" <?php echo ($sort === 'newest') ? 'selected' : ''; ?>>Newest</option>
        <option value="oldest" <?php echo ($sort === 'oldest') ? 'selected' : ''; ?>>Oldest</option>
        <option value="pending_first" <?php echo ($sort === 'pending_first') ? 'selected' : ''; ?>>Pending First</option>
      </select>
    </div>
    <div class="col-12 col-lg-3 d-flex gap-2">
      <button type="submit" class="btn btn-primary flex-fill">Filter</button>
      <a href="admin_claims.php" class="btn btn-outline-secondary flex-fill">Reset</a>
    </div>
  </form>
</div>

<!-- Claims management table -->
<div class="card card-fb p-0 overflow-hidden">
  <?php if (empty($claims)): ?>
    <div class="p-5 text-center">
      <i class="bi bi-clipboard-x fs-1 text-muted-fb"></i>
      <h2 class="h5 fw-bold mt-2">No Claims Found</h2>
      <p class="text-muted-fb mb-3">No food claim records matched your selected search or filter options.</p>
      <a href="admin_claims.php" class="btn btn-outline-primary btn-sm">Clear All Filters</a>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th class="ps-3">ID</th>
            <th>Claimant</th>
            <th>Food Item</th>
            <th>Qty</th>
            <th>Hub / Location</th>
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
                <div class="fw-semibold"><?php echo htmlspecialchars($c['claimant_name']); ?></div>
                <div class="small text-muted-fb"><?php echo htmlspecialchars($c['claimant_email']); ?></div>
              </td>
              <td>
                <div class="fw-semibold"><?php echo htmlspecialchars($c['food_name']); ?></div>
                <div class="small text-muted-fb">
                  <?php echo htmlspecialchars($c['category']); ?> &bull; Food: <?php echo htmlspecialchars($c['food_status']); ?>
                </div>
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
                    data-user="<?php echo htmlspecialchars($c['claimant_name']); ?>"
                    data-email="<?php echo htmlspecialchars($c['claimant_email']); ?>"
                    data-uphone="<?php echo htmlspecialchars($c['claimant_phone'] ?? ''); ?>"
                    data-food="<?php echo htmlspecialchars($c['food_name']); ?>"
                    data-category="<?php echo htmlspecialchars($c['category']); ?>"
                    data-qty="<?php echo (int) $c['requested_qty'] . ' ' . htmlspecialchars($c['unit']); ?>"
                    data-stock="<?php echo (int) $c['food_qty'] . ' ' . htmlspecialchars($c['unit']); ?>"
                    data-pickup="<?php echo htmlspecialchars($c['pickup_date']); ?>"
                    data-expiry="<?php echo htmlspecialchars($c['expiry_date']); ?>"
                    data-status="<?php echo htmlspecialchars($c['status']); ?>"
                    data-notes="<?php echo htmlspecialchars($c['notes'] ?? ''); ?>"
                    data-remarks="<?php echo htmlspecialchars($c['admin_remarks'] ?? ''); ?>"
                    data-reviewer="<?php echo htmlspecialchars($c['reviewer_name'] ?? ''); ?>"
                    data-created="<?php echo htmlspecialchars($c['created_at']); ?>"
                    data-hub="<?php echo htmlspecialchars($hub_display); ?>"
                    data-address="<?php echo htmlspecialchars($full_addr); ?>"
                    data-hours="<?php echo htmlspecialchars($c['operating_hours'] ?? ''); ?>"
                    data-hphone="<?php echo htmlspecialchars($c['contact_phone'] ?? ''); ?>"
                    data-lat="<?php echo htmlspecialchars($c['latitude'] ?? ''); ?>"
                    data-lng="<?php echo htmlspecialchars($c['longitude'] ?? ''); ?>"
                    data-cal="<?php echo htmlspecialchars($c['calories_kcal'] ?? ''); ?>"
                    data-pro="<?php echo htmlspecialchars($c['protein_g'] ?? ''); ?>"
                    data-carb="<?php echo htmlspecialchars($c['carbs_g'] ?? ''); ?>"
                    data-fat="<?php echo htmlspecialchars($c['fat_g'] ?? ''); ?>"
                  >
                    View
                  </button>

                  <button
                    type="button"
                    class="btn btn-primary btn-sm btn-review"
                    data-bs-toggle="modal"
                    data-bs-target="#reviewModal"
                    data-id="<?php echo $cid; ?>"
                    data-food="<?php echo htmlspecialchars($c['food_name']); ?>"
                    data-user="<?php echo htmlspecialchars($c['claimant_name']); ?>"
                    data-status="<?php echo htmlspecialchars($c['status']); ?>"
                    data-remarks="<?php echo htmlspecialchars($c['admin_remarks'] ?? ''); ?>"
                  >
                    Update
                  </button>

                  <button
                    type="button"
                    class="btn btn-outline-danger btn-sm btn-delete"
                    data-bs-toggle="modal"
                    data-bs-target="#deleteModal"
                    data-id="<?php echo $cid; ?>"
                    data-food="<?php echo htmlspecialchars($c['food_name']); ?>"
                    data-user="<?php echo htmlspecialchars($c['claimant_name']); ?>"
                  >
                    Delete
                  </button>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<!-- View Details Modal (with Nutrition & Leaflet Map) -->
<div class="modal fade" id="detailModal" tabindex="-1" aria-labelledby="detailModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="detailModalLabel">Claim &amp; Pickup Details</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3 mb-3">
          <div class="col-md-6">
            <div class="p-3 border rounded bg-light h-100 small">
              <h6 class="fw-bold mb-2">Claimant &amp; Request Info</h6>
              <div><strong>Claim ID:</strong> #<span id="mdId"></span> (<span id="mdStatus" class="fw-semibold"></span>)</div>
              <div><strong>Claimant:</strong> <span id="mdUser"></span></div>
              <div><strong>Email:</strong> <span id="mdEmail"></span></div>
              <div><strong>Phone:</strong> <span id="mdUphone"></span></div>
              <div><strong>Submitted:</strong> <span id="mdCreated"></span></div>
              <div class="mt-2"><strong>Claimant Notes:</strong> <span id="mdNotes"></span></div>
              <div><strong>Admin Remarks:</strong> <span id="mdRemarks"></span></div>
              <div><strong>Reviewed By:</strong> <span id="mdReviewer"></span></div>
            </div>
          </div>
          <div class="col-md-6">
            <div class="p-3 border rounded bg-light h-100 small">
              <h6 class="fw-bold mb-2">Food &amp; Hub Details</h6>
              <div><strong>Food Item:</strong> <span id="mdFood"></span> (<span id="mdCategory"></span>)</div>
              <div><strong>Requested Qty:</strong> <span id="mdQty"></span> (Listing Stock: <span id="mdStock"></span>)</div>
              <div><strong>Pickup Date:</strong> <span id="mdPickup"></span></div>
              <div><strong>Expiry Date:</strong> <span id="mdExpiry"></span></div>
              <div class="mt-2"><strong>Pickup Hub:</strong> <span id="mdHub"></span></div>
              <div><strong>Address:</strong> <span id="mdAddress"></span></div>
              <div><strong>Hours:</strong> <span id="mdHours"></span></div>
              <div><strong>Hub Phone:</strong> <span id="mdHphone"></span></div>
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
            Nutrition API data could not be loaded right now. Claim and food details are still shown above.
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
            Map/geocode data could not be loaded right now. Written pickup hub details are shown above.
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

<!-- Review / Update Status Modal -->
<div class="modal fade" id="reviewModal" tabindex="-1" aria-labelledby="reviewModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="admin_claims.php" id="reviewForm" class="modal-content" novalidate>
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="reviewModalLabel">Review / Update Claim Status</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div id="reviewJsErrors" class="alert alert-danger small py-2 d-none"></div>
        <input type="hidden" name="post_action" value="update_status">
        <input type="hidden" name="claim_id" id="revClaimId" value="<?php echo (int) $review_open_id; ?>">

        <div class="p-2 mb-3 rounded bg-light border small">
          <div><strong>Claim ID:</strong> #<span id="revClaimText"><?php echo (int) $review_open_id; ?></span></div>
          <div><strong>Food Item:</strong> <span id="revFoodText"><?php echo htmlspecialchars($review_food_text); ?></span></div>
          <div><strong>Claimant:</strong> <span id="revUserText"><?php echo htmlspecialchars($review_user_text); ?></span></div>
        </div>

        <div class="mb-3">
          <label for="revStatus" class="form-label fw-semibold">Update Status <span class="text-danger">*</span></label>
          <select name="new_status" id="revStatus" class="form-select" required>
            <?php foreach ($allowed_statuses as $st): ?>
              <option value="<?php echo htmlspecialchars($st); ?>" <?php echo ($review_status === $st) ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($st); ?>
              </option>
            <?php endforeach; ?>
          </select>
          <div class="form-text">Approving deducts stock. Food stays Available while stock remains, and changes to Reserved or Claimed when stock reaches 0.</div>
        </div>

        <div class="mb-2">
          <label for="revRemarks" class="form-label fw-semibold">Admin Remarks (Optional)</label>
          <textarea
            name="admin_remarks"
            id="revRemarks"
            rows="3"
            maxlength="255"
            class="form-control"
            placeholder="Optional pickup instructions or reason for approval/rejection"
          ><?php echo htmlspecialchars($review_remarks); ?></textarea>
          <div class="form-text">Maximum 255 characters.</div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary">Save Decision</button>
      </div>
    </form>
  </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="admin_claims.php" class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold text-danger" id="deleteModalLabel">Confirm Delete Claim</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="post_action" value="delete_claim">
        <input type="hidden" name="claim_id" id="delClaimId" value="">

        <p class="mb-2">Are you sure you want to permanently delete this claim record?</p>
        <div class="p-3 rounded bg-light border small">
          <div><strong>Claim ID:</strong> #<span id="delIdText"></span></div>
          <div><strong>Food Name:</strong> <span id="delFoodText"></span></div>
          <div><strong>Claimant Name:</strong> <span id="delUserText"></span></div>
        </div>
        <p class="small text-danger mt-2 mb-0">This action cannot be undone.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-danger">Confirm Delete</button>
      </div>
    </form>
  </div>
</div>

<script>
// TanPuoLin - Admin claims modals, validation, Leaflet map, and API fallback
document.addEventListener('DOMContentLoaded', function () {
  var modalMap = null;
  var modalMarker = null;
  var currentMapData = { lat: '', lng: '', hub: '', address: '', food: '' };
  var validStatuses = ['Pending', 'Approved', 'Completed', 'Rejected', 'Cancelled'];

  var mdBtnNut = document.getElementById('mdBtnNutrition');
  function fetchModalNutrition(foodName) {
    var alertBox = document.getElementById('mdNutritionAlert');
    alertBox.textContent = 'Nutrition API data could not be loaded right now. Claim and food details are still shown above.';
    alertBox.classList.add('d-none');
    mdBtnNut.disabled = true;
    mdBtnNut.textContent = 'Refreshing...';

    fetch('../api/api_nutrition.php?q=' + encodeURIComponent(foodName))
      .then(function (res) {
        if (res.status === 429) {
          alertBox.textContent = 'Please wait 2 seconds before refreshing again. Claim and food details are still shown above.';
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
          throw new Error('Empty response');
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

  // populate detail modal
  document.querySelectorAll('.btn-view').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.getElementById('mdId').textContent = this.getAttribute('data-id');
      document.getElementById('mdStatus').textContent = this.getAttribute('data-status');
      document.getElementById('mdUser').textContent = this.getAttribute('data-user');
      document.getElementById('mdEmail').textContent = this.getAttribute('data-email');
      document.getElementById('mdUphone').textContent = this.getAttribute('data-uphone') || 'Not provided';
      document.getElementById('mdCreated').textContent = this.getAttribute('data-created');
      document.getElementById('mdNotes').textContent = this.getAttribute('data-notes') || 'None';
      document.getElementById('mdRemarks').textContent = this.getAttribute('data-remarks') || 'None yet';
      document.getElementById('mdReviewer').textContent = this.getAttribute('data-reviewer') || 'Not reviewed yet';

      document.getElementById('mdFood').textContent = this.getAttribute('data-food');
      document.getElementById('mdCategory').textContent = this.getAttribute('data-category');
      document.getElementById('mdQty').textContent = this.getAttribute('data-qty');
      document.getElementById('mdStock').textContent = this.getAttribute('data-stock');
      document.getElementById('mdPickup').textContent = this.getAttribute('data-pickup');
      document.getElementById('mdExpiry').textContent = this.getAttribute('data-expiry');
      document.getElementById('mdHub').textContent = this.getAttribute('data-hub');
      document.getElementById('mdAddress').textContent = this.getAttribute('data-address') || 'Not specified';
      document.getElementById('mdHours').textContent = this.getAttribute('data-hours') || 'Not specified';
      document.getElementById('mdHphone').textContent = this.getAttribute('data-hphone') || 'Not specified';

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

  // initialize or resize map when modal opens
  document.getElementById('detailModal').addEventListener('shown.bs.modal', function () {
    var mapAlert = document.getElementById('mdMapAlert');
    var mapBox = document.getElementById('modalMap');

    if (currentMapData.lat !== '' && currentMapData.lng !== '' && !isNaN(currentMapData.lat) && !isNaN(currentMapData.lng)) {
      showModalPin(parseFloat(currentMapData.lat), parseFloat(currentMapData.lng), currentMapData.hub, currentMapData.address);
    } else if (currentMapData.address !== '') {
      fetch('../api/api_geocode.php?address=' + encodeURIComponent(currentMapData.address))
        .then(function (res) {
          if (!res.ok) {
            throw new Error('Geocode failed');
          }
          return res.json();
        })
        .then(function (data) {
          var gLat = data.latitude !== undefined ? data.latitude : data.lat;
          var gLng = data.longitude !== undefined ? data.longitude : (data.lon !== undefined ? data.lon : data.lng);
          if (data.success === false || data.error || gLat === undefined || gLng === undefined) {
            throw new Error('No coords');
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

  // populate review modal
  document.querySelectorAll('.btn-review').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var id = this.getAttribute('data-id');
      document.getElementById('reviewJsErrors').classList.add('d-none');
      document.getElementById('revClaimId').value = id;
      document.getElementById('revClaimText').textContent = id;
      document.getElementById('revFoodText').textContent = this.getAttribute('data-food');
      document.getElementById('revUserText').textContent = this.getAttribute('data-user');
      document.getElementById('revStatus').value = this.getAttribute('data-status');
      document.getElementById('revRemarks').value = this.getAttribute('data-remarks');
    });
  });

  // client-side validation for review form
  document.getElementById('reviewForm').addEventListener('submit', function (e) {
    var msgs = [];
    var statusVal = document.getElementById('revStatus').value;
    var remarksVal = document.getElementById('revRemarks').value;
    var errBox = document.getElementById('reviewJsErrors');

    if (validStatuses.indexOf(statusVal) === -1) {
      msgs.push('Please select a valid claim status.');
    }
    if (remarksVal.length > 255) {
      msgs.push('Admin remarks cannot exceed 255 characters.');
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

  // populate delete confirmation modal
  document.querySelectorAll('.btn-delete').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var id = this.getAttribute('data-id');
      document.getElementById('delClaimId').value = id;
      document.getElementById('delIdText').textContent = id;
      document.getElementById('delFoodText').textContent = this.getAttribute('data-food');
      document.getElementById('delUserText').textContent = this.getAttribute('data-user');
    });
  });

  <?php if ($review_open_id > 0 && !empty($errors)): ?>
  if (typeof bootstrap !== 'undefined') {
    var reopenReview = new bootstrap.Modal(document.getElementById('reviewModal'));
    reopenReview.show();
  }
  <?php endif; ?>
});
</script>

<?php include '../includes/footer.php'; ?>
