<?php
// Dua fungsi yang dikongsi oleh add.php dan edit.php

// Ambil semua data borang hub
function read_hub_form()
{
    $hub = [];
    $fields = ['hub_name', 'address', 'city', 'state', 'operating_hours', 'contact_phone', 'description', 'status', 'latitude', 'longitude'];
    foreach ($fields as $field) {
        $hub[$field] = trim($_POST[$field] ?? '');
    }
    return $hub;
}

// Semak data. Pulangkan senarai masalah (kosong maksudnya semua okay)
function check_hub_form($hub)
{
    $errors = [];
    if ($hub['hub_name'] == '' || $hub['address'] == '' || $hub['city'] == '' || $hub['state'] == '' || $hub['operating_hours'] == '') {
        $errors[] = 'Please fill in name, address, city, state and operating hours.';
    }
    if (mb_strlen($hub['hub_name']) > 150 || mb_strlen($hub['address']) > 255 || mb_strlen($hub['city']) > 100
        || mb_strlen($hub['state']) > 100 || mb_strlen($hub['operating_hours']) > 120 || mb_strlen($hub['contact_phone']) > 20) {
        $errors[] = 'One of the fields is too long.';
    }
    if ($hub['status'] != 'Open' && $hub['status'] != 'Closed') {
        $errors[] = 'Please choose a valid status.';
    }

    // Lokasi boleh kosong, tapi kalau isi mesti kedua-duanya dan mesti nombor yang betul
    $lat = $hub['latitude'];
    $lng = $hub['longitude'];
    if ($lat != '' || $lng != '') {
        if (!is_numeric($lat) || !is_numeric($lng) || abs($lat) > 90 || abs($lng) > 180) {
            $errors[] = 'Please enter a valid latitude and longitude, or leave both empty.';
        }
    }
    return $errors;
}
