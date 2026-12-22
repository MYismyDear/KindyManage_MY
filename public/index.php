<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/autoload.php';

use App\Helpers\Config;
use App\Helpers\I18n;
use App\Http\Request;
use App\Http\Response;
use App\Security\SessionManager;

SessionManager::start();
I18n::setLocale(I18n::resolveFromRequest(null, null, $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? null));

try {
    /** @var \App\Http\Router $router */
    $router = require BASE_PATH . '/routes/web.php';
    $request = Request::capture();
    $response = $router->dispatch($request);
    $response->send();
} catch (Throwable $e) {
    $debug = (bool) Config::get('app.debug', false);
    $logsPath = (string) Config::get('app.logs_path', BASE_PATH . '/storage/logs');
    if (!is_dir($logsPath)) {
        @mkdir($logsPath, 0750, true);
    }
    @file_put_contents(
        $logsPath . '/app_error.log',
        sprintf("[%s] %s in %s:%d\n", utc_now(), $e->getMessage(), $e->getFile(), $e->getLine()),
        FILE_APPEND | LOCK_EX
    );

    $body = $debug
        ? '<pre>' . e($e->getMessage() . "\n" . $e->getTraceAsString()) . '</pre>'
        : '<h1>500 Internal Server Error</h1><p>An unexpected error occurred. Please try again later.</p>';
    Response::html($body, 500)->send();
}
