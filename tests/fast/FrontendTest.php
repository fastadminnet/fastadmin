<?php

declare(strict_types=1);

namespace tests;

use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\TestDox;
use tests\support\Stubs;
use tests\support\TestCase;
use think\Config;
use think\Request;

/**
 * index\FrontendAndUser 测试套件
 */
final class FrontendTest extends TestCase
{
    #[TestDox('Frontend assignconfig 合并与 token 校验')]
    public function test001(): void
    {
        $ctrl = Stubs::frontend();
        $view = Stubs::view();
        $ctrl->setProtected('view', $view);

        $ctrl->callAssignConfig('upload', ['cdn' => '/cdn']);
        $ctrl->callAssignConfig(['api' => '/api']);
        Assert::assertSame(['cdn' => '/cdn'], $view->config['upload']);
        Assert::assertSame('/api', $view->config['api']);

        $token = (Request::create('http://example.test/f', 'GET'))->token();
        $ctrl->setProtected('request', Request::create('http://example.test/post', 'POST', ['__token__' => $token]));
        $ctrl->callToken();
        Assert::assertTrue(true);
    }

    #[TestDox('前台 Ajax lang 与 icon 接口行为')]
    public function test002(): void
    {
        $makeLang = static function (string $method, array $get): \think\Response {
            $ctrl = new class () extends \app\index\controller\Ajax {
                public function __construct()
                {
                }
            };
            $req = Request::create('http://example.test/index/ajax/lang', $method, $get);
            $req->module('index')->controller('ajax')->action('lang');
            Stubs::inject($ctrl, $req, Stubs::view());
            return $ctrl->lang();
        };

        $post = $makeLang('POST', ['controllername' => 'index', 'lang' => 'zh-cn']);
        Assert::assertStringContainsString('请求类型错误', (string)$post->getContent());

        $bad = $makeLang('GET', ['controllername' => 'index,foo', 'lang' => 'zh-cn']);
        Assert::assertStringContainsString('参数错误', (string)$bad->getContent());
        $badLang = $makeLang('GET', ['controllername' => 'index', 'lang' => 'en-us-not-allowed']);
        Assert::assertStringContainsString('参数错误', (string)$badLang->getContent());

        $ok = $makeLang('GET', ['controllername' => 'index', 'lang' => 'zh-cn']);
        Assert::assertSame(200, $ok->getCode());
        Assert::assertStringContainsString('application/javascript', (string)$ok->getHeader('Content-Type'));
        $body = trim((string)$ok->getContent());
        Assert::assertMatchesRegularExpression('/^define\(/', $body);
    }

    #[TestDox('前台 User login 验证、CSRF 与登录后跳转 URL')]
    public function test003(): void
    {
        // 未登录但 URL 为 javascript 协议时经 url_clean 过滤，不允许原样跳转
        [$ctrl, , , $auth] = Stubs::userCtrl('GET', ['url' => 'javascript:alert(1)']);
        $auth->id = 99;
        [$kind1] = Stubs::call($ctrl, 'login');
        Assert::assertSame('success', $kind1);

        // 密码过短被校验拦截且不调用 auth->login
        [$ctrl2, , , $auth2] = Stubs::userCtrl('POST', [
            'account'   => 'alice',
            'password'  => '123',
            '__token__' => (Request::create('http://example.test/t', 'GET'))->token(),
        ]);
        [$kind2] = Stubs::call($ctrl2, 'login');
        Assert::assertSame('error', $kind2);
        Assert::assertSame(0, $auth->callCount('login'));
        Assert::assertSame(0, $auth2->callCount('login'));

        // 错误 token 拒绝登录
        [$ctrl3, , , $auth3] = Stubs::userCtrl('POST', [
            'account'   => 'alice',
            'password'  => 'secret123',
            '__token__' => 'forged',
        ]);
        [$kind3] = Stubs::call($ctrl3, 'login');
        Assert::assertSame('error', $kind3);
        Assert::assertSame(0, $auth3->callCount('login'));

        // 正常登录成功，跳转到安全的相对 url
        [$ctrl4, , , $auth4] = Stubs::userCtrl('POST', [
            'account'   => 'alice',
            'password'  => 'secret123',
            'url'       => '/user/profile',
            '__token__' => (Request::create('http://example.test/t', 'GET'))->token(),
        ]);
        [$kind4, $ok4] = Stubs::call($ctrl4, 'login');
        Assert::assertSame('success', $kind4);
        Assert::assertSame('/user/profile', $ok4->url);
        Assert::assertSame(['alice', 'secret123', 0], $auth4->lastCallArgs('login'));

        // auth 登录失败时透传错误信息
        $failAuth = Stubs::auth();
        $failAuth->loginResult = false;
        $failAuth->error = 'Password is incorrect';
        [$ctrl5] = Stubs::userCtrl('POST', [
            'account'   => 'alice',
            'password'  => 'wrongpass',
            '__token__' => (Request::create('http://example.test/t', 'GET'))->token(),
        ], [], $failAuth);
        [$kind5, $err5] = Stubs::call($ctrl5, 'login');
        Assert::assertSame('error', $kind5);
        Assert::assertSame('Password is incorrect', $err5->getMessage());
    }

    #[TestDox('前台 User register 开关、手机号用户名与注册流程')]
    public function test004(): void
    {
        $keys = ['user_register', 'user_register_captcha'];
        $backup = [];
        foreach ($keys as $k) {
            $backup[$k] = Config::get('fastadmin.' . $k);
        }
        try {
            Config::set('fastadmin.user_register', false);
            [$ctrl0, , , $auth0] = Stubs::userCtrl('GET');
            [$kind0, $err0] = Stubs::call($ctrl0, 'register');
            Assert::assertSame('error', $kind0);
            Assert::assertSame(__('User register already closed'), $err0->getMessage());

            Config::set('fastadmin.user_register', true);
            Config::set('fastadmin.user_register_captcha', false);

            // 用户名不能是纯手机号
            [$ctrl1, , , $auth1] = Stubs::userCtrl('POST', [
                'username'  => '13800138000',
                'password'  => 'secret123',
                'email'     => 'u@example.com',
                '__token__' => (Request::create('http://example.test/t', 'GET'))->token(),
            ]);
            [$kind1, $err1] = Stubs::call($ctrl1, 'register');
            Assert::assertSame('error', $kind1);
            Assert::assertSame(__('Username can not be mobile'), $err1->getMessage());
            Assert::assertSame(0, $auth1->callCount('register'));

            // 邮箱格式非法拦截
            [$ctrl2, , , $auth2] = Stubs::userCtrl('POST', [
                'username'  => 'validuser',
                'password'  => 'secret123',
                'email'     => 'not-an-email',
                '__token__' => (Request::create('http://example.test/t', 'GET'))->token(),
            ]);
            [$kind2] = Stubs::call($ctrl2, 'register');
            Assert::assertSame('error', $kind2);
            Assert::assertSame(0, $auth2->callCount('register'));

            // 正常注册并回写邮箱/手机验证标记
            $regAuth = Stubs::auth();
            $regUser = Stubs::userModel();
            $regAuth->user = $regUser;
            [$ctrl3] = Stubs::userCtrl('POST', [
                'username'  => 'validuser',
                'password'  => 'secret123',
                'email'     => 'valid@example.com',
                'url'       => '/user',
                '__token__' => (Request::create('http://example.test/t', 'GET'))->token(),
            ], [], $regAuth);
            [$kind3, $ok3] = Stubs::call($ctrl3, 'register');
            Assert::assertSame('success', $kind3);
            Assert::assertSame('/user', $ok3->url);
            Assert::assertSame('validuser', $regAuth->lastCallArgs('register')[0]);
            Assert::assertSame(['email' => 0, 'mobile' => 0], $regUser->saves[0]['verification']);
        } finally {
            foreach ($backup as $k => $v) {
                Config::set('fastadmin.' . $k, $v);
            }
        }
    }

    #[TestDox('前台 User mobilelogin 参数校验与来源页安全判断')]
    public function test005(): void
    {
        [$ctrl1, , , $auth1] = Stubs::userCtrl('POST', ['mobile' => '', 'smscode' => '']);
        [$kind1] = Stubs::call($ctrl1, 'mobilelogin');
        Assert::assertSame('error', $kind1);
        Assert::assertSame(0, $auth1->callCount('login'));

        [$ctrl2, , , $auth2] = Stubs::userCtrl('POST', ['mobile' => '12345', 'smscode' => '123456']);
        [$kind2] = Stubs::call($ctrl2, 'mobilelogin');
        Assert::assertSame('error', $kind2);
        Assert::assertSame(0, $auth2->callCount('login'));

        // 同域 Referer 允许回填 url；跨域 Referer 不允许
        $sameView = Stubs::view();
        [$c1, , $v1] = Stubs::userCtrl('GET', [], ['HTTP_REFERER' => 'http://example.test/from/page'], null, $sameView);
        Stubs::call($c1, 'mobilelogin');
        Assert::assertSame('http://example.test/from/page', $v1->vars['url']);

        $extView = Stubs::view();
        [$c2, , $v2] = Stubs::userCtrl('GET', [], ['HTTP_REFERER' => 'https://evil.example.org/phish'], null, $extView);
        Stubs::call($c2, 'mobilelogin');
        Assert::assertSame('', $v2->vars['url']);

        // 登录/注册/退出页 Referer 不回填
        $loopView = Stubs::view();
        [$c3, , $v3] = Stubs::userCtrl(
            'GET',
            [],
            ['HTTP_REFERER' => 'http://example.test/user/login'],
            null,
            $loopView
        );
        Stubs::call($c3, 'mobilelogin');
        Assert::assertSame('', $v3->vars['url']);
    }

    #[TestDox('前台 User logout 强制同源 Referer 与 CSRF Token')]
    public function test006(): void
    {
        [$c1, , , $a1] = Stubs::userCtrl('POST', ['__token__' => 'x']);
        [$k1] = Stubs::call($c1, 'logout');
        Assert::assertSame('error', $k1);
        Assert::assertSame(0, $a1->callCount('logout'));

        [$c2, , , $a2] = Stubs::userCtrl(
            'POST',
            ['__token__' => (Request::create('http://example.test/t', 'GET'))->token()],
            ['HTTP_REFERER' => 'https://evil.example.org/x']
        );
        [$k2, $e2] = Stubs::call($c2, 'logout');
        Assert::assertSame('error', $k2);
        Assert::assertSame(__('Invalid request'), $e2->getMessage());
        Assert::assertSame(0, $a2->callCount('logout'));

        [$c3, , , $a3] = Stubs::userCtrl(
            'POST',
            ['__token__' => 'wrong-token'],
            ['HTTP_REFERER' => 'http://example.test/user/index']
        );
        [$k3] = Stubs::call($c3, 'logout');
        Assert::assertSame('error', $k3);
        Assert::assertSame(0, $a3->callCount('logout'));

        [$c4, , , $a4] = Stubs::userCtrl(
            'POST',
            ['__token__' => (Request::create('http://example.test/t', 'GET'))->token()],
            ['HTTP_REFERER' => 'http://example.test/user/index']
        );
        [$k4] = Stubs::call($c4, 'logout');
        Assert::assertSame('success', $k4);
        Assert::assertSame(1, $a4->callCount('logout'));
    }

    #[TestDox('前台 User changepwd 确认密码一致性与修改密码流程')]
    public function test007(): void
    {
        [$c1, , , $a1] = Stubs::userCtrl('POST', [
            'oldpassword'   => 'oldpass123',
            'newpassword'   => 'newpass123',
            'renewpassword' => 'different456',
            '__token__'     => (Request::create('http://example.test/t', 'GET'))->token(),
        ]);
        [$k1] = Stubs::call($c1, 'changepwd');
        Assert::assertSame('error', $k1);
        Assert::assertSame(0, $a1->callCount('changepwd'));

        [$c2, , , $a2] = Stubs::userCtrl('POST', [
            'oldpassword'   => 'oldpass123',
            'newpassword'   => 'newpass123',
            'renewpassword' => 'newpass123',
            '__token__'     => (Request::create('http://example.test/t', 'GET'))->token(),
        ]);
        [$k2] = Stubs::call($c2, 'changepwd');
        Assert::assertSame('success', $k2);
        Assert::assertSame(['newpass123', 'oldpass123', false], $a2->lastCallArgs('changepwd'));

        $failAuth = Stubs::auth();
        $failAuth->changepwdResult = false;
        $failAuth->error = 'Old password wrong';
        [$c3] = Stubs::userCtrl('POST', [
            'oldpassword'   => 'oldpass123',
            'newpassword'   => 'newpass123',
            'renewpassword' => 'newpass123',
            '__token__'     => (Request::create('http://example.test/t', 'GET'))->token(),
        ], [], $failAuth);
        [$k3, $e3] = Stubs::call($c3, 'changepwd');
        Assert::assertSame('error', $k3);
        Assert::assertSame('Old password wrong', $e3->getMessage());
    }
}
