<?php

declare(strict_types=1);

namespace tests;

use CURLFile;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\TestDox;
use ReflectionClass;
use RuntimeException;
use tests\support\TestCase;

/**
 * 启动测试用 HTTP 服务（每个测试进程仅启动一次）
 *
 * @return array{base:string, record:string}
 */
function fast_http_test_server(): array
{
    static $info = null;
    if ($info !== null) {
        return $info;
    }

    $sock = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if (!$sock) {
        throw new RuntimeException('无法分配测试端口: ' . $errstr);
    }
    $address = stream_socket_get_name($sock, false);
    fclose($sock);
    $port = (int)substr((string)$address, strrpos((string)$address, ':') + 1);

    $fixtures = __DIR__ . '/fixtures';
    $router = $fixtures . '/http_router.php';
    $record = tempnam(sys_get_temp_dir(), 'fast_http_record_');
    $stdoutLog = tempnam(sys_get_temp_dir(), 'fast_http_stdout_');
    $stderrLog = tempnam(sys_get_temp_dir(), 'fast_http_stderr_');

    $env = array_merge(getenv(), [
        'XDEBUG_MODE'           => 'off',
        'FA_HTTP_RECORD_FILE'   => $record,
    ]);
    $descriptors = [
        0 => ['file', '/dev/null', 'r'],
        1 => ['file', $stdoutLog, 'w'],
        2 => ['file', $stderrLog, 'w'],
    ];
    $cmd = [PHP_BINARY, '-d', 'xdebug.mode=off', '-S', '127.0.0.1:' . $port, $router];
    $proc = proc_open($cmd, $descriptors, $pipes, FAST_TEST_ROOT, $env);
    if (!is_resource($proc)) {
        throw new RuntimeException('无法启动测试 HTTP 服务');
    }

    $ready = false;
    $deadline = microtime(true) + 5.0;
    do {
        $fp = @fsockopen('127.0.0.1', $port, $e, $es, 0.2);
        if ($fp) {
            fclose($fp);
            $ready = true;
            break;
        }
        usleep(30000);
    } while (microtime(true) < $deadline);

    if (!$ready) {
        @proc_terminate($proc);
        @proc_close($proc);
        $err = (string)@file_get_contents($stderrLog);
        @unlink($record);
        @unlink($stdoutLog);
        @unlink($stderrLog);
        throw new RuntimeException('测试 HTTP 服务启动失败: ' . $err);
    }

    $info = ['base' => 'http://127.0.0.1:' . $port, 'record' => $record];
    \tests\HttpTest::registerCleanup(static function () use ($proc, $record, $stdoutLog, $stderrLog): void {
        if (is_resource($proc)) {
            @proc_terminate($proc);
            @proc_close($proc);
        }
        @unlink($record);
        @unlink($stdoutLog);
        @unlink($stderrLog);
        @unlink(rtrim(sys_get_temp_dir(), '/\\') . '/fast_http_download_测试.txt');
    });

    return $info;
}

function fast_http_json(string $body): array
{
    $data = json_decode($body, true);
    return is_array($data) ? $data : [];
}

function fast_http_header_case(array $headers): array
{
    return array_change_key_case($headers, CASE_LOWER);
}

/**
 * fast\Http 测试套件
 */
final class HttpTest extends TestCase
{
    #[TestDox('get 基础请求与数组参数合并')]
    public function test001(): void
    {
        $server = fast_http_test_server();
        $body = \fast\Http::get($server['base'] . '/echo?a=1&b=2', ['b' => 3, 'c' => 4]);
        $data = fast_http_json($body);

        Assert::assertSame('GET', $data['method'] ?? null);
        Assert::assertSame(['a' => '1', 'b' => '3', 'c' => '4'], $data['query'] ?? null);
        Assert::assertStringContainsString('/echo?', $data['uri'] ?? '');
        Assert::assertStringContainsString('b=3', $data['uri'] ?? '');

        // 默认 User-Agent
        $headers = fast_http_header_case($data['headers'] ?? []);
        Assert::assertStringContainsString('Mozilla/5.0', $headers['user-agent'] ?? '');
    }

    #[TestDox('get 字符串参数、空参数与 URL fragment')]
    public function test002(): void
    {
        $server = fast_http_test_server();
        $base = $server['base'];

        $data = fast_http_json(\fast\Http::get($base . '/echo?a=1', 'b=2&c=3'));
        Assert::assertSame(['a' => '1', 'b' => '2', 'c' => '3'], $data['query'] ?? null);

        $data = fast_http_json(\fast\Http::get($base . '/echo?a=1', 'b=2&c=3#frag'));
        Assert::assertSame(['a' => '1', 'b' => '2', 'c' => '3'], $data['query'] ?? null);

        $data = fast_http_json(\fast\Http::get($base . '/echo?a=1&b=2'));
        Assert::assertSame(['a' => '1', 'b' => '2'], $data['query'] ?? null);

        $data = fast_http_json(\fast\Http::get($base . '/echo?a=1&b=2', []));
        Assert::assertSame(['a' => '1', 'b' => '2'], $data['query'] ?? null);

        // 无参数时 URL fragment 不会发送到服务端
        $data = fast_http_json(\fast\Http::get($base . '/echo?a=1#frag'));
        Assert::assertSame(['a' => '1'], $data['query'] ?? null);
        Assert::assertStringNotContainsString('#', $data['uri'] ?? '');
    }

    #[TestDox('post 表单、JSON 字符串与自定义请求头')]
    public function test003(): void
    {
        $server = fast_http_test_server();
        $base = $server['base'];

        $data = fast_http_json(\fast\Http::post($base . '/echo', ['x' => 'y', 'z' => '1']));
        Assert::assertSame('POST', $data['method'] ?? null);
        Assert::assertSame('x=y&z=1', $data['body'] ?? null);
        $headers = fast_http_header_case($data['headers'] ?? []);
        Assert::assertStringContainsString('application/x-www-form-urlencoded', $headers['content-type'] ?? '');

        $data = fast_http_json(\fast\Http::post($base . '/echo', json_encode(['json' => 1]), [
            'headers' => [
                'Content-Type'  => 'application/json',
                'Authorization' => 'Bearer tok',
                'X-Test'        => 'yes',
            ],
            'timeout' => 5,
        ]));
        Assert::assertSame('POST', $data['method'] ?? null);
        Assert::assertSame('{"json":1}', $data['body'] ?? null);
        $headers = fast_http_header_case($data['headers'] ?? []);
        Assert::assertSame('application/json', $headers['content-type'] ?? null);
        Assert::assertSame('Bearer tok', $headers['authorization'] ?? null);
        Assert::assertSame('yes', $headers['x-test'] ?? null);
        Assert::assertStringContainsString('Mozilla/5.0', $headers['user-agent'] ?? '');
    }

    #[TestDox('sendRequest 自定义方法、Guzzle 选项与失败返回')]
    public function test004(): void
    {
        $server = fast_http_test_server();
        $base = $server['base'];

        $data = fast_http_json(\fast\Http::sendRequest($base . '/echo', 'raw-body', 'PUT')['msg']);
        Assert::assertSame('PUT', $data['method'] ?? null);
        Assert::assertSame('raw-body', $data['body'] ?? null);

        $result = \fast\Http::sendRequest($base . '/headers?code=404', [], 'GET');
        Assert::assertSame(true, $result['ret']);
        Assert::assertSame('status-body', $result['msg']);
        Assert::assertSame(404, $result['code'] ?? null);

        $result = \fast\Http::sendRequest($base . '/echo', [], 'GET');
        Assert::assertSame(200, $result['code'] ?? null);

        $result = \fast\Http::sendRequest('http://127.0.0.1:1/nope', [], 'GET', ['timeout' => 1]);
        Assert::assertFalse($result['ret']);
        Assert::assertTrue(is_string($result['msg']) && $result['msg'] !== '');

        $result = \fast\Http::sendRequest('not-a-url', [], 'GET');
        Assert::assertFalse($result['ret']);
        Assert::assertTrue(is_string($result['msg']) && $result['msg'] !== '');

        // post/get 失败时返回空字符串
        Assert::assertSame('', \fast\Http::get('http://127.0.0.1:1/nope', [], ['timeout' => 1]));
        Assert::assertSame('', \fast\Http::post('not-a-url', []));

        // 兼容 CURLOPT_* 选项
        $data = fast_http_json(\fast\Http::sendRequest($base . '/echo', [], 'GET', [
            CURLOPT_HTTPHEADER => ['X-Curl-Test: yes'],
            CURLOPT_TIMEOUT    => 5,
        ])['msg']);
        $headers = fast_http_header_case($data['headers'] ?? []);
        Assert::assertSame('yes', $headers['x-curl-test'] ?? null);
    }

    #[TestDox('post 支持 CURLFile 文件上传（multipart/form-data）')]
    public function test005(): void
    {
        $server = fast_http_test_server();
        $base = $server['base'];
        $tmp = tempnam(sys_get_temp_dir(), 'fast_http_upload_');
        file_put_contents($tmp, 'upload-file-content');
        try {
            $data = fast_http_json(\fast\Http::post($base . '/echo', [
                'title' => 'demo',
                'file'  => new CURLFile($tmp, 'text/plain', 'upload.txt'),
            ]));
            $headers = fast_http_header_case($data['headers'] ?? []);
            Assert::assertStringContainsString('multipart/form-data', $headers['content-type'] ?? '');
            Assert::assertSame('demo', $data['post']['title'] ?? null);
            Assert::assertSame('upload.txt', $data['files']['file']['name'] ?? null);
            Assert::assertSame('text/plain', $data['files']['file']['type'] ?? null);
            Assert::assertSame('upload-file-content', $data['files']['file']['content'] ?? null);
        } finally {
            @unlink($tmp);
        }
    }

    #[TestDox('Guzzle 重定向与 CookieJar 选项')]
    public function test006(): void
    {
        $server = fast_http_test_server();
        $base = $server['base'];

        $body = \fast\Http::get($base . '/redir', [], ['allow_redirects' => true]);
        $data = fast_http_json($body);
        Assert::assertSame(['redirected' => '1'], $data['query'] ?? null);

        $body = \fast\Http::get($base . '/redir', [], ['allow_redirects' => false]);
        Assert::assertSame('', $body);

        $jar = new \GuzzleHttp\Cookie\CookieJar();
        \fast\Http::get($base . '/setcookie', [], ['cookies' => $jar]);
        $data = fast_http_json(\fast\Http::get($base . '/echo', [], ['cookies' => $jar]));
        Assert::assertSame('abc123', $data['cookies']['fasttest_cookie'] ?? null);
    }

    #[TestDox('setClient 注入自定义 Guzzle 客户端')]
    public function test007(): void
    {
        $server = fast_http_test_server();
        $base = $server['base'];

        $ref = new ReflectionClass(\fast\Http::class);
        $clientProp = $ref->getProperty('client');
        $clientProp->setAccessible(true);
        $original = $clientProp->getValue();

        try {
            // 默认客户端可复用
            \fast\Http::get($base . '/echo');
            $defaultClient = $clientProp->getValue();
            Assert::assertInstanceOf(\GuzzleHttp\ClientInterface::class, $defaultClient);
            \fast\Http::get($base . '/echo');
            Assert::assertSame($defaultClient, $clientProp->getValue(), '默认客户端应复用同一实例');

            // 注入自定义客户端
            $custom = new \GuzzleHttp\Client([
                'headers'     => ['X-Global' => 'g1'],
                'http_errors' => false,
                'timeout'     => 5,
            ]);
            \fast\Http::setClient($custom);
            Assert::assertSame($custom, $clientProp->getValue());
            $data = fast_http_json(\fast\Http::get($base . '/echo'));
            $headers = fast_http_header_case($data['headers'] ?? []);
            Assert::assertSame('g1', $headers['x-global'] ?? null);
        } finally {
            $clientProp->setValue(null, $original);
        }
    }

    #[TestDox('sendAsyncRequest 非法地址与真实异步发送')]
    public function test008(): void
    {
        $server = fast_http_test_server();
        $base = $server['base'];

        Assert::assertFalse(\fast\Http::sendAsyncRequest('not-a-url', [], 'GET'));

        file_put_contents($server['record'], '');
        $clientScript = __DIR__ . '/fixtures/async_client.php';
        $cmd = escapeshellarg(PHP_BINARY)
            . ' -d xdebug.mode=off '
            . escapeshellarg($clientScript) . ' '
            . escapeshellarg($base);
        $output = [];
        $code = 0;
        exec($cmd, $output, $code);
        Assert::assertSame(0, $code);
        Assert::assertStringContainsString('SENT', implode("\n", $output));

        $entries = [];
        $deadline = microtime(true) + 3.0;
        while (microtime(true) < $deadline) {
            $rawLines = explode("\n", (string)file_get_contents($server['record']));
            $lines = array_values(array_filter(array_map('trim', $rawLines)));
            $entries = array_map(static function (string $line): array {
                $decoded = json_decode($line, true);
                return is_array($decoded) ? $decoded : [];
            }, $lines);
            if (count($entries) >= 2) {
                break;
            }
            usleep(50000);
        }

        Assert::assertSame(2, count($entries), '应收到两个异步请求');
        $postEntry = null;
        $getEntry = null;
        foreach ($entries as $entry) {
            $uri = (string)($entry['uri'] ?? '');
            if (str_contains($uri, 'via=post')) {
                $postEntry = $entry;
            }
            if (str_contains($uri, 'via=get')) {
                $getEntry = $entry;
            }
        }
        Assert::assertNotNull($postEntry);
        Assert::assertSame('POST', $postEntry['method'] ?? null);
        Assert::assertSame('async=ok', $postEntry['body'] ?? null);
        Assert::assertNotNull($getEntry);
        Assert::assertSame('GET', $getEntry['method'] ?? null);
        Assert::assertSame('1', $getEntry['query']['q'] ?? null);
    }

    #[TestDox('sendToBrowser 文件不存在返回 false，正常文件输出下载响应')]
    public function test009(): void
    {
        Assert::assertNull(\fast\Http::sendToBrowser('/not/exists/' . bin2hex(random_bytes(4)) . '.txt', false, false));

        $server = fast_http_test_server();
        $url = $server['base'] . '/download';
        $context = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 5]]);
        $body = file_get_contents($url, false, $context);
        $responseHeaders = $http_response_header ?? [];

        Assert::assertSame('download-content-中文', $body);
        $headerText = implode("\n", $responseHeaders);
        Assert::assertStringContainsString('200', $responseHeaders[0] ?? '');
        Assert::assertMatchesRegularExpression('/Content-Type:\s*application\/octet-stream/i', $headerText);
        Assert::assertMatchesRegularExpression(
            '/Content-Disposition:\s*attachment;.*filename\*=UTF-8\'\'/i',
            $headerText
        );
        Assert::assertMatchesRegularExpression(
            '/Content-Length:\s*' . strlen('download-content-中文') . '/i',
            $headerText
        );
    }
}
