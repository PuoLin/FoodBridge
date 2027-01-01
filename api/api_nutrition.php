<?php
// The proxy only needs the session and local configuration, not a MySQL connection.
require_once __DIR__ . '/../includes/auth_check.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function nutrition_error($status, $message)
{
    http_response_code($status);
    echo json_encode(['error' => $message]);
    exit;
}

// USDA Survey (FNDDS) reports nutrients per 100 g of edible food.
// Ignore other data types, serving sizes and nutrients with unexpected units.
function nutrition_values($item)
{
    if (!is_array($item) || ($item['dataType'] ?? '') !== 'Survey (FNDDS)'
        || !is_int($item['fdcId'] ?? null) || $item['fdcId'] < 1
        || !is_string($item['description'] ?? null) || trim($item['description']) === ''
        || !is_array($item['foodNutrients'] ?? null)) {
        return null;
    }
    $fields = [
        1003 => ['protein_g', 'G'],
        1004 => ['fat_g', 'G'],
        1005 => ['carbs_g', 'G'],
        1008 => ['calories_kcal', 'KCAL'],
        2047 => ['calories_kcal', 'KCAL']
    ];
    $values = ['calories_kcal'=>null, 'protein_g'=>null, 'carbs_g'=>null, 'fat_g'=>null];
    foreach ($item['foodNutrients'] as $nutrient) {
        $code = $nutrient['nutrientId'] ?? null;
        if (!is_int($code) || !isset($fields[$code])) {
            continue;
        }
        [$field, $unit] = $fields[$code];
        $amount = $nutrient['value'] ?? null;
        if (!is_string($nutrient['unitName'] ?? null) || strtoupper($nutrient['unitName']) !== $unit
            || (!is_int($amount) && !is_float($amount)) || $amount < 0
            || $amount > ($unit === 'G' ? 100 : 1000)) {
            continue;
        }
        if ($code !== 2047 || $values[$field] === null) {
            $values[$field] = round($amount, 2);
        }
    }
    if (count(array_filter($values, 'is_numeric')) === 0) {
        return null;
    }
    $values['usda_fdc_id'] = (string)$item['fdcId'];
    return $values;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    nutrition_error(405, 'Use GET for food searches.');
}
if (!is_logged_in()) {
    nutrition_error(401, 'Log in again to search USDA.');
}
$query = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
if (!preg_match('/^[^\p{C}]{1,150}$/u', $query)) {
    nutrition_error(400, 'Enter a food name of up to 150 characters.');
}
$config = __DIR__ . '/../config.php';
if (is_file($config)) {
    require_once $config;
}
if (!defined('USDA_API_KEY') || !is_string(USDA_API_KEY) || trim(USDA_API_KEY) === ''
    || USDA_API_KEY === 'YOUR_USDA_API_KEY_HERE' || !function_exists('curl_init')) {
    nutrition_error(503, 'USDA lookup is not configured.');
}
if (time() - ($_SESSION['food_search_time'] ?? 0) < 2) {
    nutrition_error(429, 'Please wait two seconds before searching again.');
}
$_SESSION['food_search_time'] = time();
$curl = curl_init('https://api.nal.usda.gov/fdc/v1/foods/search');
curl_setopt_array($curl, [
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Api-Key: ' . USDA_API_KEY],
    CURLOPT_POSTFIELDS => json_encode(['query'=>$query, 'dataType'=>['Survey (FNDDS)'], 'pageSize'=>8]),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 4,
    CURLOPT_TIMEOUT => 10
]);
$body = curl_exec($curl);
$status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
$timeout = curl_errno($curl) === CURLE_OPERATION_TIMEDOUT;
curl_close($curl);
if ($timeout) {
    nutrition_error(504, 'USDA took too long to respond.');
}
if ($status === 429) {
    nutrition_error(429, 'USDA search limit reached. Please try later.');
}
if ($status !== 200 || $body === false) {
    nutrition_error(502, 'Cannot reach USDA. Please try later.');
}
$data = json_decode($body, true);
// A JSON list must have consecutive numeric keys, including the empty list.
if (!is_array($data['foods'] ?? null) || array_values($data['foods']) !== $data['foods']) {
    nutrition_error(502, 'USDA returned an unexpected response.');
}

// Keep a small server-side list so a browser cannot submit invented nutrient values.
$results = [];
foreach (array_slice($data['foods'], 0, 8) as $item) {
    $values = nutrition_values($item);
    if (!$values) {
        continue;
    }
    $key = bin2hex(random_bytes(12));
    $choice = ['description'=>$item['description'], 'values'=>$values];
    $_SESSION['food_matches'][$key] = $choice + ['expires'=>time() + 1800];
    $results[] = $choice + ['key'=>$key];
}
if (!$results && $data['foods']) {
    nutrition_error(502, 'USDA returned no usable nutrition values.');
}
$_SESSION['food_matches'] = array_slice($_SESSION['food_matches'] ?? [], -32, null, true);
echo json_encode(['foods'=>$results]);
