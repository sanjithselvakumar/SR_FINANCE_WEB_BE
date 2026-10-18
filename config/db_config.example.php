<?php
/**
 * db_config.php - Live Hosting Database Credentials
 * 
 * Instructions:
 * 1. If you are uploading this project to cPanel, Hostinger, or any live web hosting:
 * 2. Copy or rename this file to 'db_config.php' in the same 'config/' directory.
 * 3. Update the values below with your live MySQL database details.
 */

// Hostname (Usually 'localhost' in cPanel / Hostinger shared hosting)
define('DB_HOST', 'localhost');

// Your MySQL Database Name (e.g. u123456789_sr_finance)
define('DB_NAME', 'sr_finance');

// Your MySQL Database Username (e.g. u123456789_sr_user)
define('DB_USER', 'root');

// Your MySQL Database Password
define('DB_PASSWORD', '');

// Optional Port (default 3306)
define('DB_PORT', '3306');
