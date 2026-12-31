<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/auth_check.php';

// 1. Ambil carian dari URL, contoh: hubs/index.php?q=pekan&status=Open
$q = trim($_GET['q'] ?? '');
$city = $_GET['city'] ?? '';
$status = $_GET['status'] ?? '';

// 2. Cari dalam database. Kalau city atau status kosong, filter itu tak digunakan
$like = '%' . $q . '%';
$stmt = mysqli_prepare($conn, "SELECT * FROM hubs
    WHERE (hub_name LIKE ? OR address LIKE ?)
    AND (? = '' OR city = ?)
    AND (? = '' OR status = ?)
    ORDER BY hub_name");
mysqli_stmt_bind_param($stmt, 'ssssss', $like, $like, $city, $city, $status, $status);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

// 3. Simpan hubs untuk kad, dan lokasi untuk pin map
$hubs = [];
$pins = [];
while ($row = mysqli_fetch_assoc($result)) {
    $hubs[] = $row;
    if ($row['latitude'] !== null && $row['longitude'] !== null) {
        $pins[] = [
            'lat' => (float) $row['latitude'],
            'lng' => (float) $row['longitude'],
            'text' => '<strong>' . e($row['hub_name']) . '</strong><br><a href="detail.php?id=' . $row['hub_id'] . '">View details</a>',
        ];
    }
}

// 4. Senarai bandar untuk dropdown
$cities = mysqli_query($conn, "SELECT DISTINCT city FROM hubs ORDER BY city");

$pageTitle = 'Community Hubs — FoodBridge';
$activeNav = 'hubs';
$useLeaflet = true;
include __DIR__ . '/../includes/navbar.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
  <div>
    <h1 class="h3 fw-bold mb-1">Community Hubs</h1>
    <p class="text-muted-fb mb-2">Places where you can drop off or collect surplus food.</p>
  </div>
  <?php if (is_admin()): ?>
    <a href="add.php" class="btn btn-primary mb-2">Add hub</a>
  <?php endif; ?>
</div>

<!-- Borang carian guna GET, supaya carian nampak dalam URL -->
<form method="get" class="card-fb p-3 mb-4">
  <div class="row g-2 align-items-end">
    <div class="col-md-5">
      <label for="q" class="form-label">Search</label>
      <input type="text" class="form-control" id="q" name="q" placeholder="Hub name or address" value="<?= e($q) ?>">
    </div>
    <div class="col-md-3">
      <label for="city" class="form-label">City</label>
      <select class="form-select" id="city" name="city">
        <option value="">All cities</option>
        <?php while ($row = mysqli_fetch_assoc($cities)): ?>
          <option value="<?= e($row['city']) ?>" <?= $row['city'] == $city ? 'selected' : '' ?>><?= e($row['city']) ?></option>
        <?php endwhile; ?>
      </select>
    </div>
    <div class="col-md-2">
      <label for="status" class="form-label">Status</label>
      <select class="form-select" id="status" name="status">
        <option value="">All</option>
        <option value="Open" <?= $status == 'Open' ? 'selected' : '' ?>>Open</option>
        <option value="Closed" <?= $status == 'Closed' ? 'selected' : '' ?>>Closed</option>
      </select>
    </div>
    <div class="col-md-2 d-flex gap-2">
      <button type="submit" class="btn btn-primary flex-fill">Search</button>
      <a href="index.php" class="btn btn-outline-primary">Reset</a>
    </div>
  </div>
</form>

<div id="map" class="map-fb mb-4"></div>

<div class="row">
  <?php if (count($hubs) == 0): ?>
    <p class="text-muted-fb">No hubs match your search. Try another word or press Reset.</p>
  <?php endif; ?>

  <?php foreach ($hubs as $hub): ?>
    <div class="col-md-6 mb-3">
      <div class="card-fb p-4 h-100">
        <div class="d-flex justify-content-between align-items-start gap-2">
          <h2 class="h5 fw-bold"><?= e($hub['hub_name']) ?></h2>
          <span class="badge <?= status_badge_class($hub['status']) ?>"><?= e($hub['status']) ?></span>
        </div>
        <p class="mb-1"><i class="bi bi-geo-alt me-2"></i><?= e($hub['address']) ?></p>
        <p class="mb-3"><i class="bi bi-clock me-2"></i><?= e($hub['operating_hours']) ?></p>
        <a href="detail.php?id=<?= $hub['hub_id'] ?>" class="btn btn-outline-primary btn-sm">View details</a>
        <?php if (is_admin()): ?>
          <a href="edit.php?id=<?= $hub['hub_id'] ?>" class="btn btn-accent btn-sm">Edit</a>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<script>
// Data pin dari PHP dihantar ke JavaScript
const pins = <?= json_encode($pins, JSON_HEX_TAG) ?>;

// Tunggu page siap dimuat, sebab Leaflet dimuat dalam footer.php
document.addEventListener('DOMContentLoaded', function () {
  const map = L.map('map').setView([3.8, 103.3], 8);
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap contributors'
  }).addTo(map);

  const points = [];
  pins.forEach(function (pin) {
    L.marker([pin.lat, pin.lng]).addTo(map).bindPopup(pin.text);
    points.push([pin.lat, pin.lng]);
  });

  // Zoom supaya semua pin nampak
  if (points.length > 0) {
    map.fitBounds(points, { padding: [40, 40], maxZoom: 14 });
  }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
