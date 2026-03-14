<?php
require_once __DIR__ . '/config.php';

function writeLog(string $level, string $message, array $context = []): void {
    $dir = dirname(LOG_PATH);
    if (!is_dir($dir)) mkdir($dir, 0755, true);

    $date = date('Y-m-d H:i:s');
    $ctx = empty($context) ? '' : ' ' . json_encode($context);
    $line = "[$date] [$level] $message$ctx" . PHP_EOL;

    file_put_contents(LOG_PATH, $line, FILE_APPEND | LOCK_EX);

    // Manter apenas ultimas 500 linhas
    $lines = file(LOG_PATH);
    if (count($lines) > 500) {
        file_put_contents(LOG_PATH, implode('', array_slice($lines, -500)));
    }
}

function getLogs(int $lines = 50): array {
    if (!file_exists(LOG_PATH)) return [];
    $all = file(LOG_PATH);
    return array_reverse(array_slice($all, -$lines));
}
