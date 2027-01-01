<?php
// Shared event form used by events/add.php and events/edit.php
if (!isset($event)) {
    exit;
}

$hubListRes = mysqli_query($conn, "SELECT hub_id, hub_name, city FROM hubs ORDER BY hub_name ASC");
$statusOptions = ['Open', 'Full', 'Completed', 'Cancelled'];
$startVal = $event['start_time'] !== '' ? substr($event['start_time'], 0, 5) : '';
$endVal = $event['end_time'] !== '' ? substr($event['end_time'], 0, 5) : '';
?>

<?php foreach ($errors as $err): ?>
  <div class="alert alert-danger py-2"><?= e($err) ?></div>
<?php endforeach; ?>

<form method="post" class="needs-validation" novalidate>
  <input type="hidden" name="csrf_token" value="<?= e(event_csrf_token()) ?>">
  <div class="row g-3">
    <div class="col-12">
      <label for="title" class="form-label fw-semibold small">Event Title</label>
      <input
        type="text"
        class="form-control"
        id="title"
        name="title"
        maxlength="150"
        placeholder="e.g., Weekend Community Free Food Sharing!"
        value="<?= e($event['title']) ?>"
        required
      >
      <div class="invalid-feedback">Please enter an event title.</div>
    </div>

    <!-- For Date, Start Time, End Time, Status section  -->
    <div class="col-md-3">
      <label for="event_date" class="form-label fw-semibold small">Event Date</label>
      <input
        type="date"
        class="form-control"
        id="event_date"
        name="event_date"
        value="<?= e($event['event_date']) ?>"
        <?= empty($id) ? 'min="' . e(date('Y-m-d')) . '"' : '' ?>
        required
      >
      <div class="invalid-feedback">Please pick a valid event date.</div>
    </div>

    <div class="col-md-3">
      <label for="start_time" class="form-label fw-semibold small">Start Time</label>
      <input
        type="time"
        class="form-control"
        id="start_time"
        name="start_time"
        value="<?= e($startVal) ?>"
        required
      >
      <div class="invalid-feedback">Please enter a start time.</div>
    </div>

    <div class="col-md-3">
      <label for="end_time" class="form-label fw-semibold small">End Time</label>
      <input
        type="time"
        class="form-control"
        id="end_time"
        name="end_time"
        value="<?= e($endVal) ?>"
        required
      >
      <div class="invalid-feedback">End time must be later than start time.</div>
    </div>

    <div class="col-md-3">
      <label for="status" class="form-label fw-semibold small">Status</label>
      <select class="form-select" id="status" name="status" required>
        <?php foreach ($statusOptions as $st): ?>
          <option value="<?= e($st) ?>" <?= $event['status'] === $st ? 'selected' : '' ?>>
            <?= e($st) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <!-- Location Name, City, Max Volunteers part -->
    <div class="col-md-6">
      <label for="location_name" class="form-label fw-semibold small">Venue / Location Name</label>
      <input
        type="text"
        class="form-control"
        id="location_name"
        name="location_name"
        maxlength="150"
        placeholder="e.g., Dewan Serbaguna Pekan"
        value="<?= e($event['location_name']) ?>"
        required
      >
      <div class="invalid-feedback">Please enter the venue name.</div>
    </div>

    <div class="col-md-3">
      <label for="city" class="form-label fw-semibold small">City</label>
      <input
        type="text"
        class="form-control"
        id="city"
        name="city"
        maxlength="100"
        placeholder="e.g., Pekan"
        value="<?= e($event['city']) ?>"
        required
      >
      <div class="invalid-feedback">Please enter the city.</div>
    </div>

    <div class="col-md-3">
      <label for="max_volunteers" class="form-label fw-semibold small">Max Volunteers</label>
      <input
        type="number"
        class="form-control"
        id="max_volunteers"
        name="max_volunteers"
        min="1"
        max="500"
        value="<?= e($event['max_volunteers']) ?>"
        required
      >
      <div class="invalid-feedback">Enter a number between 1 and 500.</div>
    </div>

    <!-- Full Address + Optional Linked Hub -->
    <div class="col-md-8">
      <label for="address" class="form-label fw-semibold small">Full Address</label>
      <input
        type="text"
        class="form-control"
        id="address"
        name="address"
        maxlength="255"
        placeholder="e.g., Jalan Sultan Ahmad, 26600 Pekan, Pahang"
        value="<?= e($event['address']) ?>"
        required
      >
      <div class="invalid-feedback">Please enter the full address.</div>
    </div>

    <div class="col-md-4">
      <label for="hub_id" class="form-label fw-semibold small">Linked Hub (Optional)</label>
      <select class="form-select" id="hub_id" name="hub_id">
        <option value="">None</option>
        <?php while ($h = mysqli_fetch_assoc($hubListRes)): ?>
          <option value="<?= (int) $h['hub_id'] ?>" <?= (string) $event['hub_id'] === (string) $h['hub_id'] ? 'selected' : '' ?>>
            <?= e($h['hub_name']) ?> (<?= e($h['city']) ?>)
          </option>
        <?php endwhile; ?>
      </select>
    </div>

    <!-- Description -->
    <div class="col-12">
      <label for="description" class="form-label fw-semibold small">Description</label>
      <textarea
        class="form-control"
        id="description"
        name="description"
        rows="5"
        placeholder="Describe what food will be shared and what volunteers will help with..."
        required
      ><?= e($event['description']) ?></textarea>
      <div class="invalid-feedback">Please enter an event description.</div>
    </div>
  </div>

  <!-- Map Location Section -->
  <div class="mt-4 pt-3 border-top">
    <h2 class="h6 fw-bold mb-1">Map Location</h2>
    <p class="small text-muted-fb mb-2">
      Press <strong>Find address on map</strong> to look up coordinates with Geoapify, or click anywhere on the map to place the pin yourself.
    </p>

    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
      <button type="button" id="findAddressBtn" class="btn btn-outline-primary btn-sm">
        <i class="bi bi-geo-alt me-1"></i>Find address on map
      </button>
      <div id="geocodeStatus" role="status" class="flex-grow-1"></div>
    </div>

    <div id="eventFormMap" class="map-fb mb-3"></div>

    <div class="row g-3">
      <div class="col-md-6">
        <label for="latitude" class="form-label fw-semibold small">Latitude</label>
        <input
          type="number"
          step="any"
          min="-90"
          max="90"
          class="form-control"
          id="latitude"
          name="latitude"
          value="<?= e($event['latitude']) ?>"
        >
      </div>
      <div class="col-md-6">
        <label for="longitude" class="form-label fw-semibold small">Longitude</label>
        <input
          type="number"
          step="any"
          min="-180"
          max="180"
          class="form-control"
          id="longitude"
          name="longitude"
          value="<?= e($event['longitude']) ?>"
        >
      </div>
    </div>
  </div>

  <!-- Centered Larger Action Buttons -->
  <div class="d-flex justify-content-center gap-3 mt-4 pt-2">
    <button type="submit" class="btn btn-primary btn-lg px-4">
      <?= e($buttonText) ?>
    </button>
    <a href="<?= e($cancelUrl) ?>" class="btn btn-outline-primary btn-lg px-4">Cancel</a>
  </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const latInput = document.getElementById('latitude');
  const lngInput = document.getElementById('longitude');
  const statusBox = document.getElementById('geocodeStatus');
  const findBtn = document.getElementById('findAddressBtn');

  const map = L.map('eventFormMap').setView([3.68, 103.35], 9);
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap contributors'
  }).addTo(map);

  let marker = null;

  function showStatus(type, text) {
    statusBox.className = 'alert alert-' + type + ' py-1 px-3 mb-0 small';
    statusBox.textContent = text;
  }

  function placePin(lat, lng) {
    latInput.value = Number(lat).toFixed(7);
    lngInput.value = Number(lng).toFixed(7);
    if (marker) {
      map.removeLayer(marker);
    }
    marker = L.marker([lat, lng]).addTo(map);
  }

  if (latInput.value !== '' && lngInput.value !== '') {
    placePin(latInput.value, lngInput.value);
    map.setView([latInput.value, lngInput.value], 15);
  }

  map.on('click', function (e) {
    placePin(e.latlng.lat, e.latlng.lng);
  });

  findBtn.addEventListener('click', function () {
    const address = document.getElementById('address').value.trim();
    const city = document.getElementById('city').value.trim();
    const query = [address, city, 'Malaysia'].filter(Boolean).join(', ');

    if (address === '' && city === '') {
      showStatus('warning', 'Please type an address or city first.');
      return;
    }

    findBtn.disabled = true;
    showStatus('info', 'Searching address...');

    fetch('../api/api_geocode.php?address=' + encodeURIComponent(query))
      .then(function (res) { return res.json(); })
      .then(function (data) {
        if (data.success) {
          placePin(data.latitude, data.longitude);
          map.setView([data.latitude, data.longitude], 16);
          showStatus('success', 'Found: ' + data.formatted);
        } else {
          showStatus('warning', data.message || 'Address not found. Click the map to place the pin.');
        }
      })
      .catch(function () {
        showStatus('warning', 'Map lookup is unavailable right now. Click the map to place the pin manually.');
      })
      .finally(function () {
        findBtn.disabled = false;
      });
  });
});
</script>
