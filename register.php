<?php
require_once 'db.php';
require_once 'includes/auth_check.php';

// Sesiapa yang dah login tak perlu daftar lagi
if (is_logged_in()) {
    header('Location: ' . base_url('hubs/index.php'));
    exit;
}

$errors = [];
$full_name = '';
$email = '';
$phone = '';

// Bahagian ini hanya jalan bila borang dihantar
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // 1. Ambil data dari borang
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    // 2. Semak data
    if ($full_name == '' || strlen($full_name) > 100) {
        $errors[] = 'Please enter your full name (100 characters or less).';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
        $errors[] = 'Please enter a valid email address.';
    }
    if (strlen($phone) > 20) {
        $errors[] = 'Phone number is too long.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }
    if ($password != $confirm_password) {
        $errors[] = 'Passwords do not match.';
    }

    // 3. Pastikan email belum pernah didaftarkan
    // Prepared statement: tanda ? diisi kemudian, jadi input user tak boleh ubah SQL
    $stmt = mysqli_prepare($conn, "SELECT user_id FROM users WHERE email = ?");
    mysqli_stmt_bind_param($stmt, 's', $email); // 's' maksudnya string (teks)
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    if (mysqli_num_rows($result) > 0) {
        $errors[] = 'This email is already registered. Please log in instead.';
    }

    // 4. Tiada masalah: simpan dalam table users
    if (count($errors) == 0) {
        $hash = password_hash($password, PASSWORD_DEFAULT);

        // role sentiasa 'user', supaya orang luar tak boleh daftar sebagai admin
        $stmt = mysqli_prepare($conn, "INSERT INTO users (full_name, email, password_hash, phone, role)
            VALUES (?, ?, ?, ?, 'user')");
        mysqli_stmt_bind_param($stmt, 'ssss', $full_name, $email, $hash, $phone);
        mysqli_stmt_execute($stmt);

        set_flash('success', 'Account created. Please log in.');
        header('Location: ' . base_url('login.php'));
        exit;
    }
}

$pageTitle = 'Register — FoodBridge';
include 'includes/navbar.php';
?>

<div class="row justify-content-center">
  <div class="col-md-8 col-lg-6">
    <div class="card-fb p-4 p-md-5">
      <h1 class="h3 fw-bold">Create your account</h1>
      <p class="text-muted-fb">Join FoodBridge to share and collect surplus food.</p>

      <?php foreach ($errors as $error): ?>
        <div class="alert alert-danger py-2"><?= e($error) ?></div>
      <?php endforeach; ?>

      <form method="post" class="needs-validation" novalidate>
        <div class="mb-3">
          <label for="full_name" class="form-label">Full name</label>
          <input type="text" class="form-control" id="full_name" name="full_name" maxlength="100" value="<?= e($full_name) ?>" required>
          <div class="invalid-feedback">Please enter your full name.</div>
        </div>
        <div class="mb-3">
          <label for="email" class="form-label">Email</label>
          <input type="email" class="form-control" id="email" name="email" maxlength="150" value="<?= e($email) ?>" required>
          <div class="invalid-feedback">Please enter a valid email address.</div>
        </div>
        <div class="mb-3">
          <label for="phone" class="form-label">Phone (optional)</label>
          <input type="tel" class="form-control" id="phone" name="phone" maxlength="20" value="<?= e($phone) ?>">
        </div>
        <div class="mb-3">
          <label for="password" class="form-label">Password</label>
          <input type="password" class="form-control" id="password" name="password" minlength="8" required>
          <div class="invalid-feedback">Password must be at least 8 characters.</div>
        </div>
        <div class="mb-4">
          <label for="confirm_password" class="form-label">Confirm password</label>
          <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
          <div class="invalid-feedback">Passwords do not match.</div>
        </div>
        <button type="submit" class="btn btn-primary w-100">Register</button>
      </form>

      <p class="text-center mt-3 mb-0">Already have an account? <a href="<?= e(base_url('login.php')) ?>">Log in</a></p>
    </div>
  </div>
</div>

<?php include 'includes/footer.php'; ?>
