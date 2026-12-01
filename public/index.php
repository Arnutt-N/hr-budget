<?php
/**
 * HR Budget Management System
 * 
 * Application Entry Point
 */

// Report errors into PHP's log, but do NOT display them to end users.
// APP_DEBUG (read after .env loads below) can opt-in to on-screen display.
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// Define base path
define('BASE_PATH', dirname(__DIR__));

// Autoload dependencies
require_once __DIR__ . '/../vendor/autoload.php';

// Register Error Handler
App\Core\ErrorHandler::register();

// Load environment variables
$dotenv = Dotenv\Dotenv::createImmutable(BASE_PATH);
$dotenv->safeLoad();

// Define base URL for the application.
// Derive the base path from the running script's directory so the app works
// under ANY subdirectory (Laragon /hr_budget/public, Plesk /hr-budget, …) or at
// the document root — never hardcode a single deployment path. Mirrors
// View::baseUrl() so links built either way agree. HTTP_HOST is client-supplied,
// so accept only a hostname / bracketed IPv6 with an optional port; anything
// else falls back to localhost instead of poisoning redirects or cookie hosts.
$host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
if (preg_match('/^(?:[A-Za-z0-9._-]+|\[[0-9A-Fa-f:.]+\])(?::\d{1,5})?$/', $host) !== 1) {
    $host = 'localhost';
}
$protocol = App\Core\Request::isHttps() ? 'https' : 'http';
$scriptDir = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])) : '';
$basePath = ($scriptDir === '/' || $scriptDir === '.') ? '' : rtrim($scriptDir, '/');
define('BASE_URL', $protocol . '://' . $host . $basePath);

// Set timezone
date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'Asia/Bangkok');

// Opt-in to on-screen errors ONLY when explicitly in debug mode.
// Accept common truthy forms ("true", "1") from .env.
$__debug = filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOLEAN);
if ($__debug) {
    ini_set('display_errors', '1');
}

// Apply CORS middleware for /api/* requests (must run BEFORE Auth::init
// because Auth starts a session and sends Set-Cookie which complicates preflight).
$__requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '';
if (str_contains($__requestPath, '/api/')) {
    \App\Api\Middleware\CorsMiddleware::apply();
}

// Initialize authentication. Stateless API calls need no PHP session: skipping
// init avoids a disk session lock and a PHPSESSID round trip on every request.
// ThaID OAuth keeps session state between its two legs.
$__needsSession = !str_contains($__requestPath, '/api/')
    || str_contains($__requestPath, '/auth/thaid/');
if ($__needsSession) {
    \App\Core\Auth::init();
}

// Release the PHP session file lock for API requests that don't mutate
// $_SESSION (everything except ThaID OAuth endpoints) so concurrent SPA
// requests don't serialize behind each other.
if ($__needsSession && str_contains($__requestPath, '/api/') && session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

// Apply baseline security headers to non-API (HTML / SPA) responses.
// API responses are owned by CorsMiddleware (applied above) and stay
// header-clean here so CORS/preflight behavior is unchanged.
if (!str_contains($__requestPath, '/api/')) {
    \App\Core\SecurityHeaders::applyBaseline();
}

// Load routes
require BASE_PATH . '/routes/web.php';

// Dispatch request
\App\Core\Router::dispatch();
