<?php

declare(strict_types=1);

namespace tests\support;

use app\common\library\Auth as CommonAuth;
use ReflectionMethod;
use ReflectionProperty;
use think\Cache;
use think\Config;
use think\exception\HttpResponseException;
use think\Request;
use think\Response;

/**
 * API 控制器测试桩工厂：内存 Auth/Token 驱动、环境隔离与 HttpResponseException 响应捕获
 */
final class ApiStubs
{
    public static function auth(Request $request): object
    {
        return new class ($request) {
            public ?Request $req;
            public string $uri = '';
            public int $id = 1;
            public string $nickname = 'apiuser';
            public bool $loginFlag = false;
            public ?bool $matchOverride = null;
            public bool $checkResult = true;
            public string $token = 'stub-api-token';
            public string $errorMsg = 'auth failed';
            public array $initTokens = [];
            public array $loginCalls = [];
            public array $directCalls = [];
            public array $registerCalls = [];
            public array $changepwdCalls = [];
            public int $logoutCalls = 0;
            public bool $loginResult = false;
            public bool $directResult = false;
            public bool $registerResult = false;
            public bool $changepwdResult = true;
            public ?object $user = null;
            public array $userinfo = ['id' => 1, 'username' => 'apiuser', 'nickname' => 'apiuser'];

            public function __construct(Request $request)
            {
                $this->req = $request;
            }

            public function match($arr = []): bool
            {
                if ($this->matchOverride !== null) {
                    return $this->matchOverride;
                }
                $arr = is_array($arr) ? $arr : ($arr !== '' && $arr !== null ? explode(',', (string)$arr) : []);
                if (!$arr) {
                    return false;
                }
                $arr = array_map('strtolower', $arr);
                $action = strtolower((string)$this->req->action());
                return in_array($action, $arr, true) || in_array('*', $arr, true);
            }

            public function setRequestUri($uri): void
            {
                $this->uri = (string)$uri;
            }

            public function getRequestUri(): string
            {
                return $this->uri;
            }

            public function init($token): bool
            {
                $this->initTokens[] = $token;
                return $this->loginFlag;
            }

            public function isLogin(): bool
            {
                return $this->loginFlag;
            }

            public function check($path = null, $module = null): bool
            {
                return $this->checkResult;
            }

            public function getToken(): string
            {
                return $this->token;
            }

            public function login($account, $password): bool
            {
                $this->loginCalls[] = [$account, $password];
                return $this->loginResult;
            }

            public function getError(): string
            {
                return $this->errorMsg;
            }

            public function getUserinfo(): array
            {
                return $this->userinfo;
            }

            public function getUser(): ?object
            {
                return $this->user;
            }

            public function logout(): bool
            {
                $this->logoutCalls++;
                return true;
            }

            public function direct($userId): bool
            {
                $this->directCalls[] = $userId;
                return $this->directResult;
            }

            public function register($username, $password, $email = '', $mobile = '', $extend = []): bool
            {
                $this->registerCalls[] = [$username, $password, $email, $mobile, $extend];
                return $this->registerResult;
            }

            public function changepwd($newpassword, $oldpassword = '', $ignoreoldpassword = false): bool
            {
                $this->changepwdCalls[] = [$newpassword, $oldpassword, $ignoreoldpassword];
                return $this->changepwdResult;
            }
        };
    }

    public static function tokenDriver(): object
    {
        return new class () {
            public array $store = [];

            public function get($token)
            {
                return $this->store[$token] ?? [];
            }

            public function set($token, $user_id, $expire = null): bool
            {
                $seconds = $expire === null ? 0 : (int)$expire;
                $this->store[$token] = [
                    'token'      => $token,
                    'user_id'    => $user_id,
                    'expiretime' => $seconds > 0 ? time() + $seconds : 0,
                    'expires_in' => $seconds,
                ];
                return true;
            }

            public function delete($token): bool
            {
                unset($this->store[$token]);
                return true;
            }
        };
    }

    public static function request(
        string $method,
        array $params = [],
        string $controller = 'index',
        string $action = 'index',
        array $server = [],
        string $module = 'api'
    ): Request {
        $uri = "http://example.test/{$module}/{$controller}/{$action}";
        $req = Request::create($uri, $method, $method === 'POST' ? $params : [], [], [], $server);
        if ($method === 'POST') {
            $req->post($params);
        }
        if ($method !== 'POST' && $params) {
            $req->get($params);
        }
        if ($params) {
            $req->request($params);
        }
        $req->module($module)->controller($controller)->action($action);
        return $req;
    }

    /**
     * 执行闭包并捕获 API 响应：HttpResponseException（success/error 跳转）、直接返回 Response 或直接返回值
     */
    public static function capture(callable $fn): array
    {
        $response = null;
        $returned = null;
        try {
            $returned = $fn();
            if ($returned instanceof Response) {
                $response = $returned;
            }
        } catch (HttpResponseException $e) {
            $response = $e->getResponse();
        }

        $raw = $response ? (string)$response->getContent() : '';
        $json = json_decode($raw, true);
        return [
            'status'   => $response ? (int)$response->getCode() : 0,
            'json'     => is_array($json) ? $json : null,
            'raw'      => $raw,
            'response' => $response,
            'returned' => $returned,
        ];
    }

    /**
     * 在隔离的全局 Request/Auth/Token/Cache 环境中运行控制器构造与方法调用
     */
    public static function run(
        string $class,
        Request $req,
        ?object $auth = null,
        ?callable $call = null,
        ?object $tokenDriver = null
    ): array {
        return self::capture(static function () use ($class, $req, $auth, $call, $tokenDriver) {
            return self::withEnv($req, $auth, $tokenDriver, static function () use ($class, $req, $call) {
                $ctrl = new $class($req);
                return $call ? $call($ctrl, $req) : null;
            });
        });
    }

    public static function withEnv(
        Request $req,
        ?object $auth,
        ?object $tokenDriver,
        callable $fn
    ): mixed {
        $reqProp = new ReflectionProperty(Request::class, 'instance');
        $reqProp->setAccessible(true);
        $authProp = new ReflectionProperty(CommonAuth::class, 'instance');
        $authProp->setAccessible(true);

        $prevReq = $reqProp->getValue();
        $prevAuth = $authProp->getValue();
        $prevTokenHandler = \app\common\library\Token::$handler;

        try {
            $reqProp->setValue($req);
            if ($auth !== null) {
                $authProp->setValue($auth);
            }
            if ($tokenDriver !== null) {
                \app\common\library\Token::$handler = $tokenDriver;
            }
            return $fn();
        } finally {
            $reqProp->setValue($prevReq);
            $authProp->setValue($prevAuth);
            \app\common\library\Token::$handler = $prevTokenHandler;
        }
    }

    public static function withCache(callable $fn): mixed
    {
        $orig = Cache::$handler;
        Cache::$handler = Stubs::cache();
        try {
            return $fn(Cache::$handler);
        } finally {
            Cache::$handler = $orig;
        }
    }

    public static function withFastadminConfig(array $overrides, callable $fn): mixed
    {
        $backup = Config::get('fastadmin');
        try {
            foreach ($overrides as $key => $value) {
                Config::set('fastadmin.' . $key, $value);
            }
            return $fn();
        } finally {
            Config::set('fastadmin', $backup);
        }
    }

    public static function callProtected(object $obj, string $method, array $args = []): mixed
    {
        $m = new ReflectionMethod($obj, $method);
        $m->setAccessible(true);
        return $m->invokeArgs($obj, $args);
    }
}
