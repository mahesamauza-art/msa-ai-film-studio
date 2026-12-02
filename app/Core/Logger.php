<?php
declare(strict_types=1);

namespace App\Core;

final class Logger
{
    public static function error(string $message): void
    {
        $line = '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
        @file_put_contents(APP_ROOT . '/storage/logs/app.log', $line, FILE_APPEND | LOCK_EX);
    }
}
