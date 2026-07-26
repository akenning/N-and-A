<?php

declare(strict_types=1);

function load_env_file(string $path): array
{
    if (!is_file($path)) {
        return [];
    }

    $env = [];
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        $pos = strpos($line, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($line, 0, $pos));
        $value = trim(substr($line, $pos + 1));
        $value = trim($value, "\"'");
        $env[$key] = $value;
    }

    return $env;
}

function app_config(): array
{
    static $config = null;
    if ($config !== null) {
        return $config;
    }

    $rootDir = dirname(__DIR__);
    $env = array_merge(load_env_file($rootDir . '/.env.example'), load_env_file($rootDir . '/.env'));

    $config = [
        'app' => [
            'env' => $env['APP_ENV'] ?? 'local',
            'debug' => filter_var($env['APP_DEBUG'] ?? 'true', FILTER_VALIDATE_BOOLEAN),
        ],
        'db' => [
            'host' => $env['DB_HOST'] ?? '127.0.0.1',
            'port' => (int)($env['DB_PORT'] ?? 3306),
            'name' => $env['DB_NAME'] ?? 'ros_phase1',
            'user' => $env['DB_USER'] ?? 'root',
            'pass' => $env['DB_PASS'] ?? '',
            'charset' => $env['DB_CHARSET'] ?? 'utf8mb4',
        ],
        'openalex' => [
            'mailto' => $env['OPENALEX_MAILTO'] ?? '',
            'per_page' => max(1, min(25, (int)($env['OPENALEX_PER_PAGE'] ?? 5))),
        ],
        'llm' => [
            'api_url' => $env['LLM_API_URL'] ?? 'https://api.groq.com/openai/v1/chat/completions',
            'model' => $env['LLM_MODEL'] ?? 'llama-3.3-70b-versatile',
            'api_key' => $env['LLM_API_KEY'] ?? '',
            'timeout' => (int)($env['LLM_TIMEOUT'] ?? 60),
        ],
    ];

    return $config;
}
