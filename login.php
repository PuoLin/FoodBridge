<?php
require_once 'db.php';
require_once 'includes/auth_check.php';

if (is_logged_in()) {
    header('Location: ' . base_url('hubs/index.php'));
    exit;
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // 1. Cari user ikut email
    // Prepared statement: tanda ? diisi kemudian, jadi input user tak boleh ubah SQL
    $stmt = mysqli_prepare($conn, "SELECT * FROM users WHERE email = ?");
    mysqli_stmt_bind_param($stmt, 's', $email); // 's' maksudnya string (teks)
    mysqli_stmt_execute($stmt);
    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    // 2. Bandingkan password yang ditaip dengan hash dalam database
    if ($user && password_verify($password, $user['password_hash'])) {
        // 3. Betul: simpan maklumat dalam session, supaya page lain tahu siapa yang login
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['user_id'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['role'] = $user['role'];

        set_flash('success', 'Welcome back, ' . $user['full_name'] . '!');
        // Tukar ke index.php bila page Home group dah siap
        header('Location: ' . base_url('hubs/index.php'));
        exit;
    }

    $error = 'Wrong email or password.';
}

$pageTitle = 'Login — FoodBridge';
include 'includes/navbar.php';
?>

<div class="row justify-content-center">
  <div class="col-md-7 col-lg-5">
    <div class="card-fb p-4 p-md-5">
      <h1 class="h3 fw-bold">Log in</h1>
      <p class="text-muted-fb">Welcome back to FoodBridge.</p>

      <?php if ($error != ''): ?>
        <div class="alert alert-danger py-2"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" class="needs-validation" novalidate>
        <div class="mb-3">
          <label for="email" class="form-label">Email</label>
          <input type="email" class="form-control" id="email" name="email" value="<?= e($email) ?>" required>
          <div class="invalid-feedback">Please enter your email.</div>
        </div>
        <div class="mb-4">
          <label for="password" class="form-label">Password</label>
          <input type="password" class="form-control" id="password" name="password" required>
          <div class="invalid-feedback">Please enter your password.</div>
        </div>
        <button type="submit" class="btn btn-primary w-100">Log in</button>
      </form>

      <p class="text-center mt-3 mb-0">New here? <a href="<?= e(base_url('register.php')) ?>">Create an account</a></p>
    </div>
  </div>
</div>

<?php include 'includes/footer.php'; ?>
