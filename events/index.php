<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/event_save.php';

// Seng Ren - Community events list and filter
// get search and filter values.
$q = trim($_GET['q'] ?? '');
$city = trim($_GET['city'] ?? '');
$status = trim($_GET['status'] ?? '');
$dateFilter = $_GET['date_filter'] ?? 'upcoming';

$allowedStatuses = ['Open', 'Full', 'Completed', 'Cancelled'];
if ($status !== '' && !in_array($status, $allowedStatuses, true)) {
    $status = '';
}
if ($dateFilter !== 'all') {
    $dateFilter = 'upcoming';
}

// 2. Query matching events with volunteer count using a prepared statement
$like = '%' . $q . '%';
$sql = "
    SELECT e.*, (e.event_date < CURDATE()) AS is_past, COUNT(ev.volunteer_id) AS volunteer_count
    FROM events e
    LEFT JOIN event_volunteers ev ON e.event_id = ev.event_id
    WHERE (e.title LIKE ? OR e.location_name LIKE ? OR e.address LIKE ?)
      AND (? = '' OR e.city = ?)
";

if ($status === 'Completed') {
    $sql .= " AND (e.status = 'Completed' OR (e.status IN ('Open', 'Full') AND e.event_date < CURDATE())) ";
} elseif ($status === 'Open' || $status === 'Full') {
    $sql .= " AND e.status = ? AND e.event_date >= CURDATE() ";
} elseif ($status === 'Cancelled') {
    $sql .= " AND e.status = 'Cancelled' ";
}

if ($dateFilter === 'upcoming') {
    $sql .= " AND e.event_date >= CURDATE() ";
}

$sql .= "
    GROUP BY e.event_id
    ORDER BY e.event_date ASC, e.start_time ASC
";

$stmt = mysqli_prepare($conn, $sql);
if ($status === 'Open' || $status === 'Full') {
    mysqli_stmt_bind_param($stmt, 'ssssss', $like, $like, $like, $city, $city, $status);
} else {
    mysqli_stmt_bind_param($stmt, 'sssss', $like, $like, $like, $city, $city);
}
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

// 3. Collect events for cards and map coordinates for Leaflet pins
$events = [];
$pins = [];
while ($row = mysqli_fetch_assoc($result)) {
    $events[] = $row;
    if ($row['latitude'] !== null && $row['longitude'] !== null) {
        $pins[] = [
            'lat'  => (float) $row['latitude'],
            'lng'  => (float) $row['longitude'],
            'text' => '<strong>' . e($row['title']) . '</strong><br>'
                    . e(date('d M Y', strtotime($row['event_date']))) . ' · ' . e($row['city']) . '<br>'
                    . '<a href="detail.php?id=' . (int) $row['event_id'] . '">View details</a>',
        ];
    }
}
mysqli_stmt_close($stmt);

// 4. Load distinct cities for the city dropdown
$citiesRes = mysqli_query($conn, "SELECT DISTINCT city FROM events ORDER BY city ASC");

$pageTitle = 'Community Free-Food Events — FoodBridge';
$activeNav = 'events';
$useLeaflet = true;
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div>
    <h1 class="h3 fw-bold hero-title-fb mb-1">Community Free-Food Events</h1>
    <p class="text-muted-fb mb-0">Find local food-sharing drives in Pahang and sign up as a volunteer.</p>
  </div>
  <?php if (is_admin()): ?>
    <a href="add.php" class="btn btn-primary">
      <i class="bi bi-plus-lg me-1"></i>Add Event
    </a>
  <?php endif; ?>
</div>

<!-- Search & Filter Form -->
<form method="get" class="card card-fb p-3 mb-4">
  <div class="row g-2 align-items-center">
    <div class="col-md-5">
      <div class="input-group">
        <span class="input-group-text bg-white"><i class="bi bi-search text-muted-fb"></i></span>
        <input
          type="text"
          class="form-control"
          name="q"
          placeholder="Search event title or location..."
          value="<?= e($q) ?>"
        >
      </div>
    </div>

    <div class="col-6 col-md-2">
      <select class="form-select" name="city" aria-label="Filter by city">
        <option value="">All Cities</option>
        <?php while ($c = mysqli_fetch_assoc($citiesRes)): ?>
          <option value="<?= e($c['city']) ?>" <?= $c['city'] === $city ? 'selected' : '' ?>>
            <?= e($c['city']) ?>
          </option>
        <?php endwhile; ?>
      </select>
    </div>

    <div class="col-6 col-md-2">
      <select class="form-select" name="date_filter" aria-label="Filter by date">
        <option value="upcoming" <?= $dateFilter === 'upcoming' ? 'selected' : '' ?>>Upcoming Only</option>
        <option value="all" <?= $dateFilter === 'all' ? 'selected' : '' ?>>All Dates</option>
      </select>
    </div>

    <div class="col-md-3 d-flex gap-2">
      <button type="submit" class="btn btn-primary flex-fill">Search</button>
      <a href="index.php" class="btn btn-outline-primary">Reset</a>
    </div>
  </div>

  <!-- Status Buttons Part -->
  <div class="d-flex flex-wrap align-items-center gap-3 mt-3 pt-2 border-top">
    <span class="fw-semibold small">Status:</span>

    <div class="form-check form-check-inline mb-0">
      <input class="form-check-input" type="radio" name="status" id="status_all" value="" <?= $status === '' ? 'checked' : '' ?>>
      <label class="form-check-label small" for="status_all">All</label>
    </div>

    <?php foreach ($allowedStatuses as $st): ?>
      <div class="form-check form-check-inline mb-0">
        <input
          class="form-check-input"
          type="radio"
          name="status"
          id="status_<?= e(strtolower($st)) ?>"
          value="<?= e($st) ?>"
          <?= $status === $st ? 'checked' : '' ?>
        >
        <label class="form-check-label small" for="status_<?= e(strtolower($st)) ?>">
          <?= e($st) ?>
        </label>
      </div>
    <?php endforeach; ?>
  </div>
</form>

<!-- Interactive Leaflet Map -->
<div id="eventsMap" class="map-fb mb-4"></div>

<!-- Event Cards Grid -->
<?php if (count($events) === 0): ?>
  <div class="card card-fb p-4 text-center text-muted-fb">
    No community events match your search. Try another keyword or click <strong>Reset</strong>.
  </div>
<?php else: ?>
  <div class="row g-3 mb-4">
    <?php foreach ($events as $event): ?>
      <?php
        $volCount = (int) $event['volunteer_count'];
        $maxVol = max(1, (int) $event['max_volunteers']);
        $percent = min(100, (int) round(($volCount / $maxVol) * 100));
        $shownStatus = display_event_status($event);
      ?>
      <div class="col-md-6">
        <div class="card card-fb card-fb-hover p-4 h-100 d-flex flex-column">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <span class="badge <?= e(status_badge_class($shownStatus)) ?>">
              <?= e($shownStatus) ?>
            </span>
            <span class="small text-muted-fb">
              <i class="bi bi-calendar3 me-1"></i><?= date('d M Y', strtotime($event['event_date'])) ?>
            </span>
          </div>

          <h2 class="h5 fw-bold mb-2"><?= e($event['title']) ?></h2>

          <p class="small text-muted-fb mb-1">
            <i class="bi bi-geo-alt me-1"></i><?= e($event['location_name']) ?>, <?= e($event['city']) ?>
          </p>
          <p class="small text-muted-fb mb-2">
            <i class="bi bi-clock me-1"></i>
            <?= date('g:i A', strtotime($event['start_time'])) ?> - <?= date('g:i A', strtotime($event['end_time'])) ?>
          </p>

          <p class="small mb-3"><?= e($event['description']) ?></p>

          <div class="mb-3">
            <div class="d-flex justify-content-between small text-muted-fb mb-1">
              <span><?= $volCount ?> / <?= (int) $event['max_volunteers'] ?> Volunteers</span>
              <span><?= $percent ?>%</span>
            </div>
            <div class="progress" style="height: 8px;">
              <div
                class="progress-bar bg-primary"
                role="progressbar"
                style="width: <?= $percent ?>%;"
                aria-valuenow="<?= $percent ?>"
                aria-valuemin="0"
                aria-valuemax="100"
              ></div>
            </div>
          </div>

          <div class="d-flex flex-wrap gap-2 mt-auto">
            <a href="detail.php?id=<?= (int) $event['event_id'] ?>" class="btn btn-primary btn-sm">
              View Details &amp; Join
            </a>
            <?php if (is_admin()): ?>
              <a href="edit.php?id=<?= (int) $event['event_id'] ?>" class="btn btn-accent btn-sm">
                Edit
              </a>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<script>
const eventPins = <?= json_encode($pins, JSON_HEX_TAG) ?>;

document.addEventListener('DOMContentLoaded', function () {
  const map = L.map('eventsMap').setView([3.68, 103.35], 9);
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap contributors'
  }).addTo(map);

  const bounds = [];
  eventPins.forEach(function (pin) {
    L.marker([pin.lat, pin.lng]).addTo(map).bindPopup(pin.text);
    bounds.push([pin.lat, pin.lng]);
  });

  if (bounds.length > 0) {
    map.fitBounds(bounds, { padding: [40, 40], maxZoom: 13 });
  }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
