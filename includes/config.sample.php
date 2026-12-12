<?php
define('DB_HOST', 'localhost');
define('DB_NAME', 'pawguard');
define('DB_USER', 'root');
define('DB_PASS', '');

define('SITE_NAME', 'PawGuard');
define('OTP_MINUTES', 5);          // minutes before mag expire ang otp

// Auto log-out after this much idle time. Change only these two lines.
define('IDLE_TIME', 10);           // the number
define('IDLE_UNIT', 'minutes');    // 'seconds', 'minutes' or 'hours'
$idleUnitSeconds = ['seconds' => 1, 'minutes' => 60, 'hours' => 3600];
define('IDLE_SECONDS', IDLE_TIME * ($idleUnitSeconds[strtolower(IDLE_UNIT)] ?? 60));

define('LOCK_SECONDS', [15, 30, 60]); // lock time after 3, 6, 9 wrong tries
define('IP_BLOCK_MINUTES', 1);       // IP is blocked this long if the user keeps trying after the last lock
define('PET_TYPES', ['Dog', 'Cat', 'Bird', 'Rabbit', 'Other']);

// Email (Gmail SMTP) settings for sending OTP codes
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_USER', 'your_email@gmail.com');
define('SMTP_PASS', 'your_app_password'); // app password nako
define('SMTP_PORT', 587);
define('MAIL_FROM_NAME', 'PAWGUARD');
