<?php
// Shared page header & navigation bar
// Optional variables a page can set before including this file:
//   $pageTitle (string) - browser tab title
//   $activeNav (string) - 'home' | 'foods' | 'hubs' | 'events' | 'claims' | 'admin'
//   $useLeaflet (bool)  - set true on pages that render a Leaflet map

$pageTitle  = $pageTitle ?? 'FoodBridge — Community Food Sharing';
$activeNav  = $activeNav ?? '';
$useLeaflet = $useLeaflet ?? false;
$flash      = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?></title>

  <!-- Bootstrap 5.3 CSS -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <!-- Bootstrap Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

  <?php if ($useLeaflet): ?>
    <!-- Leaflet Map CSS -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
  <?php endif; ?>

  <!-- FoodBridge Shared External Stylesheet (loaded AFTER Bootstrap) -->
  <link href="<?= e(base_url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark navbar-fb sticky-top shadow-sm">
  <div class="container">
    <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="<?= e(base_url('index.php')) ?>">
      <i class="bi bi-basket2-fill"></i>
      <span>FoodBridge</span>
    </a>

    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar" aria-controls="mainNavbar" aria-expanded="false" aria-label="Toggle navigation">
      <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="mainNavbar">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <li class="nav-item">
          <a class="nav-link <?= $activeNav === 'home' ? 'active fw-semibold' : '' ?>" href="<?= e(base_url('index.php')) ?>">Home</a>
        </li>
        <li class="nav-item">
          <a class="nav-link <?= $activeNav === 'foods' ? 'active fw-semibold' : '' ?>" href="<?= e(base_url('foods/index.php')) ?>">Food Listings</a>
        </li>
        <li class="nav-item">
          <a class="nav-link <?= $activeNav === 'hubs' ? 'active fw-semibold' : '' ?>" href="<?= e(base_url('hubs/index.php')) ?>">Community Hubs</a>
        </li>
        <li class="nav-item">
          <a class="nav-link <?= $activeNav === 'events' ? 'active fw-semibold' : '' ?>" href="<?= e(base_url('events/index.php')) ?>">Events</a>
        </li>

        <?php if (is_logged_in()): ?>
          <li class="nav-item">
            <a class="nav-link <?= $activeNav === 'claims' ? 'active fw-semibold' : '' ?>" href="<?= e(base_url('claims/my_claims.php')) ?>">My Claims</a>
          </li>
        <?php endif; ?>

        <?php if (is_admin()): ?>
          <li class="nav-item">
            <a class="nav-link <?= $activeNav === 'admin' ? 'active fw-semibold' : '' ?>" href="<?= e(base_url('admin/dashboard.php')) ?>">
              <i class="bi bi-speedometer2 me-1"></i>Admin
            </a>
          </li>
        <?php endif; ?>
      </ul>

      <div class="d-flex align-items-center gap-2">
        <?php if (is_logged_in()): ?>
          <a href="<?= e(base_url('foods/add.php')) ?>" class="btn btn-accent btn-sm">
            <i class="bi bi-plus-circle me-1"></i>Donate Food
          </a>
          <span class="text-white small d-none d-lg-inline ms-1">
            <?= e(current_user_name()) ?>
            <?php if (is_admin()): ?>
              <span class="badge-sdg ms-1">Admin</span>
            <?php endif; ?>
          </span>
          <a href="<?= e(base_url('logout.php')) ?>" class="btn btn-outline-light btn-sm">Logout</a>
        <?php else: ?>
          <a href="<?= e(base_url('login.php')) ?>" class="btn btn-outline-light btn-sm">Login</a>
          <a href="<?= e(base_url('register.php')) ?>" class="btn btn-accent btn-sm">Register</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</nav>

<main class="py-4">
  <div class="container">
    <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show" role="alert">
        <?= e($flash['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
    <?php endif; ?>
