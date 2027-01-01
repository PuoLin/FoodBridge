<?php
require_once __DIR__ . '/common.php';
require_login();
$id = 0;
$saved = ['food_name'=>'', 'category'=>'', 'quantity'=>1, 'unit'=>'packs',
    'expiry_date'=>'', 'hub_id'=>null, 'pickup_notes'=>'', 'usda_fdc_id'=>null,
    'calories_kcal'=>null, 'protein_g'=>null, 'carbs_g'=>null, 'fat_g'=>null];
require __DIR__ . '/food_form.php';
