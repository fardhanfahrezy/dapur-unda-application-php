<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Core\LoggerFactory;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Shared\Exceptions\HttpException;
use Dotenv\Dotenv;

$dotenv = Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();
date_default_timezone_set((string) ($_ENV['APP_TIMEZONE'] ?? 'Asia/Jakarta'));

try {
    $router = new Router();
    $registerRoutes = require dirname(__DIR__) . '/routes/api.php';
    $registerRoutes($router);

    $request = Request::capture();
    $router->dispatch($request);
} catch (HttpException $e) {
    Response::json($e->getStatusCode(), false, $e->getMessage(), null, $e->getErrors());
} catch (Throwable $e) {
    LoggerFactory::get()->error('Unhandled server exception', [
        'message' => $e->getMessage(),
        'file'    => $e->getFile(),
        'line'    => $e->getLine(),
    ]);
    Response::json(500, false, 'Terjadi kesalahan internal pada server.');
}
