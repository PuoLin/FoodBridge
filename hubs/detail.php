<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/auth_check.php';

// (int) tukar id jadi nombor
$id = (int) ($_GET['id'] ?? 0);

$stmt = mysqli_prepare($conn, "SELECT * FROM hubs WHERE hub_id = ?");
mysqli_stmt_bind_param($stmt, 'i', $id); // 'i' maksudnya integer (nombor)
mysqli_stmt_execute($stmt);
$hub = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$hub) {
    set_flash('warning', 'Hub not found.');
    header('Location: ' . base_url('hubs/index.php'));
    exit;
}

// Makanan yang masih ada di hub ini
$stmt = mysqli_prepare($conn, "SELECT * FROM foods
    WHERE hub_id = ? AND status = 'Available' AND expiry_date >= CURDATE()
    ORDER BY expiry_date");
mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$foods = mysqli_stmt_get_result($stmt);

$has_location = $hub['latitude'] !== null && $hub['longitude'] !== null;

$pageTitle = $hub['hub_name'] . ' — FoodBridge';
$activeNav = 'hubs';
$useLeaflet = $has_location;
include __DIR__ . '/../includes/navbar.php';
?>

<p><a href="index.php">Back to Community Hubs</a></p>

<div class="row mb-4">
  <div class="col-lg-6 mb-3">
    <div class="card-fb p-4 h-100">
      <div class="d-flex justify-content-between align-items-start gap-2">
        <h1 class="h3 fw-bold"><?= e($hub['hub_name']) ?></h1>
        <span class="badge <?= status_badge_class($hub['status']) ?>"><?= e($hub['status']) ?></span>
      </div>
      <p class="text-muted-fb"><?= e($hub['description']) ?></p>
      <p class="mb-2"><i class="bi bi-geo-alt me-2"></i><?= e($hub['address']) ?></p>
      <p class="mb-2"><i class="bi bi-map me-2"></i><?= e($hub['city']) ?>, <?= e($hub['state']) ?></p>
      <p class="mb-2"><i class="bi bi-clock me-2"></i><?= e($hub['operating_hours']) ?></p>
      <?php if ($hub['contact_phone'] != ''): ?>
        <p class="mb-2"><i class="bi bi-telephone me-2"></i><?= e($hub['contact_phone']) ?></p>
      <?php endif; ?>

      <?php if (is_admin()): ?>
        <a href="edit.php?id=<?= $hub['hub_id'] ?>" class="btn btn-accent mt-3">Edit hub</a>
      <?php endif; ?>
    </div>
  </div>
  <div class="col-lg-6 mb-3">
    <?php if ($has_location): ?>
      <div id="map" class="map-fb"></div>
    <?php else: ?>
      <div class="card-fb p-4 text-muted-fb">Map location has not been added for this hub.</div>
    <?php endif; ?>
  </div>
</div>

<h2 class="h4 fw-bold mb-3">Food available here</h2>
<div class="row">
  <?php if (mysqli_num_rows($foods) == 0): ?>
    <p class="text-muted-fb">No food available at this hub right now.</p>
  <?php endif; ?>

  <?php while ($food = mysqli_fetch_assoc($foods)): ?>
    <div class="col-md-4 mb-3">
      <div class="card-fb p-4 h-100">
        <p class="text-muted-fb small mb-1"><?= e($food['category']) ?></p>
        <h3 class="h5 fw-bold"><?= e($food['food_name']) ?></h3>
        <p class="mb-1"><?= e($food['quantity']) ?> <?= e($food['unit']) ?></p>
        <p class="mb-0">Best before <?= date('d M Y', strtotime($food['expiry_date'])) ?></p>
      </div>
    </div>
  <?php endwhile; ?>
</div>

<?php if ($has_location): ?>
<script>
const lat = <?= (float) $hub['latitude'] ?>;
const lng = <?= (float) $hub['longitude'] ?>;

document.addEventListener('DOMContentLoaded', function () {
  const map = L.map('map').setView([lat, lng], 15);
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap contributors'
  }).addTo(map);
  L.marker([lat, lng]).addTo(map);
});
</script>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
