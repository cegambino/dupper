<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

function api_json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function api_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return [];
    }
    try {
        $d = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        return is_array($d) ? $d : [];
    } catch (Throwable) {
        return [];
    }
}

function api_require_admin(): void
{
    if (empty($_SESSION['admin'])) {
        api_json_out(['error' => 'Nicht angemeldet.'], 401);
    }
}

function api_rate_check(string $key, int $max, int $windowSec): bool
{
    $dir = APP_PATH . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'ratelimit';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $file = $dir . DIRECTORY_SEPARATOR . preg_replace('/[^a-zA-Z0-9_-]/', '_', $key) . '.json';
    $now = time();
    $data = ['t' => $now, 'n' => 0];
    if (is_readable($file)) {
        $j = json_decode((string) file_get_contents($file), true);
        if (is_array($j) && isset($j['t'], $j['n'])) {
            if ($now - (int) $j['t'] < $windowSec) {
                $data = $j;
            }
        }
    }
    if ($now - (int) $data['t'] >= $windowSec) {
        $data = ['t' => $now, 'n' => 0];
    }
    $data['n'] = (int) $data['n'] + 1;
    file_put_contents($file, json_encode($data));
    return $data['n'] <= $max;
}
