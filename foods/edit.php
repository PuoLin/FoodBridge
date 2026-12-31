<?php
require_once __DIR__ . '/common.php';
require_admin();
$id = food_id(food_input($_GET, 'id')) ?: 0;
$stmt = mysqli_prepare($conn, 'SELECT f.*, u.full_name FROM foods f
    JOIN users u ON f.donor_id=u.user_id WHERE food_id=?');
mysqli_stmt_execute($stmt, [$id]);
$saved = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
if (!$saved) {
    food_redirect('warning', 'Food listing not found.');
}
require __DIR__ . '/food_form.php';
?>
<section class="card-fb p-4">
  <h2 class="h5 fw-bold">Delete this food listing</h2>
  <p>Listings with claim history cannot be deleted.</p>
  <button class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deleteFood">
    <i class="bi bi-trash"></i> Delete Food
  </button>
</section>
<div class="modal fade" id="deleteFood" tabindex="-1" aria-labelledby="deleteTitle" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="delete.php" class="modal-content">
      <input type="hidden" name="token" value="<?= e($_SESSION['food_token']) ?>">
      <input type="hidden" name="id" value="<?= $id ?>">
      <div class="modal-header">
        <h2 class="modal-title h5 text-break" id="deleteTitle">Delete <?= e($saved['food_name']) ?>?</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">This action cannot be undone.</div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-danger">Delete Food</button>
      </div>
    </form>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
