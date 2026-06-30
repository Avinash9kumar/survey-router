<?php
/**
 * AER Survey Panel Router — Report Portal Login
 */

declare(strict_types=1);

define('AER_ROUTER', true);

require_once __DIR__ . '/config.php';
require_once INCLUDES_DIR . '/helpers.php';
require_once INCLUDES_DIR . '/Logger.php';
require_once INCLUDES_DIR . '/GeoLookup.php';

$loginError = null;

try {
    requireReportRegionAccess();

    if (isReportAuthenticated()) {
        redirect('landing_report.php');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $username = validateReportUsername((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($username === null || !verifyReportCredentials($username, $password)) {
            $loginError = 'Invalid username or password.';
            Logger::warning('Report login failed', ['username' => (string) ($_POST['username'] ?? '')]);
        } else {
            reportLogin($username);
            Logger::info('Report login success', ['username' => $username]);
            redirect('landing_report.php');
        }
    }

    require VIEWS_DIR . '/login.php';

} catch (Throwable $e) {
    Logger::critical('Login page error', ['error' => $e->getMessage()]);
    http_response_code(500);
    $errorMessage = APP_DEBUG
        ? 'Error: ' . $e->getMessage()
        : 'A system error occurred. Please try again later.';
    require VIEWS_DIR . '/error.php';
}
