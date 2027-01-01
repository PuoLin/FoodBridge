<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/event_save.php';

// Admin-only page
require_admin();

$id = (int) ($_GET['id'] ?? 0);
$stmt = mysqli_prepare($conn, "SELECT * FROM events WHERE event_id = ?");
mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$event = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$event) {
    set_flash('warning', 'Event not found.');
    header('Location: ' . base_url('events/index.php'));
    exit;
}

// Convert numeric/null fields to strings for form display
$event['max_volunteers'] = (string) $event['max_volunteers'];
$event['hub_id'] = $event['hub_id'] === null ? '' : (string) $event['hub_id'];
$event['latitude'] = $event['latitude'] === null ? '' : (string) $event['latitude'];
$event['longitude'] = $event['longitude'] === null ? '' : (string) $event['longitude'];

$savedTitle = $event['title'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_event_csrf('edit.php?id=' . $id);
    // 1. Delete Event (confirmed via Bootstrap modal)
    if (isset($_POST['delete_event'])) {
        $stmt = mysqli_prepare($conn, "DELETE FROM events WHERE event_id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        set_flash('success', 'Community event deleted.');
        header('Location: ' . base_url('events/index.php'));
        exit;
    }

    // 2. Save Updated Event
    $event = read_event_form();
    $errors = check_event_form($event, $conn, $id);

    if (count($errors) === 0) {
        $lat = $event['latitude'] === '' ? null : (float) $event['latitude'];
        $lng = $event['longitude'] === '' ? null : (float) $event['longitude'];
        $maxVol = (int) $event['max_volunteers'];
        $hubId = $event['hub_id'] === '' ? null : (int) $event['hub_id'];

        $stmt = mysqli_prepare($conn, "
            UPDATE events SET
                title = ?, description = ?, event_date = ?, start_time = ?, end_time = ?,
                location_name = ?, address = ?, city = ?, latitude = ?, longitude = ?,
                max_volunteers = ?, hub_id = ?, status = ?
            WHERE event_id = ?
        ");
        mysqli_stmt_bind_param(
            $stmt,
            'ssssssssddiisi',
            $event['title'],
            $event['description'],
            $event['event_date'],
            $event['start_time'],
            $event['end_time'],
            $event['location_name'],
            $event['address'],
            $event['city'],
            $lat,
            $lng,
            $maxVol,
            $hubId,
            $event['status'],
            $id
        );

        if (mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            set_flash('success', 'Event updated successfully.');
            header('Location: detail.php?id=' . $id);
            exit;
        }

        mysqli_stmt_close($stmt);
        $errors[] = 'Failed to update event. Please try again.';
    }
}

$pageTitle = 'Edit Event — FoodBridge';
$activeNav = 'events';
$useLeaflet = true;
$buttonText = 'Save Changes';
$cancelUrl = 'detail.php?id=' . $id;
require_once __DIR__ . '/../includes/navbar.php';
?>

<p class="mb-3">
  <a href="detail.php?id=<?= (int) $id ?>" class="text-decoration-none fw-semibold">
    <i class="bi bi-arrow-left me-1"></i>Back to Event Details
  </a>
</p>

<!-- Main Edit Event Form Card -->
<div class="card card-fb p-4 p-md-5 mb-4">
  <div class="d-flex flex-wrap align-items-center gap-2 mb-4">
    <h1 class="h4 fw-bold mb-0">Edit Event: <?= e($savedTitle) ?></h1>
    <span class="badge bg-light text-muted-fb border">Event Management</span>
  </div>
  <?php include __DIR__ . '/event_form.php'; ?>
</div>

<!-- Delete This Event Card -->
<div class="card card-fb p-4 mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
      <h2 class="h6 fw-bold mb-1">Delete This Event</h2>
      <p class="small text-muted-fb mb-0">
        Deleting this event will also remove all volunteer sign-ups linked to it. This cannot be undone.
      </p>
    </div>
    <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#deleteEventModal">
      Delete Event
    </button>
  </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteEventModal" tabindex="-1" aria-labelledby="deleteEventTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h3 class="modal-title h5" id="deleteEventTitle">Delete <?= e($savedTitle) ?>?</h3>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        Are you sure you want to permanently delete <strong><?= e($savedTitle) ?></strong> and all its volunteer records? This cannot be undone.
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Cancel</button>
        <form method="post">
          <input type="hidden" name="csrf_token" value="<?= e(event_csrf_token()) ?>">
          <button type="submit" name="delete_event" value="1" class="btn btn-danger">Yes, Delete Event</button>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
