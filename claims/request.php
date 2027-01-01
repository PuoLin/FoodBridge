<?php
// TanPuoLin - Request or claim available surplus food
require_once '../db.php';
require_once '../includes/auth_check.php';

// check login
if (!is_logged_in()) {
    set_flash('warning', 'Please log in first to request food.');
    header('Location: ../login.php');
    exit;
}

$user_id = current_user_id();
$today = date('Y-m-d');
$errors = [];
$food_warning = '';
$day_names = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

// find which weekdays a hub is open from its operating_hours text (0=Sun ... 6=Sat)
function get_open_days($hours)
{
    $all_days = [0, 1, 2, 3, 4, 5, 6];
    $text = strtolower(trim((string) $hours));
    if ($text === '') {
        return $all_days;
    }
    if (strpos($text, 'daily') !== false || strpos($text, 'every day') !== false || strpos($text, 'everyday') !== false) {
        return $all_days;
    }

    $text = str_replace(['–', '—', ' to '], ['-', '-', '-'], $text);
    $day_map = ['sun' => 0, 'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6];
    $days = [];

    if (strpos($text, 'weekday') !== false) {
        $days = [1, 2, 3, 4, 5];
    }
    if (strpos($text, 'weekend') !== false) {
        $days[] = 0;
        $days[] = 6;
    }

    // match day ranges like Mon-Sat or Tue-Sun
    if (preg_match_all('/\b(sun|mon|tue|wed|thu|fri|sat)[a-z]*\s*-\s*(sun|mon|tue|wed|thu|fri|sat)[a-z]*\b/', $text, $ranges, PREG_SET_ORDER)) {
        foreach ($ranges as $r) {
            $d = $day_map[$r[1]];
            $end = $day_map[$r[2]];
            while (true) {
                $days[] = $d;
                if ($d === $end) {
                    break;
                }
                $d = ($d + 1) % 7;
            }
            $text = str_replace($r[0], ' ', $text);
        }
    }

    // match single days like Mon, Wed, Fri
    if (preg_match_all('/\b(sun|mon|tue|wed|thu|fri|sat)(?:day|sday|nesday|rsday|urday)?\b/', $text, $singles)) {
        foreach ($singles[1] as $s) {
            $days[] = $day_map[$s];
        }
    }

    $days = array_values(array_unique($days));
    return empty($days) ? $all_days : $days;
}

// read selected food_id from URL or form
$food_id = 0;
if (isset($_GET['food_id'])) {
    $food_id = (int) $_GET['food_id'];
} elseif (isset($_GET['id'])) {
    $food_id = (int) $_GET['id'];
}
if (isset($_POST['food_id'])) {
    $food_id = (int) $_POST['food_id'];
}

// default or preserved form values
$qty = isset($_POST['requested_qty']) ? trim($_POST['requested_qty']) : '1';
$notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';

// load all available non-expired food items at open hubs for dropdown
$foods = [];
$sql_list = "SELECT f.food_id, f.food_name, f.category, f.quantity, f.unit, f.expiry_date, h.hub_name, h.city
             FROM foods f
             LEFT JOIN hubs h ON f.hub_id = h.hub_id
             WHERE f.status = 'Available' AND f.quantity > 0 AND f.expiry_date >= CURDATE()
               AND (f.hub_id IS NULL OR h.status = 'Open')
             ORDER BY f.expiry_date ASC, f.food_name ASC";
$res_list = mysqli_query($conn, $sql_list);
if ($res_list) {
    while ($row = mysqli_fetch_assoc($res_list)) {
        $foods[] = $row;
    }
}

// fetch selected food details
$food = null;
if ($food_id > 0) {
    $sql_food = "SELECT f.*, h.hub_name, h.address, h.city, h.state, h.latitude, h.longitude,
                        h.operating_hours, h.contact_phone, h.status AS hub_status, u.full_name AS donor_name
                 FROM foods f
                 LEFT JOIN hubs h ON f.hub_id = h.hub_id
                 LEFT JOIN users u ON f.donor_id = u.user_id
                 WHERE f.food_id = ?";
    $stmt = mysqli_prepare($conn, $sql_food);
    mysqli_stmt_bind_param($stmt, 'i', $food_id);
    mysqli_stmt_execute($stmt);
    $res_food = mysqli_stmt_get_result($stmt);
    $food = mysqli_fetch_assoc($res_food);
    mysqli_stmt_close($stmt);

    if (!$food) {
        $food_warning = 'The selected food item was not found. Please select an available item below.';
        $food_id = 0;
    } elseif ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        if ($food['status'] !== 'Available') {
            $food_warning = 'That food listing is currently ' . $food['status'] . '. Please select an available item below.';
            $food = null;
            $food_id = 0;
        } elseif ((int) $food['quantity'] <= 0) {
            $food_warning = 'That food listing is currently out of stock. Please select another available item.';
            $food = null;
            $food_id = 0;
        } elseif ($food['expiry_date'] < $today) {
            $food_warning = 'That food item expired on ' . $food['expiry_date'] . ' and can no longer be claimed.';
            $food = null;
            $food_id = 0;
        } elseif (!empty($food['hub_id']) && ($food['hub_status'] ?? '') === 'Closed') {
            $food_warning = 'The pickup hub for that food item is currently Closed. Please select another available item.';
            $food = null;
            $food_id = 0;
        }
    }
}

// get hub open days for selected food
$hub_hours = ($food && !empty($food['operating_hours'])) ? $food['operating_hours'] : '';
$open_days = get_open_days($hub_hours);

// pick today or next open day within expiry date as default pickup date
$default_date = $today;
for ($i = 0; $i < 7; $i++) {
    $check_date = date('Y-m-d', strtotime('+' . $i . ' day'));
    if ($food && $check_date > $food['expiry_date']) {
        break;
    }
    $check_day = (int) date('w', strtotime($check_date));
    if (in_array($check_day, $open_days, true)) {
        $default_date = $check_date;
        break;
    }
}
$pickup_date = isset($_POST['pickup_date']) ? trim($_POST['pickup_date']) : $default_date;

// handle claim submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($food_id <= 0 || !$food) {
        $errors[] = 'Please select an available food item.';
    } else {
        if ($food['status'] !== 'Available') {
            $errors[] = 'Sorry, this food item is no longer available for claiming.';
        }
        if ((int) $food['quantity'] <= 0) {
            $errors[] = 'Sorry, this food item is currently out of stock.';
        }
        if ($food['expiry_date'] < $today) {
            $errors[] = 'This food item expired on ' . $food['expiry_date'] . ' and cannot be claimed.';
        }
        if (!empty($food['hub_id']) && ($food['hub_status'] ?? '') === 'Closed') {
            $errors[] = 'The pickup hub for this food item is currently Closed and cannot accept claims.';
        }
    }

    // validate quantity
    if ($qty === '' || !ctype_digit($qty)) {
        $errors[] = 'Requested quantity must be a whole number.';
    } else {
        $qty_num = (int) $qty;
        if ($qty_num < 1) {
            $errors[] = 'Requested quantity must be at least 1.';
        } elseif ($food && $qty_num > (int) $food['quantity']) {
            $errors[] = 'Requested quantity cannot exceed available stock (' . (int) $food['quantity'] . ' ' . $food['unit'] . ').';
        }
    }

    // validate pickup date
    if ($pickup_date === '') {
        $errors[] = 'Pickup date is required.';
    } else {
        $parts = explode('-', $pickup_date);
        if (count($parts) !== 3 || !checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])) {
            $errors[] = 'Please enter a valid pickup date.';
        } else {
            if ($pickup_date < $today) {
                $errors[] = 'Pickup date cannot be in the past.';
            }
            if ($food && $food['expiry_date'] >= $today && $pickup_date > $food['expiry_date']) {
                $errors[] = 'Pickup date cannot be after the food expiry date (' . $food['expiry_date'] . ').';
            }
            // check if hub is open on the chosen day
            $picked_day = (int) date('w', strtotime($pickup_date));
            if ($food && !in_array($picked_day, $open_days, true)) {
                $errors[] = 'Pickup date cannot be on a ' . $day_names[$picked_day] . ' because this hub is closed (' . $hub_hours . ').';
            }
        }
    }

    // validate notes length
    if (strlen($notes) > 500) {
        $errors[] = 'Pickup notes must be 500 characters or fewer.';
    }

    // check duplicate active claim
    if ($food_id > 0 && $food) {
        $sql_dup = "SELECT claim_id FROM claims WHERE food_id = ? AND user_id = ? AND status IN ('Pending', 'Approved') LIMIT 1";
        $stmt_dup = mysqli_prepare($conn, $sql_dup);
        mysqli_stmt_bind_param($stmt_dup, 'ii', $food_id, $user_id);
        mysqli_stmt_execute($stmt_dup);
        $res_dup = mysqli_stmt_get_result($stmt_dup);
        if (mysqli_fetch_assoc($res_dup)) {
            $errors[] = 'You already have an active Pending or Approved claim for this food item.';
        }
        mysqli_stmt_close($stmt_dup);
    }

    // insert claim if valid
    if (empty($errors)) {
        $qty_num = (int) $qty;
        $notes_val = $notes !== '' ? $notes : null;

        $sql_ins = "INSERT INTO claims (food_id, user_id, requested_qty, pickup_date, notes, status)
                    VALUES (?, ?, ?, ?, ?, 'Pending')";
        $stmt_ins = mysqli_prepare($conn, $sql_ins);
        mysqli_stmt_bind_param($stmt_ins, 'iiiss', $food_id, $user_id, $qty_num, $pickup_date, $notes_val);

        if (mysqli_stmt_execute($stmt_ins)) {
            mysqli_stmt_close($stmt_ins);
            set_flash('success', 'Your food claim request has been submitted and is now Pending review.');
            header('Location: my_claims.php');
            exit;
        } else {
            $errors[] = 'Failed to save your claim. Please try again.';
            mysqli_stmt_close($stmt_ins);
        }
    }
}

$pageTitle = 'Request Food — FoodBridge';
$activeNav = 'claims';
$useLeaflet = true;
include '../includes/navbar.php';
?>

<!-- SDG mission header -->
<div class="sdg-banner p-3 p-md-4 mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
      <span class="badge bg-success mb-2">SDG 2: Zero Hunger &bull; SDG 12: Responsible Consumption</span>
      <h1 class="h3 fw-bold mb-1">Request / Claim Surplus Food</h1>
      <p class="text-muted-fb mb-0">Claim available community donations before they expire to support local families and reduce food waste.</p>
    </div>
    <div class="d-flex gap-2">
      <a href="../foods/index.php" class="btn btn-outline-primary btn-sm">
        <i class="bi bi-arrow-left me-1"></i>Browse Foods
      </a>
      <a href="my_claims.php" class="btn btn-primary btn-sm">
        <i class="bi bi-list-check me-1"></i>My Claims
      </a>
    </div>
  </div>
</div>

<?php if ($food_warning !== ''): ?>
  <div class="alert alert-warning" role="alert">
    <i class="bi bi-exclamation-triangle me-1"></i><?php echo htmlspecialchars($food_warning); ?>
  </div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger" role="alert">
    <strong>Please fix the following errors:</strong>
    <ul class="mb-0 mt-1">
      <?php foreach ($errors as $err): ?>
        <li><?php echo htmlspecialchars($err); ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<div id="jsErrors" class="alert alert-danger d-none" role="alert"></div>

<div class="row g-4">
  <!-- Claim request form -->
  <div class="col-lg-6">
    <div class="card card-fb p-4">
      <h2 class="h5 fw-bold mb-3">Claim Request Details</h2>

      <?php if (empty($foods) && !$food): ?>
        <div class="alert alert-info mb-0">
          There are currently no available food items to claim. Please check back later on
          <a href="../foods/index.php" class="alert-link">Food Listings</a>.
        </div>
      <?php else: ?>
        <form method="post" action="request.php<?php echo $food_id > 0 ? '?food_id=' . (int) $food_id : ''; ?>" id="claimForm" novalidate>
          <div class="mb-3">
            <label for="food_id" class="form-label fw-semibold">Select Available Food Item <span class="text-danger">*</span></label>
            <select name="food_id" id="food_id" class="form-select" required>
              <option value="">-- Choose an available food item --</option>
              <?php foreach ($foods as $item): ?>
                <?php
                $opt_id = (int) $item['food_id'];
                $selected = ($opt_id === $food_id) ? 'selected' : '';
                $loc_label = !empty($item['hub_name']) ? $item['hub_name'] : 'Direct Donor Pickup';
                ?>
                <option value="<?php echo $opt_id; ?>" <?php echo $selected; ?>>
                  <?php echo htmlspecialchars($item['food_name'] . ' (' . $item['quantity'] . ' ' . $item['unit'] . ' - ' . $loc_label . ')'); ?>
                </option>
              <?php endforeach; ?>
            </select>
            <div class="form-text">Selecting an item loads its pickup hub map and nutrition details.</div>
          </div>

          <div class="mb-3">
            <label for="requested_qty" class="form-label fw-semibold">Requested Quantity <span class="text-danger">*</span></label>
            <input
              type="number"
              name="requested_qty"
              id="requested_qty"
              class="form-control"
              min="1"
              max="<?php echo $food ? (int) $food['quantity'] : 999; ?>"
              data-unit="<?php echo $food ? htmlspecialchars($food['unit']) : 'units'; ?>"
              value="<?php echo htmlspecialchars($qty); ?>"
              required
            >
            <?php if ($food): ?>
              <div class="form-text">
                Available stock: <strong><?php echo (int) $food['quantity'] . ' ' . htmlspecialchars($food['unit']); ?></strong>
              </div>
            <?php endif; ?>
          </div>

          <div class="mb-3">
            <label for="pickup_date" class="form-label fw-semibold">Planned Pickup Date <span class="text-danger">*</span></label>
            <input
              type="date"
              name="pickup_date"
              id="pickup_date"
              class="form-control"
              min="<?php echo htmlspecialchars($today); ?>"
              <?php if ($food && $food['expiry_date'] >= $today): ?>
                max="<?php echo htmlspecialchars($food['expiry_date']); ?>"
              <?php endif; ?>
              value="<?php echo htmlspecialchars($pickup_date); ?>"
              data-open-days="<?php echo htmlspecialchars(implode(',', $open_days)); ?>"
              data-hours="<?php echo htmlspecialchars($hub_hours); ?>"
              required
            >
            <div class="invalid-feedback" id="pickupDateError">The hub is closed on the selected day.</div>
            <div class="form-text">
              <?php if ($hub_hours !== ''): ?>
                Hub operating hours: <strong><?php echo htmlspecialchars($hub_hours); ?></strong>.
              <?php endif; ?>
              <?php if ($food): ?>
                Must be picked up on or before expiry date: <strong><?php echo htmlspecialchars($food['expiry_date']); ?></strong>.
              <?php endif; ?>
            </div>
          </div>

          <div class="mb-3">
            <label for="notes" class="form-label fw-semibold">Pickup Notes (Optional)</label>
            <textarea
              name="notes"
              id="notes"
              rows="3"
              maxlength="500"
              class="form-control"
              placeholder="Example: Preferred pickup time or collecting for student hostel pantry"
            ><?php echo htmlspecialchars($notes); ?></textarea>
            <div class="form-text">Maximum 500 characters.</div>
          </div>

          <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary">
              <i class="bi bi-check2-circle me-1"></i>Submit Claim Request
            </button>
            <a href="my_claims.php" class="btn btn-outline-secondary">Cancel</a>
          </div>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <!-- Selected food details, nutrition & Leaflet map -->
  <div class="col-lg-6">
    <?php if (!$food): ?>
      <div class="card card-fb p-4 h-100 d-flex justify-content-center">
        <div class="text-center py-4">
          <i class="bi bi-basket2 fs-1 text-success"></i>
          <h3 class="h5 fw-bold mt-2">No Food Item Selected Yet</h3>
          <p class="text-muted-fb mb-0">Choose a food listing from the dropdown on the left to view its pickup location map, hub hours, and nutrition summary.</p>
        </div>
      </div>
    <?php else: ?>
      <!-- Food & Hub summary card -->
      <div class="card card-fb p-4 mb-3">
        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
          <div>
            <span class="badge bg-soft-green mb-1"><?php echo htmlspecialchars($food['category']); ?></span>
            <h2 class="h5 fw-bold mb-0"><?php echo htmlspecialchars($food['food_name']); ?></h2>
          </div>
          <span class="badge <?php echo status_badge_class($food['status']); ?>">
            <?php echo htmlspecialchars($food['status']); ?>
          </span>
        </div>

        <hr class="my-2">

        <div class="row g-2 small">
          <div class="col-sm-6">
            <strong>Available Qty:</strong> <?php echo (int) $food['quantity'] . ' ' . htmlspecialchars($food['unit']); ?>
          </div>
          <div class="col-sm-6">
            <strong>Expiry Date:</strong> <?php echo htmlspecialchars($food['expiry_date']); ?>
          </div>
          <div class="col-sm-6">
            <strong>Donor:</strong> <?php echo htmlspecialchars($food['donor_name'] ?? 'Community Donor'); ?>
          </div>
          <div class="col-sm-6">
            <strong>Pickup Hub:</strong>
            <?php if (!empty($food['hub_id']) && !empty($food['hub_name'])): ?>
              <a href="../hubs/detail.php?id=<?php echo (int) $food['hub_id']; ?>" class="text-decoration-none fw-semibold">
                <?php echo htmlspecialchars($food['hub_name']); ?>
              </a>
            <?php else: ?>
              <?php echo htmlspecialchars($food['hub_name'] ?? 'Direct Arrangement'); ?>
            <?php endif; ?>
          </div>
          <?php if (!empty($food['address'])): ?>
            <div class="col-12">
              <strong>Address:</strong>
              <?php echo htmlspecialchars($food['address'] . ', ' . ($food['city'] ?? '') . ', ' . ($food['state'] ?? '')); ?>
            </div>
          <?php endif; ?>
          <?php if (!empty($food['operating_hours'])): ?>
            <div class="col-sm-6">
              <strong>Hours:</strong> <?php echo htmlspecialchars($food['operating_hours']); ?>
            </div>
          <?php endif; ?>
          <?php if (!empty($food['contact_phone'])): ?>
            <div class="col-sm-6">
              <strong>Hub Phone:</strong> <?php echo htmlspecialchars($food['contact_phone']); ?>
            </div>
          <?php endif; ?>
          <?php if (!empty($food['pickup_notes'])): ?>
            <div class="col-12 mt-2">
              <div class="p-2 rounded bg-light border small">
                <strong>Pickup Instructions:</strong> <?php echo htmlspecialchars($food['pickup_notes']); ?>
              </div>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Nutrition summary card -->
      <div class="card card-fb p-4 mb-3">
        <div class="d-flex justify-content-between align-items-center mb-2">
          <h3 class="h6 fw-bold mb-0"><i class="bi bi-heart-pulse me-1 text-success"></i>Nutrition Summary (per 100g)</h3>
          <button
            type="button"
            id="btnCheckNutrition"
            class="btn btn-outline-primary btn-sm"
            data-food="<?php echo htmlspecialchars($food['food_name']); ?>"
          >
            Refresh via API
          </button>
        </div>

        <div id="nutritionAlert" class="alert alert-warning small py-2 d-none" role="alert">
          Nutrition API data could not be loaded right now. Saved food details are still shown below.
        </div>

        <?php
        $has_nutrition = ($food['calories_kcal'] !== null || $food['protein_g'] !== null || $food['carbs_g'] !== null || $food['fat_g'] !== null);
        ?>
        <div id="nutritionGrid" class="row g-2 text-center <?php echo $has_nutrition ? '' : 'd-none'; ?>">
          <div class="col-3">
            <div class="p-2 border rounded bg-light">
              <div class="small text-muted-fb">Calories</div>
              <div class="fw-bold" id="valCalories"><?php echo htmlspecialchars($food['calories_kcal'] ?? '-'); ?> kcal</div>
            </div>
          </div>
          <div class="col-3">
            <div class="p-2 border rounded bg-light">
              <div class="small text-muted-fb">Protein</div>
              <div class="fw-bold" id="valProtein"><?php echo htmlspecialchars($food['protein_g'] ?? '-'); ?> g</div>
            </div>
          </div>
          <div class="col-3">
            <div class="p-2 border rounded bg-light">
              <div class="small text-muted-fb">Carbs</div>
              <div class="fw-bold" id="valCarbs"><?php echo htmlspecialchars($food['carbs_g'] ?? '-'); ?> g</div>
            </div>
          </div>
          <div class="col-3">
            <div class="p-2 border rounded bg-light">
              <div class="small text-muted-fb">Fat</div>
              <div class="fw-bold" id="valFat"><?php echo htmlspecialchars($food['fat_g'] ?? '-'); ?> g</div>
            </div>
          </div>
        </div>

        <?php if (!$has_nutrition): ?>
          <p id="noNutritionText" class="small text-muted-fb mb-0">No stored USDA values yet. Attempting live lookup...</p>
        <?php endif; ?>
      </div>

      <!-- Pickup location Leaflet map card -->
      <div class="card card-fb p-4">
        <h3 class="h6 fw-bold mb-2"><i class="bi bi-geo-alt-fill me-1 text-success"></i>Pickup Location Map</h3>
        <div id="mapAlert" class="alert alert-warning small py-2 d-none" role="alert">
          Map/geocode data could not be loaded right now. Written pickup hub details are still shown above.
        </div>
        <div
          id="pickupMap"
          class="map-box"
          data-lat="<?php echo htmlspecialchars($food['latitude'] ?? ''); ?>"
          data-lng="<?php echo htmlspecialchars($food['longitude'] ?? ''); ?>"
          data-hub="<?php echo htmlspecialchars($food['hub_name'] ?? 'Pickup Location'); ?>"
          data-address="<?php echo htmlspecialchars(trim(($food['address'] ?? '') . ', ' . ($food['city'] ?? '') . ', ' . ($food['state'] ?? ''), ', ')); ?>"
          data-has-nutrition="<?php echo $has_nutrition ? '1' : '0'; ?>"
        ></div>
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
// TanPuoLin - Request page validation, Leaflet map, and API handling
document.addEventListener('DOMContentLoaded', function () {
  var foodSelect = document.getElementById('food_id');
  if (foodSelect) {
    foodSelect.addEventListener('change', function () {
      if (this.value !== '') {
        window.location.href = 'request.php?food_id=' + encodeURIComponent(this.value);
      } else {
        window.location.href = 'request.php';
      }
    });
  }

  // check if chosen date matches hub operating days
  var dayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
  function getClosedDayMessage(dateInput) {
    if (!dateInput || dateInput.value === '') {
      return '';
    }
    var rawDays = dateInput.getAttribute('data-open-days') || '0,1,2,3,4,5,6';
    var openDays = rawDays.split(',').map(function (n) { return parseInt(n, 10); });
    var parts = dateInput.value.split('-');
    var d = new Date(parts[0], parts[1] - 1, parts[2]);
    if (openDays.indexOf(d.getDay()) === -1) {
      var hoursText = dateInput.getAttribute('data-hours') || '';
      var msg = 'Pickup date cannot be on a ' + dayNames[d.getDay()] + ' because this hub is closed';
      if (hoursText !== '') {
        msg += ' (' + hoursText + ')';
      }
      return msg + '.';
    }
    return '';
  }

  // warn right away when a closed day is picked
  var dateField = document.getElementById('pickup_date');
  var dateErrorEl = document.getElementById('pickupDateError');
  if (dateField) {
    dateField.addEventListener('change', function () {
      var closedMsg = getClosedDayMessage(this);
      if (closedMsg !== '') {
        dateErrorEl.textContent = closedMsg;
        this.classList.add('is-invalid');
      } else {
        this.classList.remove('is-invalid');
      }
    });
  }

  // client-side form validation
  var claimForm = document.getElementById('claimForm');
  var jsErrors = document.getElementById('jsErrors');
  if (claimForm) {
    claimForm.addEventListener('submit', function (e) {
      var messages = [];
      var selectedFood = document.getElementById('food_id').value;
      var qtyInput = document.getElementById('requested_qty');
      var dateInput = document.getElementById('pickup_date');
      var notesInput = document.getElementById('notes');

      var qtyVal = qtyInput.value.trim();
      var maxQty = parseInt(qtyInput.getAttribute('max'), 10);
      var unitName = qtyInput.getAttribute('data-unit') || 'units';

      if (!selectedFood) {
        messages.push('Please select an available food item.');
      }

      if (qtyVal === '' || isNaN(qtyVal) || parseInt(qtyVal, 10) != Number(qtyVal) || parseInt(qtyVal, 10) < 1) {
        messages.push('Requested quantity must be a whole number of at least 1.');
      } else if (!isNaN(maxQty) && parseInt(qtyVal, 10) > maxQty) {
        messages.push('Requested quantity cannot exceed ' + maxQty + ' ' + unitName + '.');
      }

      if (dateInput.value === '') {
        messages.push('Please select a pickup date.');
      } else {
        var minDate = dateInput.getAttribute('min');
        var maxDate = dateInput.getAttribute('max');
        if (minDate && dateInput.value < minDate) {
          messages.push('Pickup date cannot be in the past.');
        }
        if (maxDate && dateInput.value > maxDate) {
          messages.push('Pickup date cannot be after the food expiry date (' + maxDate + ').');
        }
        var closedMsg = getClosedDayMessage(dateInput);
        if (closedMsg !== '') {
          messages.push(closedMsg);
          dateErrorEl.textContent = closedMsg;
          dateInput.classList.add('is-invalid');
        }
      }

      if (notesInput.value.length > 500) {
        messages.push('Pickup notes must be 500 characters or fewer.');
      }

      if (messages.length > 0) {
        e.preventDefault();
        jsErrors.textContent = '';
        var title = document.createElement('strong');
        title.textContent = 'Please fix the following errors:';
        var list = document.createElement('ul');
        list.className = 'mb-0 mt-1';
        messages.forEach(function (msg) {
          var li = document.createElement('li');
          li.textContent = msg;
          list.appendChild(li);
        });
        jsErrors.appendChild(title);
        jsErrors.appendChild(list);
        jsErrors.classList.remove('d-none');
        window.scrollTo({ top: 0, behavior: 'smooth' });
      } else {
        jsErrors.classList.add('d-none');
      }
    });
  }

  // nutrition API lookup helper
  var btnNutrition = document.getElementById('btnCheckNutrition');
  function loadNutritionFromApi(foodName) {
    var alertBox = document.getElementById('nutritionAlert');
    var grid = document.getElementById('nutritionGrid');
    var noText = document.getElementById('noNutritionText');
    if (!alertBox) {
      return;
    }
    alertBox.textContent = 'Nutrition API data could not be loaded right now. Saved food details are still shown below.';
    alertBox.classList.add('d-none');
    if (btnNutrition) {
      btnNutrition.disabled = true;
      btnNutrition.textContent = 'Refreshing...';
    }

    fetch('../api/api_nutrition.php?q=' + encodeURIComponent(foodName))
      .then(function (res) {
        if (res.status === 429) {
          alertBox.textContent = 'Please wait 2 seconds before refreshing again. Saved food details are still shown below.';
        }
        if (!res.ok) {
          throw new Error('API request failed');
        }
        return res.json();
      })
      .then(function (data) {
        var item = null;
        if (data && Array.isArray(data.foods) && data.foods.length > 0 && data.foods[0].values) {
          item = data.foods[0].values;
        } else if (data && data.data) {
          item = data.data;
        } else if (data) {
          item = data;
        }
        var cal = item ? (item.calories_kcal !== undefined ? item.calories_kcal : item.calories) : undefined;
        var pro = item ? (item.protein_g !== undefined ? item.protein_g : item.protein) : undefined;
        var carb = item ? (item.carbs_g !== undefined ? item.carbs_g : item.carbs) : undefined;
        var fat = item ? (item.fat_g !== undefined ? item.fat_g : item.fat) : undefined;

        if (!item || data.error || (cal === undefined && pro === undefined)) {
          throw new Error('No nutrition data returned');
        }

        document.getElementById('valCalories').textContent = (cal !== null && cal !== undefined) ? cal + ' kcal' : '-';
        document.getElementById('valProtein').textContent = (pro !== null && pro !== undefined) ? pro + ' g' : '-';
        document.getElementById('valCarbs').textContent = (carb !== null && carb !== undefined) ? carb + ' g' : '-';
        document.getElementById('valFat').textContent = (fat !== null && fat !== undefined) ? fat + ' g' : '-';
        grid.classList.remove('d-none');
        if (noText) {
          noText.classList.add('d-none');
        }
      })
      .catch(function () {
        alertBox.classList.remove('d-none');
      })
      .finally(function () {
        if (btnNutrition) {
          setTimeout(function () {
            btnNutrition.disabled = false;
            btnNutrition.textContent = 'Refresh via API';
          }, 800);
        }
      });
  }

  if (btnNutrition) {
    btnNutrition.addEventListener('click', function () {
      loadNutritionFromApi(this.getAttribute('data-food'));
    });
  }

  // render Leaflet pickup map
  var mapBox = document.getElementById('pickupMap');
  var mapAlert = document.getElementById('mapAlert');

  function renderMapPin(lat, lng, hubName, addressText) {
    if (typeof L === 'undefined') {
      mapAlert.classList.remove('d-none');
      mapBox.classList.add('d-none');
      return;
    }
    var map = L.map('pickupMap').setView([lat, lng], 15);
    var tiles = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; OpenStreetMap contributors'
    });
    tiles.on('tileerror', function () {
      mapAlert.classList.remove('d-none');
    });
    tiles.addTo(map);

    var popupNode = document.createElement('div');
    var titleEl = document.createElement('strong');
    titleEl.textContent = hubName;
    popupNode.appendChild(titleEl);
    if (addressText) {
      popupNode.appendChild(document.createElement('br'));
      popupNode.appendChild(document.createTextNode(addressText));
    }
    L.marker([lat, lng]).addTo(map).bindPopup(popupNode).openPopup();
  }

  if (mapBox) {
    var rawLat = mapBox.getAttribute('data-lat');
    var rawLng = mapBox.getAttribute('data-lng');
    var hubName = mapBox.getAttribute('data-hub');
    var addressText = mapBox.getAttribute('data-address');
    var hasNutrition = mapBox.getAttribute('data-has-nutrition');

    if (hasNutrition === '0' && btnNutrition) {
      loadNutritionFromApi(btnNutrition.getAttribute('data-food'));
    }

    if (rawLat !== '' && rawLng !== '' && !isNaN(rawLat) && !isNaN(rawLng)) {
      renderMapPin(parseFloat(rawLat), parseFloat(rawLng), hubName, addressText);
    } else if (addressText !== '') {
      // fallback to geocode API if hub coordinates are missing
      fetch('../api/api_geocode.php?address=' + encodeURIComponent(addressText))
        .then(function (res) {
          if (!res.ok) {
            throw new Error('Geocode failed');
          }
          return res.json();
        })
        .then(function (data) {
          var gLat = data.latitude !== undefined ? data.latitude : data.lat;
          var gLng = data.longitude !== undefined ? data.longitude : (data.lon !== undefined ? data.lon : data.lng);
          if (data.success === false || data.error || gLat === undefined || gLng === undefined) {
            throw new Error('Invalid coordinates');
          }
          renderMapPin(parseFloat(gLat), parseFloat(gLng), hubName, addressText);
        })
        .catch(function () {
          mapAlert.classList.remove('d-none');
          mapBox.classList.add('d-none');
        });
    } else {
      mapAlert.classList.remove('d-none');
      mapBox.classList.add('d-none');
    }
  }
});
</script>

<?php include '../includes/footer.php'; ?>
