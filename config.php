<?php
/**
 * Application Configuration
 * Ugenya TVC Career, Innovation & Cultural Week
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Africa/Nairobi');
error_reporting(E_ALL);
ini_set('display_errors', 1);

define('SITE_NAME', 'Ugenya TVC Career Week');
define('SITE_URL', '');
define('SITE_EMAIL', 'info@ugenyatvc.ac.ke');

/* Event dates: 2 November – 7 November */
define('EVENT_START', '2026-11-02 00:00:00');
define('EVENT_END',   '2026-11-07 23:59:59');

/* ============================================
   DATABASE — InfinityFree credentials
   ============================================ */
define('DB_HOST', 'sql305.infinityfree.com');
define('DB_USER', 'if0_43087785');
define('DB_PASS', 'Rian2025');
define('DB_NAME', 'if0_43087785_career');
define('DB_PORT', 3306);

/* Security */
define('SESSION_TIMEOUT', 3600);
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOCKOUT_TIME', 900);