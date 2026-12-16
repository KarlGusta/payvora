
<?php

define('APP_NAME', 'Payvora');
define('APP_URL', 'http://localhost/payvora');
define('APP_VERSION', '1.0.0');

define('APP_ENV', 'development');
define('APP_DEBUG', true);

date_default_timezone_set('Africa/Nairobi');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
