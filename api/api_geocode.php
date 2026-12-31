<?php
// Tukar alamat jadi latitude dan longitude guna Geoapify.
// Cara guna: api/api_geocode.php?address=Pekan, Pahang
// Browser panggil fail ini, dan fail ini yang panggil Geoapify. Jadi API key tak nampak dalam browser.
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/auth_check.php';

// Hantar jawapan dalam bentuk JSON, kemudian berhenti
function send_json($code, $data)
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// Masalah 1: belum login (supaya orang luar tak habiskan kuota API group)
if (!is_logged_in()) {
    send_json(401, ['success' => false, 'message' => 'Please log in first.']);
}

// Masalah 2: alamat kosong
$address = trim($_GET['address'] ?? '', " ,");
if ($address == '') {
    send_json(400, ['success' => false, 'message' => 'Please enter an address first.']);
}

// Masalah 3: API key belum diisi dalam config.php
if (GEOAPIFY_API_KEY == '' || GEOAPIFY_API_KEY == 'YOUR_GEOAPIFY_API_KEY_HERE') {
    send_json(500, ['success' => false, 'message' => 'Geoapify API key is not set in config.php. Click the map to place the pin.']);
}

// Bina URL. countrycode:my maksudnya cari dalam Malaysia sahaja
$url = 'https://api.geoapify.com/v1/geocode/search?' . http_build_query([
    'text' => $address,
    'filter' => 'countrycode:my',
    'limit' => 1,
    'format' => 'json',
    'apiKey' => GEOAPIFY_API_KEY,
]);

// Panggil Geoapify, tunggu paling lama 10 saat.
// file_get_contents memang ada dalam PHP, jadi tak perlu extension cURL.
$context = stream_context_create(['http' => ['timeout' => 10]]);
// Tanda @ sorokkan amaran PHP, sebab amaran itu tunjuk URL sekali dengan API key
$response = @file_get_contents($url, false, $context);

// Masalah 4: tiada internet, API key salah, atau Geoapify ada masalah (semua ini pulangkan false)
if ($response === false) {
    // Simpan sebab sebenar dalam log Apache/PHP, tanpa API key
    $reason = error_get_last()['message'] ?? 'unknown error';
    error_log('Geocode failed: ' . str_replace(urlencode(GEOAPIFY_API_KEY), '[key]', $reason));
    send_json(502, ['success' => false, 'message' => 'Map service is not available right now. Click the map to place the pin.']);
}

// Masalah 5: alamat tak dijumpai
$data = json_decode($response, true);
if (empty($data['results'])) {
    send_json(404, ['success' => false, 'message' => 'Address not found. Try a simpler address, or click the map.']);
}

// Berjaya
$place = $data['results'][0];
send_json(200, [
    'success' => true,
    'latitude' => $place['lat'],
    'longitude' => $place['lon'],
    'formatted' => $place['formatted'],
]);
