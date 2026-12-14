<?php

if (!defined('SILONG_BOOTSTRAPPED')) { http_response_code(404); exit; }

function enforceRequestRateLimit(): void
{
    $ip = clientIp();
    $rules = [['requests', 120, 60]];
    if (($_SERVER['SCRIPT_NAME'] ?? '') === '/silong/login.php' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $rules[] = ['login', 10, 300];
    }
    $dir = silongPrivateDir() . DIRECTORY_SEPARATOR . 'rate_limits';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        http_response_code(503);
        exit('Service temporarily unavailable.');
    }
    if (random_int(1, 100) === 1) {
        foreach (glob($dir . DIRECTORY_SEPARATOR . '*.json') ?: [] as $stale) {
            if (@filemtime($stale) < time() - 3600) { @unlink($stale); }
        }
    }
    foreach ($rules as [$scope, $limit, $window]) {
        $path = $dir . DIRECTORY_SEPARATOR . hash('sha256', $scope . '|' . $ip) . '.json';
        $file = @fopen($path, 'c+');
        if (!$file || !flock($file, LOCK_EX)) {
            if ($file) { fclose($file); }
            http_response_code(503);
            exit('Service temporarily unavailable.');
        }
        $now = time();
        $state = json_decode((string)stream_get_contents($file), true);
        if (!is_array($state) || !isset($state['start'], $state['count']) || $now - (int)$state['start'] >= $window) {
            $state = ['start' => $now, 'count' => 0];
        }
        $state['count']++;
        $encoded = json_encode($state);
        if (!ftruncate($file, 0)) {
            flock($file, LOCK_UN);
            fclose($file);
            http_response_code(503);
            exit('Service temporarily unavailable.');
        }
        rewind($file);
        if (fwrite($file, $encoded) === false || !fflush($file)) {
            flock($file, LOCK_UN);
            fclose($file);
            http_response_code(503);
            exit('Service temporarily unavailable.');
        }
        flock($file, LOCK_UN);
        fclose($file);
        if ($state['count'] > $limit) {
            header('Retry-After: ' . max(1, $window - ($now - (int)$state['start'])));
            http_response_code(429);
            exit('Too many requests. Please wait and try again.');
        }
    }
}
