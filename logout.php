<?php
/**
 * AER Survey Panel Router — Report Portal Logout
 */

declare(strict_types=1);

define('AER_ROUTER', true);

require_once __DIR__ . '/config.php';
require_once INCLUDES_DIR . '/helpers.php';

reportLogout();
redirect('login.php');
