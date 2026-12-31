<?php

declare(strict_types=1);

namespace tests;

use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\TestDox;
use ReflectionClass;
use tests\support\ActionHaltException;
use tests\support\Stubs;
use tests\support\TestCase;
use think\Config;
use think\Request;
use think\Session;

/**
 * admin\BackendAndAuth 测试套件
 */
final class AdminBackendTest extends TestCase
{
    #[TestDox('后台 Auth 密码加密、自动登录密钥与安全码')]
    public function test001(): void
    {
        $auth = new \app\admin\library\Auth();
        Assert::assertSame(md5(md5('secret123') . 's4lt'), $auth->getEncryptPassword('secret123', 's4lt'));

        $params = ['id' => 9, 'token' => 'abc-token', 'username' => 'manager', 'password' => 'abcdef123456'];
        $key = $auth->getKeeploginKey($params, 3600, 1700003600);
        Assert::assertSame(md5(md5('9') . md5('3600') . md5('1700003600') . 'abc-token' . config('token.key')), $key);
        Assert::assertNotSame($key, $auth->getKeeploginKey($params, 7200, 1700003600));

        $code1 = $auth->getEncryptSafecode($params);
        $paramsSuffixChanged = array_merge($params, ['password' => 'abcdefZZZZZZ']);
        $paramsPrefixChanged = array_merge($params, ['password' => 'abcdeg123456']);
        Assert::assertSame($code1, $auth->getEncryptSafecode($paramsSuffixChanged));
        Assert::assertNotSame($code1, $auth->getEncryptSafecode($paramsPrefixChanged));
    }

    #[TestDox('后台 Auth match 与 Session 魔术属性')]
    public function test002(): void
    {
        $auth = new \app\admin\library\Auth();
        $req = Request::instance();
        $oldAction = $req->action();
        $hadId = Session::has('admin.id');
        $oldId = Session::get('admin.id');

        try {
            $req->action('login');
            Assert::assertTrue($auth->match(['login', 'logout']));
            Assert::assertTrue($auth->match(['LOGIN']));
            Assert::assertTrue($auth->match('login,logout'));
            Assert::assertTrue($auth->match(['*']));
            Assert::assertFalse($auth->match(['edit']));
            Assert::assertFalse($auth->match([]));

            Session::set('admin.id', 777);
            Assert::assertSame(777, $auth->id);
        } finally {
            $req->action($oldAction);
            if ($hadId) {
                Session::set('admin.id', $oldId);
            } else {
                Session::delete('admin.id');
            }
        }
    }

    #[TestDox('Backend getDataLimitAdminIds 与 assignconfig')]
    public function test003(): void
    {
        $ctrl = Stubs::backend();
        $view = Stubs::view();
        $auth = Stubs::auth();
        $ctrl->setProtected('view', $view);
        $ctrl->setProtected('auth', $auth);

        $ctrl->setProtected('dataLimit', false);
        Assert::assertNull($ctrl->callGetDataLimitAdminIds());

        $ctrl->setProtected('dataLimit', 'personal');
        $auth->id = 42;
        Assert::assertSame([42], $ctrl->callGetDataLimitAdminIds());

        $ctrl->setProtected('dataLimit', 'auth');
        Assert::assertSame([11, 12], $ctrl->callGetDataLimitAdminIds());

        $auth->superAdmin = true;
        Assert::assertNull($ctrl->callGetDataLimitAdminIds());
        $ctrl->setProtected('dataLimit', 'personal');
        Assert::assertNull($ctrl->callGetDataLimitAdminIds());

        $ctrl->callAssignConfig('theme', 'dark');
        $ctrl->callAssignConfig(['lang' => 'zh-cn', 'theme' => 'light']);
        Assert::assertSame('light', $view->config['theme']);
        Assert::assertSame('zh-cn', $view->config['lang']);
    }

    #[TestDox('Backend 与 Frontend token() 校验 CSRF 并防止重放')]
    public function test004(): void
    {
        foreach ([Stubs::backend(), Stubs::frontend()] as $ctrl) {
            $token = (Request::create('http://example.test/form', 'GET'))->token();
            Stubs::setProp(
                $ctrl,
                'request',
                Request::create('http://example.test/save', 'POST', ['__token__' => $token])
            );
            $ctrl->callToken();

            // 同一个 token 第二次提交必须被拒绝
            try {
                $ctrl->callToken();
                Assert::assertTrue(false, '重复使用 token 应抛出异常');
            } catch (ActionHaltException $e) {
                Assert::assertSame('error', $e->kind);
                Assert::assertSame(__('Token verification error'), $e->getMessage());
                Assert::assertTrue(is_string($e->data['__token__'] ?? null) && $e->data['__token__'] !== '');
            }

            // 伪造 token 直接失败并附带新 token
            $badReq = Request::create('http://example.test/save', 'POST', ['__token__' => 'forged-token']);
            Stubs::setProp($ctrl, 'request', $badReq);
            try {
                $ctrl->callToken();
                Assert::assertTrue(false, '伪造 token 应抛出异常');
            } catch (ActionHaltException $e) {
                Assert::assertSame('error', $e->kind);
                Assert::assertTrue(!empty($e->data['__token__']));
            }
        }
    }

    #[TestDox('后台 Ajax lang 请求方式与参数白名单校验')]
    public function test005(): void
    {
        $make = static function (string $method, array $params): \think\Response {
            $ctrl = new class () extends \app\admin\controller\Ajax {
                public function __construct()
                {
                }
            };
            $req = Request::create('http://example.test/admin/ajax/lang', $method, $params);
            $req->module('admin')->controller('ajax')->action('lang');
            Stubs::inject($ctrl, $req, Stubs::view());
            return $ctrl->lang();
        };

        $post = $make('POST', ['controllername' => 'index', 'lang' => 'zh-cn']);
        Assert::assertSame(200, $post->getCode());
        Assert::assertStringContainsString('Invalid method', (string)$post->getContent());

        $badCtrl = $make('GET', ['controllername' => '../index', 'lang' => 'zh-cn']);
        Assert::assertStringContainsString('errmsg', (string)$badCtrl->getContent());

        $badLang = $make('GET', ['controllername' => 'index', 'lang' => 'xx-not-exist']);
        Assert::assertStringContainsString('errmsg', (string)$badLang->getContent());

        $ok = $make('GET', ['controllername' => 'index', 'lang' => 'zh-cn']);
        Assert::assertSame(200, $ok->getCode());
        Assert::assertStringContainsString('application/javascript', (string)$ok->getHeader('Content-Type'));
        $body = trim((string)$ok->getContent());
        Assert::assertMatchesRegularExpression('/^define\(/', $body);
        $json = substr($body, 7, strrpos($body, ')') - 7);
        $decoded = json_decode($json, true);
        Assert::assertTrue(is_array($decoded));
    }

    #[TestDox('后台与前台 Ajax icon 返回 SVG 及缓存头')]
    public function test006(): void
    {
        foreach ([\app\admin\controller\Ajax::class, \app\index\controller\Ajax::class] as $class) {
            $ctrl = (new ReflectionClass($class))->newInstanceWithoutConstructor();
            $req = Request::create('http://example.test/ajax/icon', 'GET', ['suffix' => 'pdf']);
            $req->request(['suffix' => 'pdf']);
            Stubs::inject($ctrl, $req, Stubs::view());
            $res = $ctrl->icon();

            Assert::assertSame(200, $res->getCode());
            Assert::assertStringContainsString('image/svg+xml', (string)$res->getHeader('Content-Type'));
            Assert::assertStringContainsString('public', (string)$res->getHeader('Cache-Control'));
            $content = (string)$res->getContent();
            Assert::assertStringContainsString('<svg', $content);
            Assert::assertStringContainsString('PDF', $content);

            $defaultCtrl = (new ReflectionClass($class))->newInstanceWithoutConstructor();
            Stubs::inject($defaultCtrl, Request::create('http://example.test/ajax/icon', 'GET'), Stubs::view());
            Assert::assertStringContainsString('FILE', (string)$defaultCtrl->icon()->getContent());
        }
    }

    #[TestDox('后台 Index login 校验失败、URL 清洗与登录参数传递')]
    public function test007(): void
    {
        $oldCaptcha = Config::get('fastadmin.login_captcha');
        Config::set('fastadmin.login_captcha', false);

        $make = static function (string $method, array $post = [], array $get = [], ?object $auth = null): array {
            $ctrl = new class () extends \app\admin\controller\Index {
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
            $uri = 'http://example.test/admin/index/login' . ($get ? ('?' . http_build_query($get)) : '');
            $req = Request::create($uri, $method, $post);
            $req->module('admin')->controller('index')->action('login');
            Stubs::inject($ctrl, $req, Stubs::view(), $auth ?: Stubs::auth());
            try {
                $result = $ctrl->login();
                return ['view', $result];
            } catch (ActionHaltException $e) {
                return [$e->kind, $e];
            }
        };

        try {
            // 已登录直接跳转成功
            $loggedAuth = Stubs::auth();
            $loggedAuth->loginFlag = true;
            [$kind1] = $make('GET', [], [], $loggedAuth);
            Assert::assertSame('success', $kind1);

            // 用户名长度不足 + javascript URL 被清洗回退默认 index/index，不触发登录
            $auth2 = Stubs::auth();
            [$kind2, $err2] = $make('POST', [
                'username'  => 'ab',
                'password'  => '123456',
                '__token__' => (Request::create('http://example.test/t', 'GET'))->token(),
            ], ['url' => 'javascript:alert(1)'], $auth2);
            Assert::assertSame('error', $kind2);
            Assert::assertSame('index/index', $err2->url);
            Assert::assertSame(0, $auth2->callCount('login'));
            Assert::assertTrue(!empty($err2->data['token']));

            // 伪造 token 拒绝
            $auth3 = Stubs::auth();
            [$kind3] = $make(
                'POST',
                ['username' => 'tester', 'password' => 'secret123', '__token__' => 'bad'],
                [],
                $auth3
            );
            Assert::assertSame('error', $kind3);
            Assert::assertSame(0, $auth3->callCount('login'));

            // 正常登录并传 keeplogin=1 -> 24 小时秒数
            $auth4 = Stubs::auth();
            $auth4->id = 5;
            [$kind4, $ok4] = $make('POST', [
                'username'  => 'tester',
                'password'  => 'secret123',
                'keeplogin' => '1',
                '__token__' => (Request::create('http://example.test/t', 'GET'))->token(),
            ], ['url' => 'index/dashboard'], $auth4);
            Assert::assertSame('success', $kind4);
            Assert::assertSame('index/dashboard', $ok4->url);
            Assert::assertSame(['tester', 'secret123', 86400], $auth4->lastCallArgs('login'));
            Assert::assertSame('tester', $ok4->data['username']);

            // 登录失败且无自定义错误信息时回退默认文案；不传 keeplogin 时 keetime 为 0
            $auth5 = Stubs::auth();
            $auth5->loginResult = false;
            $auth5->error = '';
            [$kind5, $err5] = $make('POST', [
                'username'  => 'tester',
                'password'  => 'wrongpass',
                '__token__' => (Request::create('http://example.test/t', 'GET'))->token(),
            ], [], $auth5);
            Assert::assertSame('error', $kind5);
            Assert::assertSame(__('Username or password is incorrect'), $err5->getMessage());
            Assert::assertSame(0, $auth5->lastCallArgs('login')[2]);

            // 开启验证码配置时缺少验证码字段直接被拦截
            Config::set('fastadmin.login_captcha', true);
            $auth6 = Stubs::auth();
            [$kind6] = $make('POST', [
                'username'  => 'tester',
                'password'  => 'secret123',
                '__token__' => (Request::create('http://example.test/t', 'GET'))->token(),
            ], [], $auth6);
            Assert::assertSame('error', $kind6);
            Assert::assertSame(0, $auth6->callCount('login'));
        } finally {
            Config::set('fastadmin.login_captcha', $oldCaptcha);
        }
    }

    #[TestDox('后台 Index logout 来源校验与退出流程')]
    public function test008(): void
    {
        $make = static function (array $post, string $referer): array {
            $ctrl = new class () extends \app\admin\controller\Index {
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
            $server = $referer !== '' ? ['HTTP_REFERER' => $referer] : [];
            $req = Request::create('http://example.test/admin/index/logout', 'POST', $post, [], [], $server);
            $auth = Stubs::auth();
            Stubs::inject($ctrl, $req, Stubs::view(), $auth);
            try {
                $res = $ctrl->logout();
                return ['view', $res, $auth];
            } catch (ActionHaltException $e) {
                return [$e->kind, $e, $auth];
            }
        };

        [$kind1, $err1, $auth1] = $make(['__token__' => 'x'], 'https://evil.example.com/steal');
        Assert::assertSame('error', $kind1);
        Assert::assertSame(__('Invalid request'), $err1->getMessage());
        Assert::assertSame(0, $auth1->callCount('logout'));

        $token = (Request::create('http://example.test/t', 'GET'))->token();
        [$kind2, $ok2, $auth2] = $make(['__token__' => $token], 'http://example.test/admin/index');
        Assert::assertSame('success', $kind2);
        Assert::assertSame('index/login', $ok2->url);
        Assert::assertSame(1, $auth2->callCount('logout'));
    }
}
