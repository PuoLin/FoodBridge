<?php
// TanPuoLin - Admin dashboard overview with live MySQL statistics
require_once '../db.php';
require_once '../includes/auth_check.php';

// admin access only
if (!is_logged_in()) {
    set_flash('warning', 'Please log in first to access the admin dashboard.');
    header('Location: ../login.php');
    exit;
}
if (!is_admin()) {
    set_flash('danger', 'Access denied. Admin permission is required.');
    header('Location: ../index.php');
    exit;
}

$db_warning = '';

// 1. user counts
$users_total = 0;
$users_admin = 0;
$users_regular = 0;
$res_users = mysqli_query($conn, "SELECT role, COUNT(*) AS cnt FROM users GROUP BY role");
if ($res_users) {
    while ($row = mysqli_fetch_assoc($res_users)) {
        $c = (int) $row['cnt'];
        $users_total += $c;
        if ($row['role'] === 'admin') {
            $users_admin = $c;
        } else {
            $users_regular += $c;
        }
    }
} else {
    $db_warning = 'Some dashboard statistics could not be loaded.';
}

// 2. food listing counts (treat past-expiry Available items as Expired)
$foods_total = 0;
$foods_available = 0;
$foods_reserved = 0;
$foods_claimed = 0;
$foods_expired = 0;
$sql_foods = "SELECT CASE WHEN status = 'Available' AND expiry_date < CURDATE() THEN 'Expired' ELSE status END AS eff_status,
                     COUNT(*) AS cnt
              FROM foods
              GROUP BY eff_status";
$res_foods = mysqli_query($conn, $sql_foods);
if ($res_foods) {
    while ($row = mysqli_fetch_assoc($res_foods)) {
        $c = (int) $row['cnt'];
        $foods_total += $c;
        if ($row['eff_status'] === 'Available') {
            $foods_available = $c;
        } elseif ($row['eff_status'] === 'Reserved') {
            $foods_reserved = $c;
        } elseif ($row['eff_status'] === 'Claimed') {
            $foods_claimed = $c;
        } elseif ($row['eff_status'] === 'Expired') {
            $foods_expired = $c;
        }
    }
} else {
    $db_warning = 'Some dashboard statistics could not be loaded.';
}

// 3. claim counts
$claims_total = 0;
$claims_pending = 0;
$claims_approved = 0;
$claims_completed = 0;
$res_claims = mysqli_query($conn, "SELECT status, COUNT(*) AS cnt FROM claims GROUP BY status");
if ($res_claims) {
    while ($row = mysqli_fetch_assoc($res_claims)) {
        $c = (int) $row['cnt'];
        $claims_total += $c;
        if ($row['status'] === 'Pending') {
            $claims_pending = $c;
        } elseif ($row['status'] === 'Approved') {
            $claims_approved = $c;
        } elseif ($row['status'] === 'Completed') {
            $claims_completed = $c;
        }
    }
} else {
    $db_warning = 'Some dashboard statistics could not be loaded.';
}

// 4. community hub and event counts
$hubs_total = 0;
$hubs_open = 0;
$res_hubs = mysqli_query($conn, "SELECT status, COUNT(*) AS cnt FROM hubs GROUP BY status");
if ($res_hubs) {
    while ($row = mysqli_fetch_assoc($res_hubs)) {
        $c = (int) $row['cnt'];
        $hubs_total += $c;
        if ($row['status'] === 'Open') {
            $hubs_open = $c;
        }
    }
} else {
    $db_warning = 'Some dashboard statistics could not be loaded.';
}

$events_total = 0;
$events_open = 0;
$res_events = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total_cnt,
            SUM(CASE WHEN status = 'Open' AND event_date >= CURDATE() THEN 1 ELSE 0 END) AS open_cnt
     FROM events"
);
if ($res_events && ($erow = mysqli_fetch_assoc($res_events))) {
    $events_total = (int) $erow['total_cnt'];
    $events_open = (int) ($erow['open_cnt'] ?? 0);
} else {
    $db_warning = 'Some dashboard statistics could not be loaded.';
}

$volunteers_total = 0;
$res_vol = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM event_volunteers");
if ($res_vol && ($vrow = mysqli_fetch_assoc($res_vol))) {
    $volunteers_total = (int) $vrow['cnt'];
}

// latest 5 pending claims
$pending_claims = [];
$sql_pending = "SELECT c.claim_id, c.requested_qty, c.pickup_date, c.created_at,
                       f.food_name, f.unit, u.full_name, h.hub_name
                FROM claims c
                JOIN foods f ON c.food_id = f.food_id
                JOIN users u ON c.user_id = u.user_id
                LEFT JOIN hubs h ON f.hub_id = h.hub_id
                WHERE c.status = 'Pending'
                ORDER BY c.created_at DESC, c.claim_id DESC
                LIMIT 5";
$res_pending = mysqli_query($conn, $sql_pending);
if ($res_pending) {
    while ($row = mysqli_fetch_assoc($res_pending)) {
        $pending_claims[] = $row;
    }
}

// latest 5 food listings
$latest_foods = [];
$sql_lfoods = "SELECT food_id, food_name, category, quantity, unit, expiry_date,
                      CASE WHEN status = 'Available' AND expiry_date < CURDATE() THEN 'Expired' ELSE status END AS status
               FROM foods
               ORDER BY created_at DESC, food_id DESC
               LIMIT 5";
$res_lfoods = mysqli_query($conn, $sql_lfoods);
if ($res_lfoods) {
    while ($row = mysqli_fetch_assoc($res_lfoods)) {
        $latest_foods[] = $row;
    }
}

// upcoming 5 community events
$upcoming_events = [];
$sql_uevents = "SELECT event_id, title, event_date, start_time, location_name, city, status
                FROM events
                WHERE event_date >= CURDATE()
                ORDER BY event_date ASC, start_time ASC
                LIMIT 5";
$res_uevents = mysqli_query($conn, $sql_uevents);
if ($res_uevents) {
    while ($row = mysqli_fetch_assoc($res_uevents)) {
        $upcoming_events[] = $row;
    }
}

$pageTitle = 'Admin Dashboard — FoodBridge';
$activeNav = 'admin';
$useLeaflet = false;
include '../includes/navbar.php';
?>

<!-- SDG mission header -->
<div class="sdg-banner p-3 p-md-4 mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
      <span class="badge bg-success mb-2">UN SDG 2: Zero Hunger &bull; UN SDG 12: Responsible Consumption</span>
      <h1 class="h3 fw-bold mb-1">FoodBridge Admin Dashboard</h1>
      <p class="text-muted-fb mb-0">
        Welcome, <strong><?php echo htmlspecialchars(current_user_name()); ?></strong>. Monitor surplus food rescue, review community claims, and coordinate local hubs &amp; events.
      </p>
    </div>
    <div>
      <a href="../claims/admin_claims.php" class="btn btn-primary">
        <i class="bi bi-clipboard-check me-1"></i>Review Claims (<?php echo $claims_pending; ?> Pending)
      </a>
    </div>
  </div>
</div>

<?php if ($db_warning !== ''): ?>
  <div class="alert alert-warning" role="alert">
    <i class="bi bi-exclamation-triangle me-1"></i><?php echo htmlspecialchars($db_warning); ?>
  </div>
<?php endif; ?>

<!-- Live summary stat cards -->
<div class="row g-3 mb-4">
  <!-- Users card -->
  <div class="col-sm-6 col-xl-3">
    <div class="stat-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-1">
        <span class="small fw-semibold text-muted-fb">Total Users</span>
        <i class="bi bi-people-fill text-success fs-5"></i>
      </div>
      <div class="h2 fw-bold mb-2"><?php echo $users_total; ?></div>
      <div class="small text-muted-fb">
        <span class="me-2"><strong><?php echo $users_admin; ?></strong> Admins</span>
        <span>&bull; <strong><?php echo $users_regular; ?></strong> Regular Users</span>
      </div>
    </div>
  </div>

  <!-- Food listings card -->
  <div class="col-sm-6 col-xl-3">
    <div class="stat-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-1">
        <span class="small fw-semibold text-muted-fb">Food Listings</span>
        <i class="bi bi-basket2-fill text-success fs-5"></i>
      </div>
      <div class="h2 fw-bold mb-2"><?php echo $foods_total; ?></div>
      <div class="small text-muted-fb">
        <span class="text-success fw-semibold"><?php echo $foods_available; ?> Available</span> &bull;
        <span><?php echo $foods_reserved; ?> Reserved</span><br>
        <span><?php echo $foods_claimed; ?> Claimed</span> &bull;
        <span class="text-danger"><?php echo $foods_expired; ?> Expired</span>
      </div>
    </div>
  </div>

  <!-- Food claims card -->
  <div class="col-sm-6 col-xl-3">
    <div class="stat-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-1">
        <span class="small fw-semibold text-muted-fb">Food Claims</span>
        <i class="bi bi-card-checklist text-success fs-5"></i>
      </div>
      <div class="h2 fw-bold mb-2"><?php echo $claims_total; ?></div>
      <div class="small text-muted-fb">
        <span class="text-warning-emphasis fw-semibold"><?php echo $claims_pending; ?> Pending</span> &bull;
        <span class="text-success"><?php echo $claims_approved; ?> Approved</span><br>
        <span class="text-primary"><?php echo $claims_completed; ?> Completed (Collected)</span>
      </div>
    </div>
  </div>

  <!-- Hubs & events card -->
  <div class="col-sm-6 col-xl-3">
    <div class="stat-card p-3 h-100">
      <div class="d-flex justify-content-between align-items-center mb-1">
        <span class="small fw-semibold text-muted-fb">Hubs &amp; Events</span>
        <i class="bi bi-geo-alt-fill text-success fs-5"></i>
      </div>
      <div class="h2 fw-bold mb-2"><?php echo $hubs_total; ?> Hubs / <?php echo $events_total; ?> Events</div>
      <div class="small text-muted-fb">
        <span><strong><?php echo $hubs_open; ?></strong> Open Hubs</span> &bull;
        <span><strong><?php echo $events_open; ?></strong> Open Events</span><br>
        <span><strong><?php echo $volunteers_total; ?></strong> Volunteer Sign-ups</span>
      </div>
    </div>
  </div>
</div>

<!-- Quick links section -->
<h2 class="h5 fw-bold mb-3">Module Quick Links</h2>
<div class="row g-3 mb-4">
  <div class="col-sm-6 col-lg-3">
    <div class="card card-fb p-3 h-100">
      <h3 class="h6 fw-bold mb-1"><i class="bi bi-basket2 me-1 text-success"></i>Food Listings</h3>
      <p class="small text-muted-fb mb-3">View donated surplus food items or add new listings.</p>
      <div class="mt-auto d-flex gap-2">
        <a href="../foods/index.php" class="btn btn-outline-primary btn-sm">All Foods</a>
        <a href="../foods/add.php" class="btn btn-primary btn-sm">Add Food</a>
      </div>
    </div>
  </div>

  <div class="col-sm-6 col-lg-3">
    <div class="card card-fb p-3 h-100">
      <h3 class="h6 fw-bold mb-1"><i class="bi bi-clipboard-check me-1 text-success"></i>Food Claims</h3>
      <p class="small text-muted-fb mb-3">Approve, complete, or manage community food requests.</p>
      <div class="mt-auto d-flex gap-2">
        <a href="../claims/admin_claims.php" class="btn btn-primary btn-sm">Manage Claims</a>
        <a href="../claims/request.php" class="btn btn-outline-primary btn-sm">New Claim</a>
      </div>
    </div>
  </div>

  <div class="col-sm-6 col-lg-3">
    <div class="card card-fb p-3 h-100">
      <h3 class="h6 fw-bold mb-1"><i class="bi bi-building me-1 text-success"></i>Community Hubs</h3>
      <p class="small text-muted-fb mb-3">Manage local pantry drop-off and collection locations.</p>
      <div class="mt-auto d-flex gap-2">
        <a href="../hubs/index.php" class="btn btn-outline-primary btn-sm">All Hubs</a>
        <a href="../hubs/add.php" class="btn btn-primary btn-sm">Add Hub</a>
      </div>
    </div>
  </div>

  <div class="col-sm-6 col-lg-3">
    <div class="card card-fb p-3 h-100">
      <h3 class="h6 fw-bold mb-1"><i class="bi bi-calendar-event me-1 text-success"></i>Community Events</h3>
      <p class="small text-muted-fb mb-3">Coordinate free-food drives and volunteer activities.</p>
      <div class="mt-auto d-flex gap-2">
        <a href="../events/index.php" class="btn btn-outline-primary btn-sm">All Events</a>
        <a href="../events/add.php" class="btn btn-primary btn-sm">Add Event</a>
      </div>
    </div>
  </div>
</div>

<!-- Latest 5 pending claims -->
<div class="card card-fb mb-4 overflow-hidden">
  <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
    <h2 class="h6 fw-bold mb-0">Latest Pending Food Claims</h2>
    <a href="../claims/admin_claims.php?status=Pending" class="btn btn-outline-primary btn-sm">Review All Pending</a>
  </div>

  <?php if (empty($pending_claims)): ?>
    <div class="p-4 text-center text-muted-fb small">
      No pending claims right now. All submitted claims have been reviewed.
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th class="ps-3">Claim ID</th>
            <th>Food Item</th>
            <th>Claimant</th>
            <th>Requested Qty</th>
            <th>Pickup Hub</th>
            <th>Pickup Date</th>
            <th class="text-end pe-3">Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($pending_claims as $pc): ?>
            <tr>
              <td class="ps-3 fw-semibold">#<?php echo (int) $pc['claim_id']; ?></td>
              <td><?php echo htmlspecialchars($pc['food_name']); ?></td>
              <td><?php echo htmlspecialchars($pc['full_name']); ?></td>
              <td><?php echo (int) $pc['requested_qty'] . ' ' . htmlspecialchars($pc['unit']); ?></td>
              <td><?php echo htmlspecialchars($pc['hub_name'] ?? 'Direct Donor Pickup'); ?></td>
              <td><?php echo htmlspecialchars($pc['pickup_date']); ?></td>
              <td class="text-end pe-3">
                <a href="../claims/admin_claims.php?status=Pending" class="btn btn-primary btn-sm">Review</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<!-- Latest food listings & upcoming events snapshot -->
<div class="row g-4">
  <div class="col-lg-6">
    <div class="card card-fb h-100 overflow-hidden">
      <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
        <h2 class="h6 fw-bold mb-0">Latest Food Listings</h2>
        <a href="../foods/index.php" class="small text-decoration-none fw-semibold">View All</a>
      </div>
      <?php if (empty($latest_foods)): ?>
        <div class="p-4 text-center text-muted-fb small">No food listings recorded yet.</div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th class="ps-3">Food</th>
                <th>Qty</th>
                <th>Expiry</th>
                <th class="pe-3">Status</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($latest_foods as $lf): ?>
                <tr>
                  <td class="ps-3">
                    <div class="fw-semibold"><?php echo htmlspecialchars($lf['food_name']); ?></div>
                    <div class="small text-muted-fb"><?php echo htmlspecialchars($lf['category']); ?></div>
                  </td>
                  <td><?php echo (int) $lf['quantity'] . ' ' . htmlspecialchars($lf['unit']); ?></td>
                  <td><?php echo htmlspecialchars($lf['expiry_date']); ?></td>
                  <td class="pe-3">
                    <span class="badge <?php echo status_badge_class($lf['status']); ?>">
                      <?php echo htmlspecialchars($lf['status']); ?>
                    </span>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card card-fb h-100 overflow-hidden">
      <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
        <h2 class="h6 fw-bold mb-0">Upcoming Community Events</h2>
        <a href="../events/index.php" class="small text-decoration-none fw-semibold">View All</a>
      </div>
      <?php if (empty($upcoming_events)): ?>
        <div class="p-4 text-center text-muted-fb small">No community events scheduled yet.</div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th class="ps-3">Event</th>
                <th>Date</th>
                <th>City</th>
                <th class="pe-3">Status</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($upcoming_events as $ev): ?>
                <tr>
                  <td class="ps-3">
                    <div class="fw-semibold">
                      <a href="../events/detail.php?id=<?php echo (int) $ev['event_id']; ?>" class="text-decoration-none">
                        <?php echo htmlspecialchars($ev['title']); ?>
                      </a>
                    </div>
                    <div class="small text-muted-fb"><?php echo htmlspecialchars($ev['location_name']); ?></div>
                  </td>
                  <td><?php echo htmlspecialchars($ev['event_date']); ?></td>
                  <td><?php echo htmlspecialchars($ev['city']); ?></td>
                  <td class="pe-3">
                    <span class="badge <?php echo status_badge_class($ev['status']); ?>">
                      <?php echo htmlspecialchars($ev['status']); ?>
                    </span>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php include '../includes/footer.php'; ?>
