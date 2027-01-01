<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/event_save.php';

$id = (int) ($_GET['id'] ?? 0);

// Load event details
$stmt = mysqli_prepare($conn, "
    SELECT e.*, h.hub_name, (e.event_date < CURDATE()) AS is_past
    FROM events e
    LEFT JOIN hubs h ON e.hub_id = h.hub_id
    WHERE e.event_id = ?
");
mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$event = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$event) {
    set_flash('warning', 'Event not found.');
    header('Location: ' . base_url('events/index.php'));
    exit;
}

// Count current volunteers for this event
$stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS total FROM event_volunteers WHERE event_id = ?");
mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$volCount = (int) mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['total'];
mysqli_stmt_close($stmt);

//Join & Withdraw POST requests
$volunteerRoles = [
    'General Helper',
    'Food Packing',
    'Food Distribution',
    'Transport & Delivery',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_login();
    check_event_csrf('detail.php?id=' . $id);
    $action = $_POST['action'] ?? '';
    $uid = current_user_id();

    if ($action === 'join') {
        $roleNote = trim($_POST['role_note'] ?? 'General Helper');
        if ($roleNote === '' || strlen($roleNote) > 100) {
            $roleNote = 'General Helper';
        }

        // lock event row so two users cannot overbook at same time
        mysqli_begin_transaction($conn);
        try {
            $lockStmt = mysqli_prepare($conn, "
                SELECT status, max_volunteers, (event_date < CURDATE()) AS is_past
                FROM events
                WHERE event_id = ?
                FOR UPDATE
            ");
            mysqli_stmt_bind_param($lockStmt, 'i', $id);
            mysqli_stmt_execute($lockStmt);
            $lockedEvent = mysqli_fetch_assoc(mysqli_stmt_get_result($lockStmt));
            mysqli_stmt_close($lockStmt);

            if (!$lockedEvent) {
                mysqli_rollback($conn);
                set_flash('warning', 'Event not found.');
                header('Location: ' . base_url('events/index.php'));
                exit;
            }

            if ((int) $lockedEvent['is_past'] === 1) {
                mysqli_rollback($conn);
                set_flash('warning', 'Volunteer sign-up is closed for past events.');
                header('Location: detail.php?id=' . $id);
                exit;
            }

            if ($lockedEvent['status'] === 'Cancelled' || $lockedEvent['status'] === 'Completed') {
                mysqli_rollback($conn);
                set_flash('warning', 'Volunteer sign-up is closed for this event.');
                header('Location: detail.php?id=' . $id);
                exit;
            }

            // check duplicate join
            $dupStmt = mysqli_prepare($conn, "SELECT volunteer_id FROM event_volunteers WHERE event_id = ? AND user_id = ?");
            mysqli_stmt_bind_param($dupStmt, 'ii', $id, $uid);
            mysqli_stmt_execute($dupStmt);
            $already = mysqli_fetch_assoc(mysqli_stmt_get_result($dupStmt));
            mysqli_stmt_close($dupStmt);

            if ($already) {
                mysqli_rollback($conn);
                set_flash('warning', 'You have already joined this event as a volunteer.');
                header('Location: detail.php?id=' . $id);
                exit;
            }

            // count volunteers again inside lock
            $cntStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS total FROM event_volunteers WHERE event_id = ?");
            mysqli_stmt_bind_param($cntStmt, 'i', $id);
            mysqli_stmt_execute($cntStmt);
            $currentVols = (int) mysqli_fetch_assoc(mysqli_stmt_get_result($cntStmt))['total'];
            mysqli_stmt_close($cntStmt);

            if ($currentVols >= (int) $lockedEvent['max_volunteers'] || $lockedEvent['status'] === 'Full') {
                mysqli_rollback($conn);
                set_flash('warning', 'This event has already reached its maximum volunteer capacity.');
                header('Location: detail.php?id=' . $id);
                exit;
            }

            $insStmt = mysqli_prepare($conn, "INSERT INTO event_volunteers (event_id, user_id, role_note) VALUES (?, ?, ?)");
            mysqli_stmt_bind_param($insStmt, 'iis', $id, $uid, $roleNote);
            mysqli_stmt_execute($insStmt);
            mysqli_stmt_close($insStmt);

            if ($currentVols + 1 >= (int) $lockedEvent['max_volunteers'] && $lockedEvent['status'] === 'Open') {
                $upStmt = mysqli_prepare($conn, "UPDATE events SET status = 'Full' WHERE event_id = ?");
                mysqli_stmt_bind_param($upStmt, 'i', $id);
                mysqli_stmt_execute($upStmt);
                mysqli_stmt_close($upStmt);
            }

            mysqli_commit($conn);
            set_flash('success', 'Thank you! You are now registered as a volunteer.');
        } catch (mysqli_sql_exception $ex) {
            mysqli_rollback($conn);
            set_flash('danger', 'Could not register right now. Please try again.');
        }

        header('Location: detail.php?id=' . $id);
        exit;
    }

    if ($action === 'withdraw') {
        mysqli_begin_transaction($conn);
        try {
            $lockStmt = mysqli_prepare($conn, "
                SELECT status, max_volunteers, (event_date < CURDATE()) AS is_past
                FROM events
                WHERE event_id = ?
                FOR UPDATE
            ");
            mysqli_stmt_bind_param($lockStmt, 'i', $id);
            mysqli_stmt_execute($lockStmt);
            $lockedEvent = mysqli_fetch_assoc(mysqli_stmt_get_result($lockStmt));
            mysqli_stmt_close($lockStmt);

            if (!$lockedEvent || (int) $lockedEvent['is_past'] === 1 || $lockedEvent['status'] === 'Completed') {
                mysqli_rollback($conn);
                set_flash('warning', 'You cannot withdraw from a past or completed event.');
                header('Location: detail.php?id=' . $id);
                exit;
            }

            $delStmt = mysqli_prepare($conn, "DELETE FROM event_volunteers WHERE event_id = ? AND user_id = ?");
            mysqli_stmt_bind_param($delStmt, 'ii', $id, $uid);
            mysqli_stmt_execute($delStmt);
            $removed = mysqli_stmt_affected_rows($delStmt);
            mysqli_stmt_close($delStmt);

            if ($removed > 0) {
                $cntStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS total FROM event_volunteers WHERE event_id = ?");
                mysqli_stmt_bind_param($cntStmt, 'i', $id);
                mysqli_stmt_execute($cntStmt);
                $remainingVols = (int) mysqli_fetch_assoc(mysqli_stmt_get_result($cntStmt))['total'];
                mysqli_stmt_close($cntStmt);

                if ($lockedEvent['status'] === 'Full' && $remainingVols < (int) $lockedEvent['max_volunteers']) {
                    $upStmt = mysqli_prepare($conn, "UPDATE events SET status = 'Open' WHERE event_id = ?");
                    mysqli_stmt_bind_param($upStmt, 'i', $id);
                    mysqli_stmt_execute($upStmt);
                    mysqli_stmt_close($upStmt);
                }

                mysqli_commit($conn);
                set_flash('info', 'You have withdrawn from volunteering for this event.');
            } else {
                mysqli_rollback($conn);
                set_flash('warning', 'You are not currently registered for this event.');
            }
        } catch (mysqli_sql_exception $ex) {
            mysqli_rollback($conn);
            set_flash('danger', 'Could not withdraw right now. Please try again.');
        }

        header('Location: detail.php?id=' . $id);
        exit;
    }
}

// Check if the logged-in user is already volunteering
$myVolunteer = null;
if (is_logged_in()) {
    $uid = current_user_id();
    $stmt = mysqli_prepare($conn, "SELECT volunteer_id, role_note, joined_at FROM event_volunteers WHERE event_id = ? AND user_id = ?");
    mysqli_stmt_bind_param($stmt, 'ii', $id, $uid);
    mysqli_stmt_execute($stmt);
    $myVolunteer = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
}

// Admin-only: load full volunteer roster for this event
$volunteers = [];
if (is_admin()) {
    $stmt = mysqli_prepare($conn, "
        SELECT ev.volunteer_id, ev.role_note, ev.joined_at,
               u.full_name, u.email, u.phone
        FROM event_volunteers ev
        INNER JOIN users u ON ev.user_id = u.user_id
        WHERE ev.event_id = ?
        ORDER BY ev.joined_at ASC
    ");
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $volRes = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($volRes)) {
        $volunteers[] = $row;
    }
    mysqli_stmt_close($stmt);
}

$maxVol = max(1, (int) $event['max_volunteers']);
$percent = min(100, (int) round(($volCount / $maxVol) * 100));
$hasLocation = $event['latitude'] !== null && $event['longitude'] !== null;
$isPastEvent = ((int) $event['is_past'] === 1);
$shownStatus = display_event_status($event);

$pageTitle = $event['title'] . ' — FoodBridge';
$activeNav = 'events';
$useLeaflet = $hasLocation;
require_once __DIR__ . '/../includes/navbar.php';
?>

<p class="mb-3">
  <a href="index.php" class="text-decoration-none fw-semibold">
    <i class="bi bi-arrow-left me-1"></i>Back to Community Events
  </a>
</p>

<!--  Overview + Map Location -->
<div class="row g-4 mb-4">
  <div class="col-lg-6">
    <div class="card card-fb p-4 h-100 d-flex flex-column">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <span class="small fw-semibold text-muted-fb text-uppercase">Event Overview</span>
        <span class="badge <?= e(status_badge_class($shownStatus)) ?>">
          <?= e($shownStatus) ?>
        </span>
      </div>

      <h1 class="h4 fw-bold mb-2"><?= e($event['title']) ?></h1>
      <p class="text-muted-fb mb-3"><?= e($event['description']) ?></p>

      <div class="small mb-3">
        <p class="mb-2">
          <i class="bi bi-calendar3 text-primary me-2"></i>
          <?= date('d M Y', strtotime($event['event_date'])) ?>
        </p>
        <p class="mb-2">
          <i class="bi bi-clock text-primary me-2"></i>
          <?= date('g:i A', strtotime($event['start_time'])) ?> - <?= date('g:i A', strtotime($event['end_time'])) ?>
        </p>
        <p class="mb-2">
          <i class="bi bi-geo-alt text-primary me-2"></i>
          <?= e($event['location_name']) ?> &mdash; <?= e($event['address']) ?>
        </p>
        <?php if (!empty($event['hub_id']) && !empty($event['hub_name'])): ?>
          <p class="mb-2">
            <i class="bi bi-building text-primary me-2"></i>
            Linked Hub:
            <a href="<?= e(base_url('hubs/detail.php?id=' . (int) $event['hub_id'])) ?>" class="fw-semibold text-decoration-none">
              <?= e($event['hub_name']) ?>
            </a>
          </p>
        <?php endif; ?>
      </div>

      <div class="mb-3">
        <div class="d-flex justify-content-between small mb-1">
          <span class="fw-semibold">Volunteer Capacity</span>
          <span class="text-muted-fb"><?= $volCount ?> / <?= (int) $event['max_volunteers'] ?> Volunteers (<?= $percent ?>%)</span>
        </div>
        <div class="progress" style="height: 8px;">
          <div class="progress-bar bg-primary" role="progressbar" style="width: <?= $percent ?>%;"></div>
        </div>
      </div>

      <?php if (is_admin()): ?>
        <div class="mt-auto pt-2">
          <a href="edit.php?id=<?= (int) $event['event_id'] ?>" class="btn btn-accent">
            <i class="bi bi-pencil me-1"></i>Edit Event
          </a>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card card-fb p-4 h-100">
      <h2 class="h6 fw-bold mb-3">Map Location</h2>
      <?php if ($hasLocation): ?>
        <div id="eventMap" class="map-fb"></div>
      <?php else: ?>
        <div class="p-4 bg-light rounded text-muted-fb text-center">
          <i class="bi bi-geo-alt fs-3 d-block mb-2"></i>
          Map coordinates have not been added for this event yet.
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Middle Section: Volunteer Sign-Up & Withdraw -->
<div class="card card-fb p-4 mb-4">
  <h2 class="h5 fw-bold mb-1">Volunteer Sign-Up</h2>
  <p class="small text-muted-fb mb-3">Register to help sort, pack, and distribute food at this community event.</p>

  <?php if (!is_logged_in()): ?>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 bg-soft-green p-3 rounded">
      <span class="small">Please log in to join this event as a volunteer.</span>
      <a href="<?= e(base_url('login.php')) ?>" class="btn btn-primary btn-sm">Log in to Volunteer</a>
    </div>

  <?php elseif ($myVolunteer): ?>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 bg-soft-green p-3 rounded">
      <div>
        <div class="fw-semibold">
          <i class="bi bi-check-circle-fill me-1"></i>You are registered as a volunteer for this event!
        </div>
        <div class="small text-muted-fb mt-1">
          Assigned Role: <strong><?= e($myVolunteer['role_note']) ?></strong>
          &middot; Joined <?= date('d M Y', strtotime($myVolunteer['joined_at'])) ?>
        </div>
      </div>
      <?php if ($event['status'] !== 'Completed' && !$isPastEvent): ?>
        <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#withdrawModal">
          Withdraw
        </button>
      <?php endif; ?>
    </div>

  <?php elseif ($isPastEvent): ?>
    <div class="alert alert-secondary mb-0">
      Volunteer registration is closed because this event has already passed.
    </div>

  <?php elseif ($event['status'] === 'Cancelled' || $event['status'] === 'Completed'): ?>
    <div class="alert alert-secondary mb-0">
      Volunteer registration is closed because this event is <strong><?= e($event['status']) ?></strong>.
    </div>

  <?php elseif ($event['status'] === 'Full' || $volCount >= (int) $event['max_volunteers']): ?>
    <div class="alert alert-warning mb-0">
      This event is currently <strong>Full</strong> (<?= $volCount ?> / <?= (int) $event['max_volunteers'] ?> volunteers).
    </div>

  <?php else: ?>
    <form method="post" class="row g-3 align-items-end needs-validation" novalidate>
      <input type="hidden" name="csrf_token" value="<?= e(event_csrf_token()) ?>">
      <input type="hidden" name="action" value="join">
      <div class="col-md-7">
        <label for="role_note" class="form-label fw-semibold small">Preferred Role</label>
        <select class="form-select" id="role_note" name="role_note" required>
          <?php foreach ($volunteerRoles as $r): ?>
            <option value="<?= e($r) ?>"><?= e($r) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-5">
        <button type="submit" class="btn btn-primary w-100">
          <i class="bi bi-person-plus me-1"></i>Join as Volunteer
        </button>
      </div>
    </form>
  <?php endif; ?>
</div>

<!-- Registered Volunteers Table only for Admins -->
<?php if (is_admin()): ?>
  <div class="card card-fb p-4 mb-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
      <div class="d-flex align-items-center gap-2">
        <h2 class="h5 fw-bold mb-0">Registered Volunteers</h2>
        <span class="badge badge-available">
          <?= count($volunteers) ?> <?= count($volunteers) === 1 ? 'Volunteer' : 'Volunteers' ?>
        </span>
      </div>
      <span class="small text-muted-fb">Visible to administrators only</span>
    </div>

    <?php if (count($volunteers) === 0): ?>
      <p class="text-muted-fb mb-0">No volunteers have registered for this event yet.</p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>#</th>
              <th>Full Name</th>
              <th>Email</th>
              <th>Phone</th>
              <th>Role Note</th>
              <th>Joined At</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($volunteers as $i => $v): ?>
              <tr>
                <td><?= $i + 1 ?></td>
                <td class="fw-semibold"><?= e($v['full_name']) ?></td>
                <td><?= e($v['email']) ?></td>
                <td><?= e($v['phone'] ?: '-') ?></td>
                <td><?= e($v['role_note']) ?></td>
                <td><?= date('d M Y, g:i A', strtotime($v['joined_at'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<!-- Withdraw part -->
<?php if ($myVolunteer): ?>
  <div class="modal fade" id="withdrawModal" tabindex="-1" aria-labelledby="withdrawTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h3 class="modal-title h5" id="withdrawTitle">Withdraw from Volunteering?</h3>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          Are you sure you want to withdraw from <strong><?= e($event['title']) ?></strong>? Your volunteer slot will be opened for someone else.
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Keep My Spot</button>
          <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(event_csrf_token()) ?>">
            <input type="hidden" name="action" value="withdraw">
            <button type="submit" class="btn btn-danger">Yes, Withdraw</button>
          </form>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php if ($hasLocation): ?>
<script>
const eventLat = <?= (float) $event['latitude'] ?>;
const eventLng = <?= (float) $event['longitude'] ?>;
const eventPopup = <?= json_encode($event['location_name'], JSON_HEX_TAG) ?>;

document.addEventListener('DOMContentLoaded', function () {
  const map = L.map('eventMap').setView([eventLat, eventLng], 15);
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap contributors'
  }).addTo(map);
  // safe popup text
  const popupEl = document.createElement('strong');
  popupEl.textContent = eventPopup;
  L.marker([eventLat, eventLng]).addTo(map).bindPopup(popupEl).openPopup();
});
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
