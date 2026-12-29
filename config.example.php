<?php
/**
 * FoodBridge — Configuration Template
 *
 * SETUP INSTRUCTIONS (for every team member):
 * 1. Copy this file and rename the copy to: config.php
 * 2. Update the database credentials and API keys inside config.php
 * 3. NEVER commit config.php to GitHub (it is listed in .gitignore)
 */

// Base URL path:
// - Local XAMPP (http://localhost/FoodBridge): '/FoodBridge'
// - Online Hosting at domain root (https://yoursite.com): ''
define('BASE_URL', '/FoodBridge');

// Database connection settings (XAMPP defaults shown below)
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'foodbridge');

// External API Keys (keep real keys only in config.php)
// 1. USDA FoodData Central API (free signup: https://fdc.nal.usda.gov/api-key-signup.html)
define('USDA_API_KEY', 'YOUR_USDA_API_KEY_HERE');

// 2. Geoapify Geocoding API (free signup: https://www.geoapify.com/)
define('GEOAPIFY_API_KEY', 'YOUR_GEOAPIFY_API_KEY_HERE');

// Environment mode: 'development' (XAMPP) or 'production' (Online Hosting)
define('APP_ENV', 'development');
