<?php

namespace fast;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Http 请求类
 */
class Http
{
    /**
     * @var Client
     */
    protected static $client;

    /**
     * 客户端配置选项
     * @var array
     */
    protected static $clientOptions = [
        'headers'         => [
            'User-Agent' => 'Mozilla/5.0 (Windows NT 6.1; WOW64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/45.0.2454.98 Safari/537.36',
        ],
        'http_errors'     => false,
        'allow_redirects' => true,
        'timeout'         => 10,
        'connect_timeout' => 10,
        'expect'          => false,
    ];

    /**
     * CURL options to Guzzle options mapping
     */
    protected static $curlOptionMap = [
        CURLOPT_TIMEOUT        => 'timeout',
        CURLOPT_CONNECTTIMEOUT => 'connect_timeout',
        CURLOPT_USERAGENT      => 'headers.User-Agent',
        CURLOPT_REFERER        => 'headers.Referer',
        CURLOPT_COOKIE         => 'headers.Cookie',
        CURLOPT_COOKIEFILE     => 'cookies',
        CURLOPT_COOKIEJAR      => 'cookies',
        CURLOPT_ENCODING       => 'headers.Accept-Encoding',
        CURLOPT_PROXY          => 'proxy',
        CURLOPT_PROXYPORT      => 'proxy_port',
        CURLOPT_PROXYUSERPWD   => 'proxy_auth',
        CURLOPT_FOLLOWLOCATION => 'allow_redirects',
        CURLOPT_MAXREDIRS      => 'max_redirects',
        CURLOPT_SSL_VERIFYPEER => 'verify',
        CURLOPT_SSL_VERIFYHOST => 'verify_host',
        CURLOPT_SSLCERT        => 'cert',
        CURLOPT_SSLCERTPASSWD  => 'ssl_key_password',
        CURLOPT_CAINFO         => 'ca_bundle',
        CURLOPT_AUTOREFERER    => 'allow_redirects.referer',
        CURLOPT_HEADER         => 'include_headers',
        CURLOPT_HTTPHEADER     => 'headers',
        CURLOPT_RETURNTRANSFER => null,
        CURLOPT_POST           => null,
        CURLOPT_CUSTOMREQUEST  => null,
        CURLOPT_POSTFIELDS     => null,
        CURLOPT_URL            => null,
    ];

    /**
     * 发送一个POST请求
     * @param string $url     请求URL
     * @param array  $params  请求参数
     * @param array  $options 扩展参数(支持CURL常量和Guzzle配置混用)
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
     * @param array  $params  请求参数
     * @param array  $options 扩展参数(支持CURL常量和Guzzle配置混用)
     * @return mixed|string
     */
    public static function get($url, $params = [], $options = [])
    {
        $req = self::sendRequest($url, $params, 'GET', $options);
        return $req['ret'] ? $req['msg'] : '';
    }

    /**
     * 发送HTTP请求
     * @param string $url     请求的链接
     * @param mixed  $params  传递的参数
     * @param string $method  请求的方法
     * @param mixed  $options 扩展参数(支持CURL常量和Guzzle配置混用)
     * @return array
     */
    public static function sendRequest($url, $params = [], $method = 'POST', $options = [])
    {
        $method = strtoupper($method);

        $gOpts = [];

        if (!empty($options)) {
            // 兼容CURL常量(旧版本参数)和Guzzle配置混用
            $gOpts = self::parseOptions($options, $gOpts);
        }

        // 请求参数处理
        if ('GET' === $method) {
            // 修复：提取 URL 中已有的 query 参数，与 $params 合并，避免参数丢失
            $urlParts = parse_url($url);
            $existingQuery = [];
            if (!empty($urlParts['query'])) {
                parse_str($urlParts['query'], $existingQuery);
            }
            // $params 优先级高于 URL 中已有的同名参数
            $gOpts['query'] = array_merge($existingQuery, is_array($params) ? $params : []);
        } else {
            if (is_array($params)) {
                $gOpts['form_params'] = $params;
            } else {
                $gOpts['body'] = $params;
            }
        }

        try {
            $response = self::getClient()->request($method, $url, $gOpts);
            return [
                'ret' => true,
                'msg' => (string)$response->getBody(),
            ];
        } catch (GuzzleException $e) {
            return [
                'ret'   => false,
                'errno' => $e->getCode(),
                'msg'   => $e->getMessage(),
                'info'  => [],
            ];
        }
    }

    /**
     * 解析$options,兼容CURL常量和Guzzle配置混用
     * @param array $options
     * @param array $base
     * @return array
     */
    protected static function parseOptions(array $options, array $base): array
    {
        foreach ($options as $key => $value) {
            if (is_int($key) && isset(self::$curlOptionMap[$key])) {
                $guzzleKey = self::$curlOptionMap[$key];
                if ($guzzleKey === null) {
                    continue;
                }
                if (strpos($guzzleKey, '.') !== false) {
                    [$parent, $child] = explode('.', $guzzleKey, 2);
                    if (!isset($base[$parent])) {
                        $base[$parent] = [];
                    }
                    if (is_array($base[$parent])) {
                        $base[$parent][$child] = $value;
                    } else {
                        $base[$parent] = $value;
                    }
                } elseif ($guzzleKey === 'headers') {
                    // CURLOPT_HTTPHEADER 传入的是 ["Header-Name: value"] 格式的数组或键值数组
                    if (is_array($value)) {
                        foreach ($value as $hk => $hv) {
                            if (is_int($hk) && strpos($hv, ':') !== false) {
                                // 处理 ["Content-Type: application/json"] 格式
                                [$hName, $hVal] = explode(':', $hv, 2);
                                $base[$guzzleKey][trim($hName)] = trim($hVal);
                            } else {
                                $base[$guzzleKey][$hk] = $hv;
                            }
                        }
                    }
                } elseif ($guzzleKey === 'verify') {
                    // 修复：CURLOPT_SSL_VERIFYPEER 的值强制转为 bool
                    $base[$guzzleKey] = (bool)$value;
                } elseif ($guzzleKey === 'allow_redirects') {
                    // 修复：CURLOPT_FOLLOWLOCATION 的值为 0/1，需转为 bool
                    $base[$guzzleKey] = (bool)$value;
                } else {
                    $base[$guzzleKey] = $value;
                }
            } elseif (is_string($key)) {
                $base[$key] = $value;
            }
        }
        return $base;
    }

    /**
     * 配置Guzzle客户端选项
     * @param array $options Guzzle客户端配置选项
     * @example Http::setClientOptions(['base_uri' => 'https://api.example.com', 'timeout' => 30]);
     */
    public static function setClientOptions(array $options)
    {
        foreach ($options as $key => $value) {
            if ($key === 'headers' && isset(self::$clientOptions['headers']) && is_array($value)) {
                // headers 是关联数组，做合并以保留未覆盖的默认头
                self::$clientOptions['headers'] = array_merge(self::$clientOptions['headers'], $value);
            } else {
                // 其余选项直接覆盖
                self::$clientOptions[$key] = $value;
            }
        }

        if (self::$client) {
            self::resetClient();
        }
    }

    /**
     * 获取Guzzle客户端实例
     * @return Client
     */
    protected static function getClient(): Client
    {
        if (!self::$client) {
            self::$client = new Client(self::$clientOptions);
        }
        return self::$client;
    }

    /**
     * 重置Guzzle客户端实例
     */
    public static function resetClient()
    {
        self::$client = null;
    }

    /**
     * 异步发送一个请求
     * @param string $url    请求的链接
     * @param mixed  $params 请求的参数
     * @param string $method 请求的方法
     * @return boolean TRUE
     */
    public static function sendAsyncRequest($url, $params = [], $method = 'POST')
    {
        $method = strtoupper($method);
        $method = $method == 'POST' ? 'POST' : 'GET';
        if (is_array($params)) {
            $post_params = [];
            foreach ($params as $k => &$v) {
                if (is_array($v)) {
                    $v = implode(',', $v);
                }
                $post_params[] = $k . '=' . urlencode($v);
            }
            $post_string = implode('&', $post_params);
        } else {
            $post_string = $params;
        }
        $parts = parse_url($url);
        if ($method == 'GET' && $post_string) {
            $parts['query'] = isset($parts['query']) ? $parts['query'] . '&' . $post_string : $post_string;
            $post_string = '';
        }
        $parts['query'] = isset($parts['query']) && $parts['query'] ? '?' . $parts['query'] : '';
        // 修复：path 可能为空（如直接请求根路径时）
        $parts['path'] = $parts['path'] ?? '/';
        $fp = fsockopen($parts['host'], $parts['port'] ?? 80, $errno, $errstr, 10);
        if (!$fp) {
            return false;
        }
        stream_set_timeout($fp, 10);
        $out = "{$method} {$parts['path']}{$parts['query']} HTTP/1.1\r\n";
        $out .= "Host: {$parts['host']}\r\n";
        $out .= "Content-Type: application/x-www-form-urlencoded\r\n";
        $out .= "Content-Length: " . strlen($post_string) . "\r\n";
        $out .= "Connection: Close\r\n\r\n";
        if ($post_string !== '') {
            $out .= $post_string;
        }
        fwrite($fp, $out);
        fclose($fp);
        return true;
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
            header('Content-Description: File Transfer');
            header('Content-Type: application/octet-stream');
            // 修复：Content-Disposition 格式不规范，去掉多余空格
            header('Content-Disposition: attachment; filename="' . basename($file) . '"');
            header('Content-Transfer-Encoding: binary');
            header('Expires: 0');
            header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
            header('Pragma: public');
            header('Content-Length: ' . filesize($file));
            ob_clean();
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
}