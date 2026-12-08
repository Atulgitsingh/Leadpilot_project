<?php
declare(strict_types=1);

/*
 * Update these values to match your local MySQL setup.
 * XAMPP defaults: host=127.0.0.1, database=leadpilot, username=root, password=""
 */
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'leadpilot');
define('DB_USER', 'root');
define('DB_PASS', '');
define('APP_NAME', 'LeadPilot');
define('APP_URL', ''); // Keep blank for localhost subfolder installations.
date_default_timezone_set('Asia/Kolkata');

/* Official WhatsApp Cloud API settings. Keep tokens server-side. */
define('WHATSAPP_ACCESS_TOKEN', '');
define('WHATSAPP_PHONE_NUMBER_ID', '');
define('WHATSAPP_API_VERSION', 'v22.0');
