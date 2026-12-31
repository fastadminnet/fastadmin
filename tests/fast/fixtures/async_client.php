<?php

declare(strict_types=1);

/**
 * 子进程：验证 Http::sendAsyncRequest 能在脚本结束时真正发出请求
 */
require_once __DIR__ . '/../bootstrap.php';

$base = $argv[1] ?? '';
$ok1 = \fast\Http::sendAsyncRequest($base . '/async_record?via=post', ['async' => 'ok'], 'POST');
$ok2 = \fast\Http::sendAsyncRequest($base . '/async_record?via=get', ['q' => '1'], 'GET');

echo ($ok1 && $ok2) ? 'SENT' : 'FAIL';
