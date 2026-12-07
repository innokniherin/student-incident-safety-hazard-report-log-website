<?php
/**
 * Router for PHP's built-in web server (it ignores .htaccess files):
 *     php -S localhost:8080 router.php
 * Keeps the private folders private; everything else is served normally.
 */
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (preg_match('#^/(uploads|includes|config|database)(/|$)#i', $path) || preg_match('#/\.ht#i', $path)) {
    http_response_code(403);
    echo 'Forbidden';
    return true;
}
return false;
