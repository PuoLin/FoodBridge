<?php
require_once 'db.php';
require_once 'includes/auth_check.php';

$pageTitle = 'FoodBridge — Home';
$activeNav = 'home';

// 1. Get live summary counts from MySQL
$foodRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM foods WHERE status = 'Available' AND quantity > 0 AND expiry_date >= CURDATE()");
$foodCount = mysqli_fetch_assoc($foodRes)['total'];

$hubRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM hubs WHERE status = 'Open'");
$hubCount = mysqli_fetch_assoc($hubRes)['total'];

$eventRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM events WHERE status IN ('Open', 'Full') AND event_date >= CURDATE()");
$eventCount = mysqli_fetch_assoc($eventRes)['total'];

$volunteerRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM event_volunteers");
$volunteerCount = mysqli_fetch_assoc($volunteerRes)['total'];

// 2. Latest 3 available food 
$latestFoodsSql = "
    SELECT f.food_id, f.food_name, f.category, f.quantity, f.unit,
           f.expiry_date, f.calories_kcal, f.status, h.hub_name, h.city
    FROM foods f
    LEFT JOIN hubs h ON f.hub_id = h.hub_id
    WHERE f.status = 'Available' AND f.quantity > 0 AND f.expiry_date >= CURDATE()
    ORDER BY f.created_at DESC
    LIMIT 3
";
$latestFoods = mysqli_query($conn, $latestFoodsSql);

// 3. Next 3 upcoming community events with total volunteer 
$upcomingEventsSql = "
    SELECT e.event_id, e.title, e.event_date, e.start_time,
           e.location_name, e.city, e.max_volunteers, e.status,
           COUNT(ev.volunteer_id) AS volunteer_count
    FROM events e
    LEFT JOIN event_volunteers ev ON e.event_id = ev.event_id
    WHERE e.status IN ('Open', 'Full') AND e.event_date >= CURDATE()
    GROUP BY e.event_id
    ORDER BY e.event_date ASC, e.start_time ASC
    LIMIT 3
";
$upcomingEvents = mysqli_query($conn, $upcomingEventsSql);

require_once 'includes/navbar.php';
?>

<!-- Section 1: Hero Banner -->
<section class="hero-fb p-4 p-md-5 mb-4">
  <div class="row align-items-center g-4">
    <div class="col-lg-7">
      <div class="d-flex flex-wrap gap-2 mb-3">
        <span class="badge-sdg">SDG 2: Zero Hunger</span>
        <span class="badge-sdg">SDG 12: Responsible Consumption</span>
      </div>
      <h1 class="display-6 fw-bold hero-title-fb mb-3">
        Rescue Surplus Food, Feed Our Community
      </h1>
      <p class="lead text-dark mb-4">
        Connecting donors, local community hubs, and volunteers to reduce food waste and support students and families in Pahang.
      </p>
      <div class="d-flex flex-wrap gap-3">
        <a href="<?= e(base_url('foods/index.php')) ?>" class="btn btn-primary btn-lg px-4">
          <i class="bi bi-search me-1"></i> Browse Food
        </a>
        <a href="<?= e(base_url('events/index.php')) ?>" class="btn btn-accent btn-lg px-4">
          <i class="bi bi-calendar-event me-1"></i> Join Events
        </a>
      </div>
    </div>
    <div class="col-lg-5">
      <img
        src="<?= e(base_url('Image/donating_food_image.png')) ?>"
        alt="Community food donation illustration"
        class="img-fluid hero-img-fb shadow-sm"
      >
    </div>
  </div>
</section>

<!-- Section 2: 4 Live Stat Cards -->
<section class="row g-3 mb-5">
  <div class="col-6 col-lg-3">
    <div class="card card-fb p-3 h-100">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon-box">
          <i class="bi bi-basket"></i>
        </div>
        <div>
          <div class="fs-4 fw-bold lh-1"><?= (int) $foodCount ?></div>
          <div class="small text-muted-fb mt-1">Available Foods</div>
        </div>
      </div>
    </div>
  </div>

  <div class="col-6 col-lg-3">
    <div class="card card-fb p-3 h-100">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon-box">
          <i class="bi bi-geo-alt"></i>
        </div>
        <div>
          <div class="fs-4 fw-bold lh-1"><?= (int) $hubCount ?></div>
          <div class="small text-muted-fb mt-1">Open Community Hubs</div>
        </div>
      </div>
    </div>
  </div>

  <div class="col-6 col-lg-3">
    <div class="card card-fb p-3 h-100">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon-box">
          <i class="bi bi-calendar-check"></i>
        </div>
        <div>
          <div class="fs-4 fw-bold lh-1"><?= (int) $eventCount ?></div>
          <div class="small text-muted-fb mt-1">Upcoming Events</div>
        </div>
      </div>
    </div>
  </div>

  <div class="col-6 col-lg-3">
    <div class="card card-fb p-3 h-100">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon-box">
          <i class="bi bi-people"></i>
        </div>
        <div>
          <div class="fs-4 fw-bold lh-1"><?= (int) $volunteerCount ?></div>
          <div class="small text-muted-fb mt-1">Volunteers</div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Section 3: How FoodBridge Supports Our Community (Target Users) -->
<section class="mb-5">
  <h2 class="h4 fw-bold mb-3">How FoodBridge Helps Our Community</h2>
  <div class="row g-3">
    <div class="col-md-4">
      <div class="card card-fb p-4 h-100">
        <div class="stat-icon-box mb-3">
          <i class="bi bi-heart-pulse"></i>
        </div>
        <h3 class="h6 fw-bold">For Students &amp; Families</h3>
        <p class="small text-muted-fb mb-0">
          Check what extra food is available, view food nutrition details and submit pickup claims easily.
        </p>
      </div>
    </div>

    <div class="col-md-4">
      <div class="card card-fb p-4 h-100">
        <div class="stat-icon-box mb-3">
          <i class="bi bi-shop"></i>
        </div>
        <h3 class="h6 fw-bold">For Local Donors &amp; Cafes</h3>
        <p class="small text-muted-fb mb-0">
          Have leftover bread, produce, or pantry items? Share them through hub before they expire and go to waste. 
        </p>
      </div>
    </div>

    <div class="col-md-4">
      <div class="card card-fb p-4 h-100">
        <div class="stat-icon-box mb-3">
          <i class="bi bi-hand-thumbs-up"></i>
        </div>
        <h3 class="h6 fw-bold">For Community Volunteers</h3>
        <p class="small text-muted-fb mb-0">
          Want to join free-food sharing events near you? Check the map and register to help pack and hand out meals.
        </p>
      </div>
    </div>
  </div>
</section>

<!-- Section 4: Recently Shared Food -->
<section class="mb-5">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="h4 fw-bold mb-0">Recently Shared Food</h2>
    <a href="<?= e(base_url('foods/index.php')) ?>" class="btn btn-outline-primary btn-sm">View All</a>
  </div>

  <?php if (mysqli_num_rows($latestFoods) > 0): ?>
    <div class="row g-3">
      <?php while ($food = mysqli_fetch_assoc($latestFoods)): ?>
        <div class="col-md-4">
          <div class="card card-fb card-fb-hover p-3 h-100 d-flex flex-column">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <span class="badge <?= e(status_badge_class($food['status'])) ?>">
                <?= e($food['status']) ?>
              </span>
              <span class="small text-muted-fb"><?= e($food['category']) ?></span>
            </div>

            <h3 class="h6 fw-bold mb-1"><?= e($food['food_name']) ?></h3>
            <p class="small text-muted-fb mb-2">
              <i class="bi bi-geo-alt me-1"></i>
              <?= e($food['hub_name'] ?: 'Community Pickup') ?>
              <?= $food['city'] ? ' (' . e($food['city']) . ')' : '' ?>
            </p>

            <div class="small mb-3">
              <div><strong>Quantity:</strong> <?= (int) $food['quantity'] ?> <?= e($food['unit']) ?></div>
              <div><strong>Best Before:</strong> <?= date('d M Y', strtotime($food['expiry_date'])) ?></div>
              <?php if ($food['calories_kcal'] !== null): ?>
                <div><strong>Calories:</strong> <?= e($food['calories_kcal']) ?> kcal / 100g</div>
              <?php endif; ?>
            </div>

            <a href="<?= e(base_url('foods/detail.php?id=' . (int) $food['food_id'])) ?>" class="btn btn-primary btn-sm mt-auto">
              View Details
            </a>
          </div>
        </div>
      <?php endwhile; ?>
    </div>
  <?php else: ?>
    <div class="card card-fb p-4 text-muted-fb">No available food listings yet.</div>
  <?php endif; ?>
</section>

<!-- Section 5: Upcoming Community Events -->
<section class="mb-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="h4 fw-bold mb-0">Upcoming Community Events</h2>
    <a href="<?= e(base_url('events/index.php')) ?>" class="btn btn-outline-primary btn-sm">View All Events</a>
  </div>

  <?php if (mysqli_num_rows($upcomingEvents) > 0): ?>
    <div class="row g-3">
      <?php while ($event = mysqli_fetch_assoc($upcomingEvents)): ?>
        <div class="col-md-4">
          <div class="card card-fb card-fb-hover p-3 h-100 d-flex flex-column">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <span class="badge <?= e(status_badge_class($event['status'])) ?>">
                <?= e($event['status']) ?>
              </span>
              <span class="small text-muted-fb">
                <i class="bi bi-calendar3 me-1"></i><?= date('d M Y', strtotime($event['event_date'])) ?>
              </span>
            </div>

            <h3 class="h6 fw-bold mb-1"><?= e($event['title']) ?></h3>
            <p class="small text-muted-fb mb-2">
              <i class="bi bi-geo-alt me-1"></i>
              <?= e($event['location_name']) ?>, <?= e($event['city']) ?>
            </p>

            <div class="small mb-3">
              <div><strong>Time:</strong> <?= date('g:i A', strtotime($event['start_time'])) ?></div>
              <div>
                <strong>Volunteers:</strong>
                <?= (int) $event['volunteer_count'] ?> / <?= (int) $event['max_volunteers'] ?>
              </div>
            </div>

            <a href="<?= e(base_url('events/detail.php?id=' . (int) $event['event_id'])) ?>" class="btn btn-outline-primary btn-sm mt-auto">
              Event Details &amp; Volunteer
            </a>
          </div>
        </div>
      <?php endwhile; ?>
    </div>
  <?php else: ?>
    <div class="card card-fb p-4 text-muted-fb">No upcoming community events right now.</div>
  <?php endif; ?>
</section>

<?php require_once 'includes/footer.php'; ?>
