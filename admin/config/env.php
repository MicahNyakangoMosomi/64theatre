<?php
declare(strict_types=1);

if (!function_exists('hark_setting')) {
    function hark_setting(string $name, string $default = ''): string
    {
        static $values = null;
        if ($values === null) {
            $values = [];
            $envFile = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . '.env';
            if (is_file($envFile) && is_readable($envFile)) {
                foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $lineNumber => $line) {
                    if ($lineNumber === 0) $line = preg_replace('/^\xEF\xBB\xBF/', '', $line);
                    $line = trim($line);
                    if (str_starts_with($line, 'export ')) $line = substr($line, 7);
                    if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
                    [$key, $value] = explode('=', $line, 2);
                    $key = trim($key);
                    $value = trim($value);
                    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) continue;
                    if (strlen($value) >= 2 && (($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === "'" && str_ends_with($value, "'")))) {
                        $value = substr($value, 1, -1);
                    }
                    $values[$key] = $value;
                }
            }
        }

        $environmentValue = getenv($name);
        return $environmentValue !== false && $environmentValue !== ''
            ? $environmentValue
            : ($values[$name] ?? $default);
    }
}
