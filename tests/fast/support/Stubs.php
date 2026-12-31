<?php

declare(strict_types=1);

namespace tests\support;

use app\common\controller\Backend;
use app\common\controller\Frontend;
use ReflectionClass;
use RuntimeException;
use think\Request;

/**
 * 前后台控制器与缓存/鉴权测试桩工厂，避免依赖 Redis、真实登录态与模板渲染
 */
final class Stubs
{
    public static function view(): object
    {
        return new class () {
            public array $vars = [];
            public array $config = [];
            public object $engine;

            public function __construct()
            {
                $this->engine = new class () {
                    public function layout(string $name = ''): void
                    {
                    }
                };
            }

            public function assign($name, $value = null): bool
            {
                if (is_array($name)) {
                    $this->vars = array_merge($this->vars, $name);
                } else {
                    $this->vars[$name] = $value;
                }
                return true;
            }

            public function fetch($template = '', $content = '', $prefix = '', $config = []): string
            {
                return 'rendered:' . ($template !== '' ? (string)$template : 'default');
            }

            public function __get(string $name): mixed
            {
                return $this->vars[$name] ?? null;
            }
        };
    }

    public static function userModel(): object
    {
        return new class () {
            public array $saves = [];

            public function save($data = []): bool
            {
                $this->saves[] = $data;
                return true;
            }
        };
    }

    public static function auth(): object
    {
        return new class () {
            public $id = null;
            public string $avatar = '/avatar.png';
            public bool $loginFlag = false;
            public bool $matchResult = true;
            public bool $checkResult = true;
            public bool $loginResult = true;
            public bool $registerResult = true;
            public bool $changepwdResult = true;
            public bool $autologinResult = false;
            public bool $superAdmin = false;
            public array $childrenIds = [11, 12];
            public array $calls = [];
            public string $error = 'auth error';
            public $user = null;

            public function isLogin(): bool
            {
                return $this->loginFlag;
            }

            public function isSuperAdmin(): bool
            {
                return $this->superAdmin;
            }

            public function getChildrenAdminIds($withself = false): array
            {
                $this->calls[] = ['getChildrenAdminIds', [$withself]];
                return $this->childrenIds;
            }

            public function login($username, $password, $keeptime = 0): bool
            {
                $this->calls[] = ['login', [$username, $password, $keeptime]];
                return $this->loginResult;
            }

            public function register($username = '', $password = '', $email = '', $mobile = '', $extend = []): bool
            {
                $this->calls[] = ['register', [$username, $password, $email, $mobile, $extend]];
                return $this->registerResult;
            }

            public function direct($userId): bool
            {
                $this->calls[] = ['direct', [$userId]];
                return $this->loginResult;
            }

            public function logout(): bool
            {
                $this->calls[] = ['logout', []];
                return true;
            }

            public function changepwd($newpassword, $oldpassword = '', $ignoreoldpassword = false): bool
            {
                $this->calls[] = ['changepwd', [$newpassword, $oldpassword, $ignoreoldpassword]];
                return $this->changepwdResult;
            }

            public function getError(): string
            {
                return $this->error;
            }

            public function getUser(): mixed
            {
                return $this->user;
            }

            public function getToken(): string
            {
                return 'stub-token';
            }

            public function getUserinfo(): array
            {
                return ['id' => $this->id];
            }

            public function autologin(): bool
            {
                return $this->autologinResult;
            }

            public function setRequestUri($uri): void
            {
                $this->calls[] = ['setRequestUri', [$uri]];
            }

            public function match($arr = []): bool
            {
                return $this->matchResult;
            }

            public function check($name, $uid = '', $relation = 'or', $mode = 'url'): bool
            {
                return $this->checkResult;
            }

            public function callCount(string $method): int
            {
                $count = 0;
                foreach ($this->calls as $call) {
                    if ($call[0] === $method) {
                        $count++;
                    }
                }
                return $count;
            }

            public function lastCallArgs(string $method): array
            {
                for ($i = count($this->calls) - 1; $i >= 0; $i--) {
                    if ($this->calls[$i][0] === $method) {
                        return $this->calls[$i][1];
                    }
                }
                return [];
            }
        };
    }

    public static function cache(): object
    {
        return new class () {
            public array $data = [];
            public bool $failAll = false;

            public function get($name, $default = false)
            {
                $this->ensureAvailable();
                return array_key_exists($name, $this->data) ? $this->data[$name] : $default;
            }

            public function set($name, $value, $expire = null): bool
            {
                $this->ensureAvailable();
                $this->data[$name] = $value;
                return true;
            }

            public function inc($name, $step = 1)
            {
                $this->ensureAvailable();
                $current = isset($this->data[$name]) ? (int)$this->data[$name] : 0;
                $this->data[$name] = $current + (int)$step;
                return $this->data[$name];
            }

            public function rm($name): bool
            {
                $this->ensureAvailable();
                unset($this->data[$name]);
                return true;
            }

            private function ensureAvailable(): void
            {
                if ($this->failAll) {
                    throw new RuntimeException('fake cache unavailable');
                }
            }
        };
    }

    public static function backend(): object
    {
        return new class () extends Backend {
            public function __construct()
            {
            }

            protected function error($msg = '', $url = null, $data = '', $wait = 3, array $header = [])
            {
                throw new ActionHaltException('error', (string)$msg, $url, $data);
            }

            protected function success($msg = '', $url = null, $data = '', $wait = 3, array $header = [])
            {
                throw new ActionHaltException('success', (string)$msg, $url, $data);
            }

            public function setProtected(string $name, mixed $value): void
            {
                $this->$name = $value;
            }

            public function callAssignConfig($name, $value = ''): void
            {
                $this->assignconfig($name, $value);
            }

            public function callToken(): void
            {
                $this->token();
            }

            public function callGetDataLimitAdminIds(): mixed
            {
                return $this->getDataLimitAdminIds();
            }
        };
    }

    public static function frontend(): object
    {
        return new class () extends Frontend {
            public function __construct()
            {
            }

            protected function error($msg = '', $url = null, $data = '', $wait = 3, array $header = [])
            {
                throw new ActionHaltException('error', (string)$msg, $url, $data);
            }

            protected function success($msg = '', $url = null, $data = '', $wait = 3, array $header = [])
            {
                throw new ActionHaltException('success', (string)$msg, $url, $data);
            }

            public function setProtected(string $name, mixed $value): void
            {
                $this->$name = $value;
            }

            public function callAssignConfig($name, $value = ''): void
            {
                $this->assignconfig($name, $value);
            }

            public function callToken(): void
            {
                $this->token();
            }
        };
    }

    public static function userCtrl(
        string $httpMethod,
        array $params = [],
        array $server = [],
        ?object $auth = null,
        ?object $view = null
    ): array {
        $ctrl = new class () extends \app\index\controller\User {
            public function __construct()
            {
            }

            protected function error($msg = '', $url = null, $data = '', $wait = 3, array $header = [])
            {
                throw new ActionHaltException('error', (string)$msg, $url, $data);
            }

            protected function success($msg = '', $url = null, $data = '', $wait = 3, array $header = [])
            {
                throw new ActionHaltException('success', (string)$msg, $url, $data);
            }
        };

        $uri = 'http://example.test/index/user/index';
        if ($httpMethod === 'GET' && $params) {
            $uri .= '?' . http_build_query($params);
        }
        $req = Request::create(
            $uri,
            $httpMethod,
            $httpMethod === 'POST' ? $params : [],
            [],
            [],
            $server
        );
        if ($httpMethod === 'GET' && $params) {
            $req->get($params);
        }
        if ($params) {
            // TP5 的 request() 默认读 $_REQUEST 超全局数组，需同步填充测试请求的 request 容器
            $req->request($params);
        }
        $req->module('index')->controller('user')->action('index');
        $auth = $auth ?: self::auth();
        $view = $view ?: self::view();
        self::inject($ctrl, $req, $view, $auth);

        return [$ctrl, $req, $view, $auth];
    }

    public static function call(object $ctrl, string $method): array
    {
        try {
            $result = $ctrl->{$method}();
            return ['view', $result];
        } catch (ActionHaltException $e) {
            return [$e->kind, $e];
        }
    }

    public static function setProp(object $object, string $property, mixed $value): void
    {
        $ref = new ReflectionClass($object);
        while ($ref !== false) {
            if ($ref->hasProperty($property)) {
                $prop = $ref->getProperty($property);
                $prop->setAccessible(true);
                $prop->setValue($object, $value);
                return;
            }
            $ref = $ref->getParentClass();
        }
        throw new RuntimeException("Property {$property} not found on " . get_class($object));
    }

    public static function inject(object $controller, Request $request, $view = null, $auth = null): void
    {
        self::setProp($controller, 'request', $request);
        if ($view !== null) {
            self::setProp($controller, 'view', $view);
        }
        if ($auth !== null) {
            self::setProp($controller, 'auth', $auth);
        }
    }
}
