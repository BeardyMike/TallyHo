<?php

declare(strict_types=1);

use App\Controllers\ApiController;
use App\Controllers\HomeController;
use App\Controllers\HostController;
use App\Controllers\ModeratorController;
use App\Controllers\ParticipantController;
use App\Controllers\StageController;
use App\Support\Env;

spl_autoload_register(static function (string $class): void {
    $root = dirname(__DIR__);
    $map = [
        'App\\'    => $root . '/src/',
        'Config\\' => $root . '/config/',
    ];
    foreach ($map as $prefix => $baseDir) {
        if (str_starts_with($class, $prefix)) {
            $rel = str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            $file = $baseDir . $rel;
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    }
});

Env::load(dirname(__DIR__) . '/.env');
$appConfig = require dirname(__DIR__) . '/config/app.php';

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; script-src 'self'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none';");

session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
]);
session_start();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$basePath = parse_url($appConfig['base_url'], PHP_URL_PATH) ?: '';
if ($basePath !== '' && str_starts_with($uriPath, $basePath)) {
    $uriPath = substr($uriPath, strlen($basePath)) ?: '/';
}
$path = '/' . trim($uriPath, '/');
if ($path !== '/') {
    $path = rtrim($path, '/');
}

if ($method === 'GET' && $path === '/') {
    (new HomeController($appConfig))->index();
} elseif ($method === 'POST' && $path === '/join') {
    (new HomeController($appConfig))->joinSubmit();
} elseif ($method === 'GET' && preg_match('#^/room/(\d{6})$#', $path, $m)) {
    (new ParticipantController($appConfig))->room($m[1]);
} elseif ($method === 'GET' && preg_match('#^/stage/(\d{6})$#', $path, $m)) {
    (new StageController($appConfig))->show($m[1]);
} elseif ($method === 'GET' && preg_match('#^/moderate/(\d{6})$#', $path, $m)) {
    (new ModeratorController($appConfig))->show($m[1]);
} elseif ($method === 'POST' && preg_match('#^/api/moderate/(\d{6})/action$#', $path, $m)) {
    (new ModeratorController($appConfig))->action($m[1]);
} elseif ($method === 'GET' && $path === '/host') {
    (new HostController($appConfig))->dashboard();
} elseif ($method === 'POST' && $path === '/host/login') {
    (new HostController($appConfig))->login();
} elseif ($method === 'POST' && $path === '/host/logout') {
    (new HostController($appConfig))->logout();
} elseif ($method === 'POST' && $path === '/host/session') {
    (new HostController($appConfig))->createSession();
} elseif ($method === 'POST' && preg_match('#^/host/session/(\d+)/clone$#', $path, $m)) {
    (new HostController($appConfig))->cloneSession((int) $m[1]);
} elseif ($method === 'GET' && preg_match('#^/host/session/(\d+)$#', $path, $m)) {
    (new HostController($appConfig))->manageSession((int) $m[1]);
} elseif ($method === 'GET' && preg_match('#^/host/session/(\d+)/export$#', $path, $m)) {
    (new HostController($appConfig))->exportCsv((int) $m[1]);
} elseif ($method === 'GET' && preg_match('#^/api/session/(\d{6})/state$#', $path, $m)) {
    (new ApiController($appConfig))->state($m[1]);
} elseif ($method === 'GET' && preg_match('#^/api/session/(\d{6})/stream$#', $path, $m)) {
    (new ApiController($appConfig))->stream($m[1]);
} elseif ($method === 'POST' && preg_match('#^/api/session/(\d{6})/vote$#', $path, $m)) {
    (new ApiController($appConfig))->submitVote($m[1]);
} elseif ($method === 'POST' && preg_match('#^/api/session/(\d{6})/qa$#', $path, $m)) {
    (new ApiController($appConfig))->submitQa($m[1]);
} elseif ($method === 'POST' && preg_match('#^/api/session/(\d{6})/qa/(\d+)/upvote$#', $path, $m)) {
    (new ApiController($appConfig))->upvoteQa($m[1], (int) $m[2]);
} elseif ($method === 'POST' && preg_match('#^/api/session/(\d{6})/pulse$#', $path, $m)) {
    (new ApiController($appConfig))->submitPulse($m[1]);
} elseif ($method === 'POST' && preg_match('#^/api/host/session/(\d+)/action$#', $path, $m)) {
    (new ApiController($appConfig))->hostAction((int) $m[1]);
} else {
    http_response_code(404);
    echo '404 Not Found';
}
