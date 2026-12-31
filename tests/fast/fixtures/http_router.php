<?php

declare(strict_types=1);

/**
 * HttpTest 专用测试路由（PHP 内置服务器）
 */
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if ($path === '/redir') {
    header('Location: /echo?redirected=1', true, 302);
    exit;
}

if ($path === '/setcookie') {
    setcookie('fasttest_cookie', 'abc123', 0, '/');
    echo 'cookie-set';
    exit;
}

if ($path === '/headers') {
    http_response_code((int)($_GET['code'] ?? 200));
    header('X-Custom: yes');
    echo 'status-body';
    exit;
}

if ($path === '/async_record') {
    $record = getenv('FA_HTTP_RECORD_FILE');
    if ($record) {
        $entry = [
            'method' => $_SERVER['REQUEST_METHOD'],
            'uri'    => $_SERVER['REQUEST_URI'],
            'query'  => $_GET,
            'body'   => file_get_contents('php://input'),
        ];
        file_put_contents($record, json_encode($entry, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
    }
    echo 'recorded';
    exit;
}

if ($path === '/download') {
    require_once __DIR__ . '/../bootstrap.php';
    $file = rtrim(sys_get_temp_dir(), '/\\') . '/fast_http_download_测试.txt';
    file_put_contents($file, 'download-content-中文');
    \fast\Http::sendToBrowser($file, false, true);
    exit;
}

$headers = [];
foreach (getallheaders() as $name => $value) {
    $headers[strtolower($name)] = $value;
}

$files = [];
foreach ($_FILES as $field => $info) {
    if (is_array($info['tmp_name'])) {
        continue;
    }
    $files[$field] = [
        'name'    => $info['name'],
        'type'    => $info['type'],
        'size'    => $info['size'],
        'error'   => $info['error'],
        'content' => is_file($info['tmp_name']) ? (string)file_get_contents($info['tmp_name']) : '',
    ];
}

header('Content-Type: application/json');
echo json_encode([
    'method'  => $_SERVER['REQUEST_METHOD'],
    'uri'     => $_SERVER['REQUEST_URI'],
    'query'   => $_GET,
    'headers' => $headers,
    'body'    => file_get_contents('php://input'),
    'post'    => $_POST,
    'files'   => $files,
    'cookies' => $_COOKIE,
]);
