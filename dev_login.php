<?php
// TanPuoLin - Temporary local XAMPP login switcher for testing
require_once 'db.php';
require_once 'includes/auth_check.php';

// handle login switch or logout
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? $_POST['action'] : '';

    if ($action === 'logout') {
        unset($_SESSION['user_id'], $_SESSION['full_name'], $_SESSION['email'], $_SESSION['role']);
        set_flash('info', 'Logged out. You are now browsing as a Guest.');
        header('Location: dev_login.php');
        exit;
    }

    if ($action === 'login') {
        $uid = isset($_POST['user_id']) ? (int) $_POST['user_id'] : 0;
        $stmt = mysqli_prepare($conn, "SELECT user_id, full_name, email, role FROM users WHERE user_id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $uid);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);

        if ($user) {
            $_SESSION['user_id'] = (int) $user['user_id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['role'] = $user['role'];
            set_flash('success', 'Logged in as ' . $user['full_name'] . ' (' . $user['role'] . ').');
        } else {
            set_flash('danger', 'Selected user account was not found.');
        }

        header('Location: dev_login.php');
        exit;
    }
}

// load all users from database
$users = [];
$res_users = mysqli_query($conn, "SELECT user_id, full_name, email, role FROM users ORDER BY user_id ASC");
if ($res_users) {
    while ($row = mysqli_fetch_assoc($res_users)) {
        $users[] = $row;
    }
}

$pageTitle = 'Local Dev Login — FoodBridge';
$activeNav = '';
include 'includes/navbar.php';
?>

<div class="alert alert-warning mb-4">
  <strong>Local Dev Testing Helper:</strong> Use this temporary page on XAMPP to switch accounts before <code>login.php</code> is ready. Delete or avoid committing this file before final submission if not needed.
</div>

<div class="row g-4">
  <!-- Current session & quick jump links -->
  <div class="col-lg-5">
    <div class="card card-fb p-4 mb-3">
      <h1 class="h5 fw-bold mb-3">Current Session Status</h1>

      <?php if (is_logged_in()): ?>
        <div class="p-3 rounded bg-soft-green mb-3">
          <div><strong>User ID:</strong> #<?php echo (int) current_user_id(); ?></div>
          <div><strong>Name:</strong> <?php echo htmlspecialchars(current_user_name()); ?></div>
          <div>
            <strong>Role:</strong>
            <span class="badge <?php echo is_admin() ? 'bg-dark' : 'bg-success'; ?>">
              <?php echo htmlspecialchars($_SESSION['role'] ?? 'user'); ?>
            </span>
          </div>
        </div>

        <form method="post" action="dev_login.php">
          <input type="hidden" name="action" value="logout">
          <button type="submit" class="btn btn-outline-danger btn-sm">
            <i class="bi bi-box-arrow-right me-1"></i>Logout (Test as Guest)
          </button>
        </form>
      <?php else: ?>
        <p class="text-muted-fb mb-0">Currently logged out (<strong>Guest</strong>). Select an account on the right to log in, or click a link below to test guest redirects.</p>
      <?php endif; ?>
    </div>

    <div class="card card-fb p-4">
      <h2 class="h6 fw-bold mb-3">Jump to Module Pages</h2>
      <div class="d-grid gap-2">
        <a href="claims/request.php" class="btn btn-outline-primary text-start">
          <i class="bi bi-plus-circle me-2"></i>1. Request / Claim Food (<code>claims/request.php</code>)
        </a>
        <a href="claims/my_claims.php" class="btn btn-outline-primary text-start">
          <i class="bi bi-list-check me-2"></i>2. My Claims Dashboard (<code>claims/my_claims.php</code>)
        </a>
        <a href="claims/admin_claims.php" class="btn btn-outline-primary text-start">
          <i class="bi bi-clipboard-check me-2"></i>3. Admin Claims Review (<code>claims/admin_claims.php</code>)
        </a>
        <a href="admin/dashboard.php" class="btn btn-outline-primary text-start">
          <i class="bi bi-speedometer2 me-2"></i>4. Admin Dashboard (<code>admin/dashboard.php</code>)
        </a>
      </div>
    </div>
  </div>

  <!-- Database user accounts -->
  <div class="col-lg-7">
    <div class="card card-fb p-4">
      <h2 class="h5 fw-bold mb-3">Database Accounts (<code>users</code> table)</h2>

      <?php if (empty($users)): ?>
        <div class="alert alert-info mb-0">
          No users found in the <code>users</code> table. Import <code>foodbridge.sql</code> in phpMyAdmin first.
        </div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>ID</th>
                <th>Name</th>
                <th>Email</th>
                <th>Role</th>
                <th class="text-end">Action</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($users as $u): ?>
                <?php $is_current = (is_logged_in() && current_user_id() === (int) $u['user_id']); ?>
                <tr>
                  <td>#<?php echo (int) $u['user_id']; ?></td>
                  <td class="fw-semibold"><?php echo htmlspecialchars($u['full_name']); ?></td>
                  <td><?php echo htmlspecialchars($u['email']); ?></td>
                  <td>
                    <span class="badge <?php echo ($u['role'] === 'admin') ? 'bg-dark' : 'bg-secondary'; ?>">
                      <?php echo htmlspecialchars($u['role']); ?>
                    </span>
                  </td>
                  <td class="text-end">
                    <?php if ($is_current): ?>
                      <span class="badge badge-available">Active</span>
                    <?php else: ?>
                      <form method="post" action="dev_login.php" class="d-inline">
                        <input type="hidden" name="action" value="login">
                        <input type="hidden" name="user_id" value="<?php echo (int) $u['user_id']; ?>">
                        <button type="submit" class="btn btn-primary btn-sm">Login as this user</button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php include 'includes/footer.php'; ?>
