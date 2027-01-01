<?php
require_once __DIR__ . '/common.php';
$id = food_id(food_input($_GET, 'id')) ?: 0;
$stmt = mysqli_prepare($conn, "SELECT f.*, u.full_name, h.hub_name, h.address, h.city, h.state,
    h.operating_hours, h.contact_phone, h.status AS hub_status,
    EXISTS(SELECT 1 FROM claims c WHERE c.food_id=f.food_id AND c.user_id=?
        AND c.status IN ('Pending','Approved')) AS requested
    FROM foods f JOIN users u ON u.user_id=f.donor_id
    LEFT JOIN hubs h ON h.hub_id=f.hub_id WHERE f.food_id=?");
$viewerId = current_user_id();
mysqli_stmt_bind_param($stmt, 'ii', $viewerId, $id);
mysqli_stmt_execute($stmt);
$food = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
$available = $food && $food['status'] === 'Available' && $food['quantity'] > 0 && $food['expiry_date'] >= $today;
if (!$food || (!$available && !is_admin())) {
    food_redirect('warning', 'This food listing is unavailable or could not be found.');
}
if ($food['status'] === 'Available' && $food['expiry_date'] < $today) {
    $food['status'] = 'Expired';
}
$pageTitle = $food['food_name'] . ' | FoodBridge';
require __DIR__ . '/../includes/navbar.php';
?>
<a class="btn btn-outline-primary btn-sm mb-3" href="index.php"><i class="bi bi-arrow-left"></i> Food Listings</a>
<div class="row g-3 text-break">
  <div class="col-lg-7">
    <article class="card card-fb p-4 h-100">
      <div class="mb-2"><span class="badge <?= e(status_badge_class($food['status'])) ?>"><?= e($food['status']) ?></span>
        <?= e($food['category']) ?></div>
      <h1 class="h3 fw-bold"><?= e($food['food_name']) ?></h1>
      <p class="text-muted-fb">Shared by <?= e($food['full_name']) ?> on <?= date('d M Y', strtotime($food['created_at'])) ?></p>
      <div><strong>Quantity:</strong> <?= (int)$food['quantity'] ?> <?= e($food['unit']) ?></div>
      <p><strong>Expiry:</strong> <?= date('d M Y', strtotime($food['expiry_date'])) ?></p>
      <h2 class="h5 fw-bold"><i class="bi bi-geo-alt"></i> <?= e($food['hub_name'] ?: 'Community Pickup') ?></h2>
      <?php if ($food['hub_id']): ?>
        <p><?= e($food['address'] . ', ' . $food['city'] . ', ' . $food['state']) ?><br>
          <?= e($food['hub_status']) ?> · <?= e($food['operating_hours']) ?><br><?= e($food['contact_phone']) ?></p>
      <?php endif; ?>
      <strong>Pickup and storage notes</strong>
      <p><?= nl2br(e($food['pickup_notes'] ?: 'No notes provided.')) ?></p>
      <div class="mt-auto">
        <?php if (!$available || $food['hub_status'] === 'Closed'): ?>
          <span class="text-muted-fb">Claim unavailable. Check stock, status, expiry and hub opening.</span>
        <?php elseif ($food['requested']): ?>
          <a class="btn btn-outline-primary" href="<?= e(base_url('claims/my_claims.php')) ?>">View my existing request</a>
        <?php elseif (is_logged_in()): ?>
          <a class="btn btn-accent" href="<?= e(base_url('claims/request.php?food_id=' . $id)) ?>">Claim Food</a>
        <?php else: ?>
          <a class="btn btn-primary" href="<?= e(base_url('login.php')) ?>">Log in to claim</a>
        <?php endif; ?>
        <?php if (is_admin()): ?><a class="btn btn-outline-primary" href="edit.php?id=<?= $id ?>">Edit Food</a><?php endif; ?>
      </div>
    </article>
  </div>
  <div class="col-lg-5">
    <section class="card card-fb p-4">
      <h2 class="h5 fw-bold"><i class="bi bi-heart-pulse"></i> Nutrition per 100 g</h2>
      <dl class="row mt-3">
        <?php foreach (['calories_kcal'=>'Calories', 'protein_g'=>'Protein', 'carbs_g'=>'Carbohydrates', 'fat_g'=>'Fat'] as $key=>$label): ?>
          <dt class="col-7"><?= e($label) ?></dt>
          <dd class="col-5"><?= $food[$key] === null ? 'N/A' : e($food[$key]) . ($key === 'calories_kcal' ? ' kcal' : ' g') ?></dd>
        <?php endforeach; ?>
      </dl>
      <div class="small text-muted-fb">
        <?php if ($food['usda_fdc_id']): ?>
          Source: USDA FoodData Central · FDC ID <?= e($food['usda_fdc_id']) ?>. Values describe the matched food.
        <?php else: ?>
          No USDA match recorded.
        <?php endif; ?>
      </div>
    </section>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
