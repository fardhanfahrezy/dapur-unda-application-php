<?php

declare(strict_types=1);

namespace App\Core;

use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;

final class LoggerFactory
{
    private static ?Logger $logger = null;

    public static function get(): Logger
    {
        if (self::$logger instanceof Logger) {
            return self::$logger;
        }

        $logDir = dirname(__DIR__, 2) . '/storage/logs';
        if (!is_dir($logDir)) {
            mkdir($logDir, 0775, true);
        }

        $logger = new Logger('pos_bakery');
        $logger->pushHandler(new StreamHandler($logDir . '/app.log', Level::Debug));
        self::$logger = $logger;

        return $logger;
    }
}
