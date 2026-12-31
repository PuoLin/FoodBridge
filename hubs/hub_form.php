<?php
// Borang hub yang dikongsi oleh add.php dan edit.php (macam navbar.php dikongsi semua page).
// Fail ini perlukan $hub, $errors dan $buttonText dari page yang memanggilnya.

// Kalau fail ini dibuka terus dalam browser, berhenti
if (!isset($hub)) {
    exit;
}

$states = ['Johor', 'Kedah', 'Kelantan', 'Melaka', 'Negeri Sembilan', 'Pahang', 'Perak', 'Perlis',
    'Pulau Pinang', 'Sabah', 'Sarawak', 'Selangor', 'Terengganu', 'Kuala Lumpur', 'Labuan', 'Putrajaya'];
?>

<?php foreach ($errors as $error): ?>
  <div class="alert alert-danger py-2"><?= e($error) ?></div>
<?php endforeach; ?>

<form method="post" class="needs-validation" novalidate>
  <div class="row">
    <div class="col-md-8 mb-3">
      <label for="hub_name" class="form-label">Hub name</label>
      <input type="text" class="form-control" id="hub_name" name="hub_name" maxlength="150" value="<?= e($hub['hub_name']) ?>" required>
      <div class="invalid-feedback">Please enter the hub name.</div>
    </div>
    <div class="col-md-4 mb-3">
      <label for="status" class="form-label">Status</label>
      <select class="form-select" id="status" name="status">
        <option value="Open" <?= $hub['status'] == 'Open' ? 'selected' : '' ?>>Open</option>
        <option value="Closed" <?= $hub['status'] == 'Closed' ? 'selected' : '' ?>>Closed</option>
      </select>
    </div>
    <div class="col-12 mb-3">
      <label for="address" class="form-label">Address</label>
      <input type="text" class="form-control" id="address" name="address" maxlength="255" value="<?= e($hub['address']) ?>" required>
      <div class="invalid-feedback">Please enter the address.</div>
    </div>
    <div class="col-md-6 mb-3">
      <label for="city" class="form-label">City</label>
      <input type="text" class="form-control" id="city" name="city" maxlength="100" value="<?= e($hub['city']) ?>" required>
      <div class="invalid-feedback">Please enter the city.</div>
    </div>
    <div class="col-md-6 mb-3">
      <label for="state" class="form-label">State</label>
      <select class="form-select" id="state" name="state" required>
        <option value="">Choose a state</option>
        <?php foreach ($states as $state): ?>
          <option value="<?= e($state) ?>" <?= $hub['state'] == $state ? 'selected' : '' ?>><?= e($state) ?></option>
        <?php endforeach; ?>
      </select>
      <div class="invalid-feedback">Please choose a state.</div>
    </div>
    <div class="col-md-6 mb-3">
      <label for="operating_hours" class="form-label">Operating hours</label>
      <input type="text" class="form-control" id="operating_hours" name="operating_hours" maxlength="120" placeholder="Mon–Fri, 9:00 AM – 5:00 PM" value="<?= e($hub['operating_hours']) ?>" required>
      <div class="invalid-feedback">Please enter the operating hours.</div>
    </div>
    <div class="col-md-6 mb-3">
      <label for="contact_phone" class="form-label">Contact phone (optional)</label>
      <input type="tel" class="form-control" id="contact_phone" name="contact_phone" maxlength="20" value="<?= e($hub['contact_phone']) ?>">
    </div>
    <div class="col-12 mb-3">
      <label for="description" class="form-label">Description (optional)</label>
      <textarea class="form-control" id="description" name="description" rows="3"><?= e($hub['description']) ?></textarea>
    </div>
  </div>

  <h2 class="h5 fw-bold">Map location</h2>
  <p class="text-muted-fb mb-2">Press the button to find the address, or click the map to place the pin yourself.</p>
  <button type="button" id="findButton" class="btn btn-outline-primary mb-2">Find address on map</button>
  <div id="findMessage" role="status"></div>
  <div id="map" class="map-fb mb-3"></div>
  <div class="row">
    <div class="col-md-6 mb-3">
      <label for="latitude" class="form-label">Latitude</label>
      <input type="number" step="any" min="-90" max="90" class="form-control" id="latitude" name="latitude" value="<?= e($hub['latitude']) ?>">
    </div>
    <div class="col-md-6 mb-3">
      <label for="longitude" class="form-label">Longitude</label>
      <input type="number" step="any" min="-180" max="180" class="form-control" id="longitude" name="longitude" value="<?= e($hub['longitude']) ?>">
    </div>
  </div>

  <button type="submit" class="btn btn-primary"><?= e($buttonText) ?></button>
  <a href="index.php" class="btn btn-outline-primary">Cancel</a>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const latInput = document.getElementById('latitude');
  const lngInput = document.getElementById('longitude');
  const message = document.getElementById('findMessage');

  const map = L.map('map').setView([3.8, 103.3], 8);
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap contributors'
  }).addTo(map);
  let marker = null;

  // Tunjuk mesej: 'info' biru, 'success' hijau, 'warning' kuning
  function showMessage(type, text) {
    message.className = 'alert alert-' + type + ' py-2';
    message.textContent = text;
  }

  // Letak pin dan isi kotak latitude/longitude
  function setPin(lat, lng) {
    latInput.value = Number(lat).toFixed(7);
    lngInput.value = Number(lng).toFixed(7);
    if (marker) {
      map.removeLayer(marker);
    }
    marker = L.marker([lat, lng]).addTo(map);
  }

  // Page edit: tunjuk pin yang dah disimpan
  if (latInput.value != '' && lngInput.value != '') {
    setPin(latInput.value, lngInput.value);
    map.setView([latInput.value, lngInput.value], 15);
  }

  map.on('click', function (event) {
    setPin(event.latlng.lat, event.latlng.lng);
  });

  // Butang: tanya api_geocode.php di mana alamat ini
  document.getElementById('findButton').addEventListener('click', function () {
    const address = document.getElementById('address').value + ', '
      + document.getElementById('city').value + ', '
      + document.getElementById('state').value;
    showMessage('info', 'Searching...');

    fetch('../api/api_geocode.php?address=' + encodeURIComponent(address))
      .then(function (response) { return response.json(); })
      .then(function (data) {
        if (data.success) {
          setPin(data.latitude, data.longitude);
          map.setView([data.latitude, data.longitude], 16);
          showMessage('success', 'Found: ' + data.formatted + '. Check that the pin is correct.');
        } else {
          showMessage('warning', data.message);
        }
      })
      .catch(function () {
        showMessage('warning', 'Could not search right now. Click the map to place the pin.');
      });
  });
});
</script>
