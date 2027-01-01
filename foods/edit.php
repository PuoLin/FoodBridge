<?php
require_once __DIR__ . '/common.php';
require_admin();
$id = food_id(food_input($_GET, 'id')) ?: 0;

// Expiration is a separate action. Never accept an arbitrary status from the form.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    check_food_token();
    if (!$id || food_input($_POST, 'action') !== 'expire') {
        food_redirect('danger', 'Invalid food action.');
    }
    try {
        mysqli_begin_transaction($conn);
        $current = lock_food($conn, $id);
        if (!$current || $current['status'] !== 'Available') {
            mysqli_rollback($conn);
            food_redirect('warning', 'Only available food can be marked as expired.');
        }
        if ($current['updated_at'] !== food_input($_POST, 'version')) {
            mysqli_rollback($conn);
            food_redirect('warning', 'This listing changed. Review it before expiring it.', 'edit.php?id=' . $id);
        }
        if (food_has_claims($conn, $id, true)) {
            mysqli_rollback($conn);
            food_redirect('warning', 'Resolve pending or approved claims before expiring this food.', 'edit.php?id=' . $id);
        }
        $stmt = mysqli_prepare($conn, "UPDATE foods SET status='Expired' WHERE food_id=? AND status='Available'");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        mysqli_commit($conn);
        food_redirect('success', 'Food marked as expired and removed from available listings.', 'detail.php?id=' . $id);
    } catch (mysqli_sql_exception $error) {
        mysqli_rollback($conn);
        food_redirect('danger', 'Could not expire this listing. Please try again.');
    }
}

$stmt = mysqli_prepare($conn, 'SELECT f.*, u.full_name FROM foods f
    JOIN users u ON f.donor_id=u.user_id WHERE food_id=?');
mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$saved = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
if (!$saved) {
    food_redirect('warning', 'Food listing not found.');
}
require __DIR__ . '/food_form.php';
?>
<?php if ($saved['status'] === 'Available'): ?>
<section class="card-fb p-4 mb-4">
  <h2 class="h5 fw-bold">Remove spoiled or unavailable food</h2>
  <p>Marking this food as expired stops new requests without deleting its history. Resolve any pending or approved claims first.</p>
  <form method="post" onsubmit="return confirm('Mark this listing as expired? This cannot be undone here.');">
    <input type="hidden" name="token" value="<?= e($_SESSION['food_token']) ?>">
    <input type="hidden" name="version" value="<?= e($saved['updated_at']) ?>">
    <button class="btn btn-outline-danger" name="action" value="expire">
      <i class="bi bi-calendar-x"></i> Mark as Expired
    </button>
  </form>
</section>
<?php endif; ?>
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
