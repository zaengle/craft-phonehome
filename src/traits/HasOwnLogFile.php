<?php

namespace zaengle\phonehome\traits;

use Illuminate\Support\Facades\Log;

/**
 * Writes the plugin's messages to the site's Laravel log, prefixed with the plugin's handle.
 *
 * Nothing here may go through Craft's Yii logger. With `craftcms/yii2-adapter`, a message logged that
 * way also writes a dump of the request and environment to the log, secrets included.
 */
trait HasOwnLogFile
{
    public static function info(string|array $message): void
    {
        Log::info(self::formatLogMessage($message));
    }

    public static function warning(string|array $message): void
    {
        Log::warning(self::formatLogMessage($message));
    }

    public static function error(string|array $message): void
    {
        Log::error(self::formatLogMessage($message));
    }

    private static function formatLogMessage(string|array $message): string
    {
        return '[phonehome] ' . (is_array($message) ? json_encode($message) : $message);
    }
}
