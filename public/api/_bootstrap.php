<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/db.php';
require_once dirname(__DIR__, 2) . '/app/helpers.php';
require_once dirname(__DIR__, 2) . '/app/OpenAlexClient.php';
require_once dirname(__DIR__, 2) . '/app/LLMClient.php';

set_exception_handler(function (Throwable $e): void {
    require_once dirname(__DIR__, 2) . '/app/config.php';
    $config = app_config();
    $debug = (bool)($config['app']['debug'] ?? false);
    json_response([
        'ok' => false,
        'error' => $e->getMessage(),
        'type' => $debug ? get_class($e) : null,
        'trace' => $debug ? array_slice(explode("\n", $e->getTraceAsString()), 0, 6) : null,
    ], 500);
});
