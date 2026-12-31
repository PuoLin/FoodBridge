<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/hub_save.php';

// Hanya admin boleh buka page ini
require_admin();

$errors = [];
// Borang kosong untuk kali pertama page dibuka
$hub = ['hub_name' => '', 'address' => '', 'city' => '', 'state' => '', 'operating_hours' => '',
    'contact_phone' => '', 'description' => '', 'status' => 'Open', 'latitude' => '', 'longitude' => ''];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $hub = read_hub_form();
    $errors = check_hub_form($hub);

    if (count($errors) == 0) {
        // Lokasi kosong disimpan sebagai NULL
        $lat = $hub['latitude'] == '' ? null : (float) $hub['latitude'];
        $lng = $hub['longitude'] == '' ? null : (float) $hub['longitude'];
        $user_id = current_user_id();

        // s = teks, d = nombor perpuluhan, i = nombor bulat. Susunan ikut tanda ?
        $stmt = mysqli_prepare($conn, "INSERT INTO hubs
            (hub_name, address, city, state, latitude, longitude, operating_hours, contact_phone, description, status, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        mysqli_stmt_bind_param($stmt, 'ssssddssssi', $hub['hub_name'], $hub['address'], $hub['city'], $hub['state'], $lat, $lng,
            $hub['operating_hours'], $hub['contact_phone'], $hub['description'], $hub['status'], $user_id);
        mysqli_stmt_execute($stmt);

        set_flash('success', 'Hub added.');
        header('Location: ' . base_url('hubs/detail.php?id=' . mysqli_insert_id($conn)));
        exit;
    }
}

$pageTitle = 'Add Hub — FoodBridge';
$activeNav = 'hubs';
$useLeaflet = true;
$buttonText = 'Add hub';
include __DIR__ . '/../includes/navbar.php';
?>

<div class="card-fb p-4 p-md-5">
  <h1 class="h3 fw-bold mb-4">Add community hub</h1>
  <?php include __DIR__ . '/hub_form.php'; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
