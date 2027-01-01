<?php
require_once __DIR__ . '/common.php';
$pageTitle = 'Food Listings | FoodBridge';
$q = mb_substr(food_input($_GET, 'q'), 0, 150);
$category = food_input($_GET, 'category');
$hub = food_id(food_input($_GET, 'hub')) ?: 0;
$statuses = ['Available', 'Reserved', 'Claimed', 'Expired'];
$status = is_admin() ? food_input($_GET, 'status') : 'Available';
if (!in_array($status, $statuses, true)) {
    $status = '';
}
$hubs = mysqli_query($conn, 'SELECT hub_id, hub_name FROM hubs ORDER BY hub_name');
// Derive expiry without changing claim-controlled statuses in the database.
$stmt = mysqli_prepare($conn, "SELECT f.*, h.hub_name, h.city,
    CASE WHEN f.status = 'Available' AND f.expiry_date < ? THEN 'Expired'
         ELSE f.status END AS display_status
    FROM foods f LEFT JOIN hubs h ON h.hub_id = f.hub_id
    WHERE LOCATE(?, f.food_name) > 0 AND (? = '' OR f.category = ?)
    AND (? = 0 OR f.hub_id = ?) AND (? = 1 OR f.quantity > 0)
    HAVING (? = '' OR display_status = ?)
    ORDER BY f.expiry_date, f.food_id DESC");
$admin = (int)is_admin();
mysqli_stmt_bind_param($stmt, 'ssssiiiss', $today, $q, $category, $category, $hub, $hub, $admin, $status, $status);
mysqli_stmt_execute($stmt);
$foods = mysqli_stmt_get_result($stmt);
require __DIR__ . '/../includes/navbar.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div>
    <h1 class="h3 fw-bold mb-1">Food Listings</h1>
    <p class="text-muted-fb mb-0">Find food near you and help reduce waste. Earliest expiry first.</p>
  </div>
  <a class="btn btn-accent" href="<?= is_logged_in() ? 'add.php' : e(base_url('login.php')) ?>">
    <i class="bi bi-plus-circle me-1"></i><?= is_logged_in() ? 'Donate Food' : 'Log in to donate' ?>
  </a>
</div>
<form class="card-fb p-3 mb-4" method="get">
  <div class="row g-3 align-items-end">
    <label class="col-md">Food name
      <input class="form-control" type="search" name="q" maxlength="150" value="<?= e($q) ?>" placeholder="Search food">
    </label>
    <label class="col-md">Category
      <select class="form-select" name="category">
        <option value="">All categories</option>
        <?php foreach ($categories as $item): ?>
          <option <?= $item === $category ? 'selected' : '' ?>><?= e($item) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label class="col-md">Community hub
      <select class="form-select" name="hub">
        <option value="">All hubs</option>
        <?php foreach ($hubs as $item): ?>
          <option value="<?= (int)$item['hub_id'] ?>" <?= $hub === (int)$item['hub_id'] ? 'selected' : '' ?>><?= e($item['hub_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php if (is_admin()): ?>
      <label class="col-md">Availability
        <select class="form-select" name="status">
          <option value="">All statuses</option>
          <?php foreach ($statuses as $item): ?>
            <option <?= $item === $status ? 'selected' : '' ?>><?= e($item) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    <?php endif; ?>
    <div class="col-lg-auto">
      <button class="btn btn-primary"><i class="bi bi-search"></i> Search</button>
      <a class="btn btn-outline-primary" href="index.php">Reset</a>
    </div>
  </div>
</form>
<p class="text-muted-fb"><?= mysqli_num_rows($foods) ?> listings found</p>
<div class="row g-3">
<?php foreach ($foods as $food): ?>
  <div class="col-md-6 col-lg-4">
    <article class="card card-fb card-fb-hover p-3 h-100 text-break">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <span class="badge <?= e(status_badge_class($food['display_status'])) ?>"><?= e($food['display_status']) ?></span>
        <span class="small text-muted-fb"><?= e($food['category']) ?></span>
      </div>
      <h2 class="h6 fw-bold mb-1"><?= e($food['food_name']) ?></h2>
      <p class="small text-muted-fb mb-2"><i class="bi bi-geo-alt me-1"></i><?= e($food['hub_name'] ?: 'Community Pickup') ?>
        <?= $food['city'] ? '(' . e($food['city']) . ')' : '' ?></p>
      <div class="small mb-3">
        <div><strong>Quantity:</strong> <?= (int)$food['quantity'] ?> <?= e($food['unit']) ?></div>
        <div><strong>Best Before:</strong> <?= date('d M Y', strtotime($food['expiry_date'])) ?></div>
        <?php if ($food['calories_kcal'] !== null): ?>
          <div><strong>Calories:</strong> <?= e($food['calories_kcal']) ?> kcal / 100g</div>
        <?php endif; ?>
      </div>
      <div class="d-flex gap-2 mt-auto">
        <a class="btn btn-primary btn-sm flex-fill" href="detail.php?id=<?= (int)$food['food_id'] ?>">View Details</a>
        <?php if (is_admin()): ?>
          <a class="btn btn-outline-primary btn-sm" href="edit.php?id=<?= (int)$food['food_id'] ?>">Edit</a>
        <?php endif; ?>
      </div>
    </article>
  </div>
<?php endforeach; ?>
</div>
<?php if (!mysqli_num_rows($foods)): ?>
  <div class="card card-fb p-4">No matching food. Try another name or reset the filters.</div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
