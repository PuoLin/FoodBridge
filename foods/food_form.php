<?php
if (!isset($saved, $id)) {
    exit;
}
$food = $saved;
$errors = [];
$match = $saved['usda_fdc_id'] ? 'keep' : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require __DIR__ . '/save.php';
}
$stmt = mysqli_prepare($conn, "SELECT hub_id, hub_name, city, status FROM hubs
    WHERE status='Open' OR hub_id=? ORDER BY hub_name");
mysqli_stmt_bind_param($stmt, 'i', $saved['hub_id']);
mysqli_stmt_execute($stmt);
$hubs = mysqli_stmt_get_result($stmt);
$title = $id ? 'Edit Food' : 'Donate Food';
$pageTitle = $title . ' | FoodBridge';
require __DIR__ . '/../includes/navbar.php';
?>
<div class="card-fb p-4 p-md-5 mb-4">
  <h1 class="h3 fw-bold mb-2"><?= e($title) ?></h1>
  <p class="text-muted-fb">Donor: <?= e($id ? $saved['full_name'] : current_user_name()) ?>
    <?= $id ? ' · ' . e($saved['status']) : '' ?></p>
  <?php foreach ($errors as $error): ?>
    <div class="alert alert-danger py-2" role="alert"><?= e($error) ?></div>
  <?php endforeach; ?>
  <form method="post" class="needs-validation" novalidate>
    <input type="hidden" name="token" value="<?= e($_SESSION['food_token']) ?>">
    <?php if ($id): ?>
      <input type="hidden" name="version" value="<?= e($_POST ? food_input($_POST,'version') : $saved['updated_at']) ?>">
    <?php endif; ?>
    <div class="row g-3">
      <label class="col-md-8">Food name *
        <input class="form-control" id="foodName" name="food_name" required maxlength="150" pattern=".*\S.*" value="<?= e($food['food_name']) ?>">
        <span class="invalid-feedback">Enter a food name.</span>
      </label>
      <label class="col-md-4">Category *
        <select class="form-select" name="category" required>
          <option value="">Choose category</option>
          <?php foreach ($categories as $item): ?>
            <option <?= $food['category'] === $item ? 'selected' : '' ?>><?= e($item) ?></option>
          <?php endforeach; ?>
        </select>
        <span class="invalid-feedback">Select a category.</span>
      </label>
      <label class="col-md-4">Quantity *
        <input class="form-control" type="number" name="quantity" required min="1" max="4294967295" step="1" value="<?= e($food['quantity']) ?>">
        <span class="invalid-feedback">Enter a positive whole number.</span>
      </label>
      <label class="col-md-4">Unit *
        <input class="form-control" name="unit" required maxlength="30" pattern=".*\S.*" value="<?= e($food['unit']) ?>">
        <span class="invalid-feedback">Enter a unit, such as packs.</span>
      </label>
      <label class="col-md-4">Expiry date *
        <input class="form-control" type="date" name="expiry_date" required min="<?= e($id ? min($today, $saved['expiry_date']) : $today) ?>" value="<?= e($food['expiry_date']) ?>">
        <span class="invalid-feedback">Select a valid expiry date.</span>
      </label>
      <label class="col-12">Community hub
        <select class="form-select" name="hub_id">
          <option value="">Community pickup (no hub)</option>
          <?php foreach ($hubs as $hub): ?>
            <option value="<?= (int)$hub['hub_id'] ?>" <?= (int)$food['hub_id'] === (int)$hub['hub_id'] ? 'selected' : '' ?>>
              <?= e($hub['hub_name'] . ' · ' . $hub['city'] . ' · ' . $hub['status']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="col-12">Pickup and storage notes
        <textarea class="form-control" name="pickup_notes" rows="3" maxlength="65535"><?= e($food['pickup_notes']) ?></textarea>
      </label>
    </div>
    <section class="bg-soft-green rounded p-3 my-4">
      <h2 class="h5 fw-bold">USDA nutrition per 100 g (optional)</h2>
      <p class="small">Search for a matching food or save the listing without nutrition.</p>
      <div class="input-group">
        <input class="form-control" id="usdaQuery" maxlength="150" aria-label="USDA search" placeholder="Leave blank to use food name">
        <button type="button" class="btn btn-outline-primary" id="searchFood" data-url="<?= e(base_url('api/api_nutrition.php')) ?>">
          <i class="bi bi-search"></i> Search USDA
        </button>
      </div>
      <div id="lookupMessage" class="small my-2" role="status"></div>
      <select class="form-select mb-3" name="match" id="match" aria-label="Nutrition match">
        <option value="">No nutrition information</option>
        <?php if ($saved['usda_fdc_id']): ?>
          <option value="keep" data-values="<?= e(json_encode(array_intersect_key($saved, array_flip(['calories_kcal','protein_g','carbs_g','fat_g'])))) ?>" <?= $match === 'keep' ? 'selected' : '' ?>>Keep USDA FDC <?= e($saved['usda_fdc_id']) ?></option>
        <?php endif; ?>
        <?php if ($match && isset($_SESSION['food_matches'][$match])):
            $choice = $_SESSION['food_matches'][$match]; ?>
          <option value="<?= e($match) ?>" data-values="<?= e(json_encode($choice['values'])) ?>" selected><?= e($choice['description']) ?></option>
        <?php endif; ?>
      </select>
      <div class="row g-2">
        <?php foreach (['calories_kcal'=>'Calories (kcal)', 'protein_g'=>'Protein (g)', 'carbs_g'=>'Carbohydrates (g)', 'fat_g'=>'Fat (g)'] as $key=>$label): ?>
          <label class="col-6 col-lg-3"><?= e($label) ?>
            <input class="form-control" readonly data-nutrient="<?= e($key) ?>" value="<?= e($match ? ($food[$key] ?? 'N/A') : 'N/A') ?>">
          </label>
        <?php endforeach; ?>
      </div>
    </section>
    <button class="btn btn-primary"><?= $id ? 'Save Changes' : 'Submit Donation' ?></button>
    <a class="btn btn-outline-primary" href="index.php">Cancel</a>
  </form>
</div>
<script src="<?= e(base_url('assets/js/nutrition.js')) ?>" defer></script>
<?php if (!$id) { require __DIR__ . '/../includes/footer.php'; } ?>
