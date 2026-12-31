<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/hub_save.php';

require_admin();

// 1. Cari hub yang nak diubah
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
$saved_name = $hub['hub_name'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // 2. Butang Delete ditekan
    if (isset($_POST['delete'])) {
        $stmt = mysqli_prepare($conn, "DELETE FROM hubs WHERE hub_id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        set_flash('success', 'Hub deleted.');
        header('Location: ' . base_url('hubs/index.php'));
        exit;
    }

    // 3. Butang Save ditekan
    $hub = read_hub_form();
    $errors = check_hub_form($hub);

    if (count($errors) == 0) {
        // Lokasi kosong disimpan sebagai NULL
        $lat = $hub['latitude'] == '' ? null : (float) $hub['latitude'];
        $lng = $hub['longitude'] == '' ? null : (float) $hub['longitude'];

        $stmt = mysqli_prepare($conn, "UPDATE hubs SET
            hub_name = ?, address = ?, city = ?, state = ?, latitude = ?, longitude = ?,
            operating_hours = ?, contact_phone = ?, description = ?, status = ?
            WHERE hub_id = ?");
        mysqli_stmt_bind_param($stmt, 'ssssddssssi', $hub['hub_name'], $hub['address'], $hub['city'], $hub['state'], $lat, $lng,
            $hub['operating_hours'], $hub['contact_phone'], $hub['description'], $hub['status'], $id);
        mysqli_stmt_execute($stmt);

        set_flash('success', 'Hub updated.');
        header('Location: ' . base_url('hubs/detail.php?id=' . $id));
        exit;
    }
}

$pageTitle = 'Edit Hub — FoodBridge';
$activeNav = 'hubs';
$useLeaflet = true;
$buttonText = 'Save changes';
include __DIR__ . '/../includes/navbar.php';
?>

<div class="card-fb p-4 p-md-5 mb-4">
  <h1 class="h3 fw-bold mb-4">Edit <?= e($saved_name) ?></h1>
  <?php include __DIR__ . '/hub_form.php'; ?>
</div>

<div class="card-fb p-4">
  <h2 class="h5 fw-bold">Delete this hub</h2>
  <p class="text-muted-fb">Food and events linked to this hub stay, but will no longer have a hub.</p>
  <!-- Butang ini hanya buka modal, belum padam apa-apa -->
  <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#deleteModal">Delete hub</button>
</div>

<!-- Modal Bootstrap: kotak soalan sebelum hub betul-betul dipadam -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title h5" id="deleteTitle">Delete <?= e($saved_name) ?>?</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">This cannot be undone.</div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Cancel</button>
        <form method="post">
          <button type="submit" name="delete" value="1" class="btn btn-danger">Yes, delete</button>
        </form>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
