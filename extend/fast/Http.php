<?php

namespace fast;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Http 请求类（基于 GuzzleHttp）
 */
class Http
{
    public const DEFAULT_USER_AGENT = 'Mozilla/5.0 (Windows NT 6.1; WOW64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/45.0.2454.98 Safari/537.36';

    /**
     * @var ClientInterface|null
     */
    protected static $client;

    /**
     * 注入自定义 Client（便于配置代理、中间件、单元测试 Mock 等）
     */
    public static function setClient(ClientInterface $client)
    {
        self::$client = $client;
    }

    /**
     * 获取复用的 Client（复用实例，减少重复初始化开销）
     */
    protected static function client()
    {
        if (self::$client === null) {
            self::$client = new Client([
                'timeout'         => 10,
                'connect_timeout' => 10,
                'http_errors'     => false,   // 4xx/5xx 不抛异常，与原 curl 行为一致
                'allow_redirects' => true,
                'expect'          => false,   // 禁用 Expect: 100-continue
                'headers'         => ['User-Agent' => self::DEFAULT_USER_AGENT],
            ]);
        }
        return self::$client;
    }

    /**
     * 发送一个POST请求
     * @param string $url     请求URL
     * @param mixed  $params  请求参数
     * @param array  $options 扩展参数（Guzzle 选项 或 CURLOPT_* 常量）
     * @return mixed|string
     */
    public static function post($url, $params = [], $options = [])
    {
        $req = self::sendRequest($url, $params, 'POST', $options);
        return $req['ret'] ? $req['msg'] : '';
    }

    /**
     * 发送一个GET请求
     * @param string $url     请求URL
     * @param mixed  $params  请求参数
     * @param array  $options 扩展参数（Guzzle 选项 或 CURLOPT_* 常量）
     * @return mixed|string
     */
    public static function get($url, $params = [], $options = [])
    {
        $req = self::sendRequest($url, $params, 'GET', $options);
        return $req['ret'] ? $req['msg'] : '';
    }

    /**
     * 发送请求
     * @param string $url     请求的链接
     * @param mixed  $params  传递的参数
     * @param string $method  请求的方法
     * @param array  $options Guzzle 选项，或 CURLOPT_* 常量（会自动转换/透传）
     * @return array 成功: ['ret'=>true,'msg'=>body,'code'=>状态码]
     *               失败: ['ret'=>false,'errno'=>..,'msg'=>..,'info'=>..]
     */
    public static function sendRequest($url, $params = [], $method = 'POST', $options = [])
    {
        $method = strtoupper($method);
        $opts = self::normalizeOptions((array)$options);

        if (in_array($method, ['GET', 'HEAD'], true)) {
            $url = self::appendQuery($url, $params);
        } else {
            $opts = self::applyBody($opts, $params);
        }

        try {
            $response = self::client()->request($method, $url, $opts);
            return [
                'ret'  => true,
                'msg'  => (string)$response->getBody(),
                'code' => $response->getStatusCode(),
            ];
        } catch (GuzzleException $e) {
            $ctx = method_exists($e, 'getHandlerContext') ? $e->getHandlerContext() : [];
            return [
                'ret'   => false,
                'errno' => $ctx['errno'] ?? $e->getCode(),
                'msg'   => $ctx['error'] ?? $e->getMessage(),
                'info'  => $ctx,
            ];
        }
    }

    /**
     * 异步发送一个请求（发后即忘）
     *
     * 说明：请求发出后仅等待很短时间，不关心响应。
     * 接收端如需保证执行完毕，请使用 ignore_user_abort(true)。
     *
     * @param string $url    请求的链接
     * @param mixed  $params 请求的参数
     * @param string $method 请求的方法
     * @param float  $wait   请求发出后最多等待响应的秒数
     * @return boolean
     */
    public static function sendAsyncRequest($url, $params = [], $method = 'POST', $wait = 0.5)
    {
        $method = strtoupper($method) === 'POST' ? 'POST' : 'GET';

        // 与原逻辑一致：数组值用逗号拼接
        if (is_array($params)) {
            foreach ($params as &$v) {
                if (is_array($v)) {
                    $v = implode(',', $v);
                }
            }
            unset($v);
        }

        $opts = [
            'timeout'         => $wait,
            'connect_timeout' => 10,
            'allow_redirects' => false,
            'curl'            => [CURLOPT_NOSIGNAL => 1], // 毫秒级超时需要
        ];

        if ($method === 'GET') {
            $url = self::appendQuery($url, $params);
        } else {
            $opts = self::applyBody($opts, $params);
        }

        try {
            self::client()->request($method, $url, $opts);
            return true;
        } catch (GuzzleException $e) {
            $ctx = method_exists($e, 'getHandlerContext') ? $e->getHandlerContext() : [];
            // 已成功建立连接并发出请求，只是读取响应超时(28)，视为发送成功
            if (($ctx['errno'] ?? 0) === 28 && ($ctx['connect_time'] ?? 0) > 0) {
                return true;
            }
            return false;
        }
    }

    /**
     * 发送文件到客户端
     * @param string $file
     * @param bool   $delaftersend
     * @param bool   $exitaftersend
     */
    public static function sendToBrowser($file, $delaftersend = true, $exitaftersend = true)
    {
        if (file_exists($file) && is_readable($file)) {
            $name = basename($file);
            header('Content-Description: File Transfer');
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . addslashes($name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
            header('Content-Transfer-Encoding: binary');
            header('Expires: 0');
            header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
            header('Pragma: public');
            header('Content-Length: ' . filesize($file));
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            flush();
            readfile($file);
            if ($delaftersend) {
                unlink($file);
            }
            if ($exitaftersend) {
                exit;
            }
        }
    }

    /**
     * 拼接 GET 查询串
     */
    protected static function appendQuery($url, $params)
    {
        $query = is_array($params) ? http_build_query($params) : (string)$params;
        if ($query === '') {
            return $url;
        }
        return $url . (strpos($url, '?') !== false ? '&' : '?') . $query;
    }

    /**
     * 根据参数类型设置请求体
     */
    protected static function applyBody(array $opts, $params)
    {
        if (is_array($params)) {
            if (!$params) {
                return $opts;
            }
            $hasFile = false;
            foreach ($params as $v) {
                if ($v instanceof \CURLFile) {
                    $hasFile = true;
                    break;
                }
            }
            if ($hasFile) {
                // 含文件上传 => multipart/form-data
                $multipart = [];
                foreach ($params as $name => $value) {
                    if ($value instanceof \CURLFile) {
                        $multipart[] = [
                            'name'     => $name,
                            'contents' => fopen($value->getFilename(), 'r'),
                            'filename' => $value->getPostFilename() ?: basename($value->getFilename()),
                            'headers'  => $value->getMimeType() ? ['Content-Type' => $value->getMimeType()] : [],
                        ];
                    } else {
                        $multipart[] = ['name' => $name, 'contents' => (string)$value];
                    }
                }
                $opts['multipart'] = $multipart;
            } else {
                $opts['form_params'] = $params; // 自动 http_build_query，支持嵌套数组
            }
        } elseif ($params !== null && $params !== '') {
            $opts['body'] = $params; // 原始字符串（如 JSON / XML）
            $hasCT = false;
            foreach (array_keys($opts['headers'] ?? []) as $h) {
                if (strcasecmp($h, 'Content-Type') === 0) {
                    $hasCT = true;
                    break;
                }
            }
            if (!$hasCT) {
                $opts['headers']['Content-Type'] = 'application/x-www-form-urlencoded';
            }
        }
        return $opts;
    }

    /**
     * 将旧的 CURLOPT_* 选项转换为 Guzzle 选项（兼容旧调用方式）
     * - 字符串键：视为 Guzzle 原生选项，直接使用
     * - 整型键：常用项转换为 Guzzle 选项，其余透传到 'curl' 选项
     */
    protected static function normalizeOptions(array $options)
    {
        $guzzle = [];
        $headers = [];

        foreach ($options as $key => $value) {
            if (!is_int($key)) {
                $guzzle[$key] = $value;
                continue;
            }
            switch ($key) {
                case CURLOPT_TIMEOUT:
                    $guzzle['timeout'] = $value;
                    break;
                case CURLOPT_CONNECTTIMEOUT:
                    $guzzle['connect_timeout'] = $value;
                    break;
                case CURLOPT_USERAGENT:
                    $headers['User-Agent'] = $value;
                    break;
                case CURLOPT_REFERER:
                    $headers['Referer'] = $value;
                    break;
                case CURLOPT_COOKIE:
                    $headers['Cookie'] = $value;
                    break;
                case CURLOPT_HTTPHEADER:
                    foreach ((array)$value as $line) {
                        if (strpos($line, ':') !== false) {
                            list($name, $val) = explode(':', $line, 2);
                            $headers[trim($name)] = trim($val);
                        }
                    }
                    break;
                case CURLOPT_FOLLOWLOCATION:
                    $guzzle['allow_redirects'] = (bool)$value;
                    break;
                case CURLOPT_SSL_VERIFYPEER:
                    $guzzle['verify'] = (bool)$value;
                    break;
                case CURLOPT_CAINFO:
                    $guzzle['verify'] = $value;
                    break;
                case CURLOPT_PROXY:
                    $guzzle['proxy'] = $value;
                    break;
                default:
                    $guzzle['curl'][$key] = $value;
            }
        }

        if ($headers) {
            $guzzle['headers'] = $headers + ($guzzle['headers'] ?? []);
        }
        return $guzzle;
    }
}
