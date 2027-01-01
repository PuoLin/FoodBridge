<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/event_save.php';

// Admin only 
require_admin();

$errors = [];
$event = [
    'title'          => '',
    'description'    => '',
    'event_date'     => '',
    'start_time'     => '',
    'end_time'       => '',
    'location_name'  => '',
    'address'        => '',
    'city'           => '',
    'latitude'       => '',
    'longitude'      => '',
    'max_volunteers' => '20',
    'hub_id'         => '',
    'status'         => 'Open',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_event_csrf('add.php');
    $event = read_event_form();
    $errors = check_event_form($event, $conn);

    if (count($errors) === 0) {
        $lat = $event['latitude'] === '' ? null : (float) $event['latitude'];
        $lng = $event['longitude'] === '' ? null : (float) $event['longitude'];
        $maxVol = (int) $event['max_volunteers'];
        $hubId = $event['hub_id'] === '' ? null : (int) $event['hub_id'];
        $createdBy = current_user_id();

        $stmt = mysqli_prepare($conn, "
            INSERT INTO events
            (title, description, event_date, start_time, end_time, location_name, address, city,
             latitude, longitude, max_volunteers, hub_id, status, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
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
            $createdBy
        );

        if (mysqli_stmt_execute($stmt)) {
            $newId = mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);
            set_flash('success', 'Community event added successfully.');
            header('Location: detail.php?id=' . $newId);
            exit;
        }

        mysqli_stmt_close($stmt);
        $errors[] = 'Failed to save event. Please try again.';
    }
}

$pageTitle = 'Add Event — FoodBridge';
$activeNav = 'events';
$useLeaflet = true;
$buttonText = 'Add Event';
$cancelUrl = 'index.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<p class="mb-3">
  <a href="index.php" class="text-decoration-none fw-semibold">
    <i class="bi bi-arrow-left me-1"></i>Back to Community Events
  </a>
</p>

<div class="card card-fb p-4 p-md-5 mb-4">
  <h1 class="h4 fw-bold mb-4">Add Community Event</h1>
  <?php include __DIR__ . '/event_form.php'; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
