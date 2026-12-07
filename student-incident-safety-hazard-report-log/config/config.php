<?php
/**
 * Application configuration.
 * Edit these values to match your MySQL / MariaDB setup (XAMPP defaults shown).
 * Each value can also be set through an environment variable of the same name.
 */
declare(strict_types=1);

define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'incident_log');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');

define('APP_NAME', 'Student Incident, Safety & Hazard Report Log');
define('APP_SHORT', 'Campus Safety Log');
define('APP_TIMEZONE', 'Asia/Manila');

// Evidence photo uploads
define('UPLOAD_DIR', dirname(__DIR__) . '/uploads/');
define('UPLOAD_MAX_BYTES', 3 * 1024 * 1024); // 3 MB
define('UPLOAD_TYPES', ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif']);

// Login throttling
define('LOGIN_MAX_ATTEMPTS', 5);
define('LOGIN_LOCK_SECONDS', 300);

// Author 
define('AUTHOR_NAME', 'Jacob John A. Ferrer Jr.');
define('AUTHOR_ROLE', 'Student Developer / System Author');
define('AUTHOR_COURSE', 'Bachelor of Science in Information Technology');
define('AUTHOR_SCHOOL', 'Nueva Vizcaya State University');
define('AUTHOR_COLLEGE', 'College of Information Technology Education');
define('AUTHOR_EMAIL', 'safety@university.edu.ph');
define('AUTHOR_PHONE', '+63 936 123 4567');
define('AUTHOR_ADDRESS', 'Office of Campus Safety, Main Campus');
define('OFFICE_HOURS', 'Monday - Friday, 8:00 AM - 5:00 PM');
