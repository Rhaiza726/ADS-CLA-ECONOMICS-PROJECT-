<?php
// Router for the isolated PHP CLI server used by Postman tests.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/' || $path === '/index.php'
    || preg_match('#^/(auth|api|dean|instructor)/[a-z-]+(?:_[a-z]+)*\.php$#D', $path)
    || preg_match('#^/assets/(css|js)/[a-z-]+\.(?:css|js)$#D', $path)) {
    return false;
}
http_response_code(404);
