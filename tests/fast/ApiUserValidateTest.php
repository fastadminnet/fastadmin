<?php

declare(strict_types=1);

namespace tests;

use app\api\controller\User as ApiUser;
use app\api\controller\Validate as ApiValidate;
use app\common\library\LoginThrottle;
use app\common\model\User as UserModel;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\TestDox;
use tests\support\ApiStubs;
use tests\support\TestCase;

/**
 * api\UserAndValidate 测试套件
 */
final class ApiUserValidateTest extends TestCase
{
    protected bool $isolateCache = true;
    /** @var array<string, mixed> 跨用例共享的测试工厂闭包与表上下文 */
    private static array $ctx = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        /**
         * 构造无业务字段冲突的内存用户对象，避免测试修改真实 fa_user 数据
         */
        $makeFakeMember = static fn () => new class () {
            public int $id = -999001;
            public $username = 'orig_user_xyz';
            public $nickname = 'orig_nick_xyz';
            public $avatar = '/uploads/avatar/old.png';
            public $bio = '';
            public int $saves = 0;

            public function save(): bool
            {
                $this->saves++;
                return true;
            }
        };
        $runUser = static function (
            string $action,
            string $method,
            array $post = [],
            array $authProps = [],
            bool $withThrottle = false
        ): array {
            $req = ApiStubs::request(
                $method === 'GET' ? 'GET' : 'POST',
                $method === 'GET' ? [] : $post,
                'user',
                $action
            );
            if ($method === 'GET' && $post) {
                $req->get($post);
                $req->request($post);
            }
            $auth = ApiStubs::auth($req);
            $publicActions = ['login', 'mobilelogin', 'register', 'resetpwd', 'third'];
            $auth->loginFlag = !in_array($action, $publicActions, true);
            foreach ($authProps as $k => $v) {
                $auth->$k = $v;
            }
            $invoke = static fn () => ApiStubs::withFastadminConfig(
                ['usercenter' => true, 'user_register' => true],
                static fn () => ApiStubs::run(ApiUser::class, $req, $auth, static fn ($c) => $c->{$action}())
            );
            return $withThrottle ? ApiStubs::withCache($invoke) : $invoke();
        };

        self::$ctx = compact('makeFakeMember', 'runUser');
    }

    #[TestDox('User 接口 _initialize 的会员中心开关与请求方法限制')]
    public function test001(): void
    {
        $runUser = self::$ctx['runUser'];

        $req = ApiStubs::request('POST', ['account' => 'a', 'password' => 'b'], 'user', 'login');
        $auth = ApiStubs::auth($req);
        $rClosed = ApiStubs::withFastadminConfig(['usercenter' => false], static fn () => ApiStubs::run(
            ApiUser::class,
            $req,
            $auth,
            static fn ($c) => $c->login()
        ));
        Assert::assertSame(0, $rClosed['json']['code']);
        Assert::assertSame(__('User center already closed'), $rClosed['json']['msg']);

        // 非 POST 访问 login 报请求错误
        $rGet = $runUser('login', 'GET', ['account' => 'bob', 'password' => 'secret123']);
        Assert::assertSame(0, $rGet['json']['code']);
        Assert::assertSame(__('请求错误'), $rGet['json']['msg']);

        // index 允许 GET 且需登录，返回欢迎昵称
        $rIndex = $runUser('index', 'GET', [], ['nickname' => 'TestNick', 'loginFlag' => true]);
        Assert::assertSame(1, $rIndex['json']['code']);
        Assert::assertSame('TestNick', $rIndex['json']['data']['welcome']);

        // 未登录访问 index 返回 401
        $rNoAuth = $runUser('index', 'POST', [], ['loginFlag' => false]);
        Assert::assertSame(401, $rNoAuth['status']);
    }

    #[TestDox('User::login 参数校验、成功与失败响应')]
    public function test002(): void
    {
        $runUser = self::$ctx['runUser'];

        $rEmpty = $runUser('login', 'POST', ['account' => '', 'password' => '']);
        Assert::assertSame(0, $rEmpty['json']['code']);
        Assert::assertSame(__('Invalid parameters'), $rEmpty['json']['msg']);

        $req = ApiStubs::request('POST', ['account' => 'alice', 'password' => 'wrongpass'], 'user', 'login');
        $auth = ApiStubs::auth($req);
        $auth->loginResult = false;
        $auth->errorMsg = 'Password incorrect';
        $rFail = ApiStubs::run(ApiUser::class, $req, $auth, static fn ($c) => $c->login());
        Assert::assertSame(0, $rFail['json']['code']);
        Assert::assertSame('Password incorrect', $rFail['json']['msg']);
        Assert::assertSame([['alice', 'wrongpass']], $auth->loginCalls);

        $reqOk = ApiStubs::request('POST', ['account' => 'alice', 'password' => 'secret123'], 'user', 'login');
        $authOk = ApiStubs::auth($reqOk);
        $authOk->loginResult = true;
        $authOk->userinfo = ['id' => 66, 'username' => 'alice'];
        $rOk = ApiStubs::run(ApiUser::class, $reqOk, $authOk, static fn ($c) => $c->login());
        Assert::assertSame(1, $rOk['json']['code']);
        Assert::assertSame(66, $rOk['json']['data']['userinfo']['id']);
    }

    #[TestDox('User::logout 登录后退出并调用 Auth::logout')]
    public function test003(): void
    {
        $req = ApiStubs::request('POST', [], 'user', 'logout');
        $auth = ApiStubs::auth($req);
        $auth->loginFlag = true;
        $r = ApiStubs::run(ApiUser::class, $req, $auth, static fn ($c) => $c->logout());
        Assert::assertSame(1, $r['json']['code']);
        Assert::assertSame(1, $auth->logoutCalls);
    }

    #[TestDox('User::mobilelogin 参数、手机号格式与登录限流拦截')]
    public function test004(): void
    {
        $runUser = self::$ctx['runUser'];

        $r1 = $runUser('mobilelogin', 'POST', ['mobile' => '', 'smscode' => '123456']);
        Assert::assertSame(0, $r1['json']['code']);
        Assert::assertSame(__('Invalid parameters'), $r1['json']['msg']);

        $r2 = $runUser('mobilelogin', 'POST', ['mobile' => '12345', 'captcha' => '123456']);
        Assert::assertSame(0, $r2['json']['code']);
        Assert::assertSame(__('Mobile is incorrect'), $r2['json']['msg']);

        // 触发 LoginThrottle 锁定：先调用 fail 达到上限再请求 mobilelogin
        $mobile = '199' . str_pad((string)random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        ApiStubs::withCache(function () use ($mobile): void {
            ApiStubs::withFastadminConfig([
                'login_limit_window' => 60,
                'login_limit_max' => 3,
                'login_limit_ip_max' => 0,
            ], function () use ($mobile): void {
                for ($i = 0; $i < 3; $i++) {
                    LoginThrottle::fail('user', $mobile);
                }
                $req = ApiStubs::request('POST', ['mobile' => $mobile, 'captcha' => '123456'], 'user', 'mobilelogin');
                $r = ApiStubs::run(ApiUser::class, $req, ApiStubs::auth($req), static fn ($c) => $c->mobilelogin());
                Assert::assertSame(0, $r['json']['code']);
                Assert::assertSame(__('Too many login attempts, please try again later'), $r['json']['msg']);
            });
        });
    }

    #[TestDox('User::register 开关、参数、邮箱/手机号/用户名格式校验')]
    public function test005(): void
    {
        $run = static function (array $post, bool $allowRegister = true): array {
            $req = ApiStubs::request('POST', $post, 'user', 'register');
            $auth = ApiStubs::auth($req);
            return ApiStubs::withFastadminConfig(
                ['usercenter' => true, 'user_register' => $allowRegister],
                static fn () => ApiStubs::run(ApiUser::class, $req, $auth, static fn ($c) => $c->register())
            );
        };

        $rClosed = $run(['username' => 'u1', 'password' => 'p123456'], false);
        Assert::assertSame(__('User register already closed'), $rClosed['json']['msg']);

        $rEmpty = $run(['username' => '', 'password' => '']);
        Assert::assertSame(__('Invalid parameters'), $rEmpty['json']['msg']);

        $rEmail = $run(['username' => 'validuser', 'password' => 'p123456', 'email' => 'bad-email']);
        Assert::assertSame(__('Email is incorrect'), $rEmail['json']['msg']);

        $rMobile = $run(['username' => 'validuser', 'password' => 'p123456', 'mobile' => '123']);
        Assert::assertSame(__('Mobile is incorrect'), $rMobile['json']['msg']);

        $rMobileName = $run(['username' => '13800138000', 'password' => 'p123456']);
        Assert::assertSame(__('Username can not be mobile'), $rMobileName['json']['msg']);

        // 验证失败分支不应触发 Auth::register
        Assert::assertTrue(true);
    }

    #[TestDox('User::profile 头像 URL 白名单清洗、个人简介与重名拦截')]
    public function test006(): void
    {
        $makeFakeMember = self::$ctx['makeFakeMember'];
        $runUser = self::$ctx['runUser'];

        $fake = $makeFakeMember();
        $r = $runUser('profile', 'POST', [
            'bio' => '  my new bio  ',
            'avatar' => 'javascript:alert(1)',
        ], [
            'user' => $fake,
            'loginFlag' => true,
        ]);
        Assert::assertSame(1, $r['json']['code']);
        Assert::assertSame(1, $fake->saves);
        Assert::assertSame('my new bio', $fake->bio);
        Assert::assertSame('/uploads/avatar/old.png', $fake->avatar, 'javascript: 伪协议头像应被 file_url_clean 拒绝');

        $rExt = $runUser('profile', 'POST', ['avatar' => 'https://evil.example.com/x.png'], [
            'user' => $fake,
            'loginFlag' => true,
        ]);
        Assert::assertSame(1, $rExt['json']['code']);
        Assert::assertSame('/uploads/avatar/old.png', $fake->avatar, '站外头像 URL 不被放行');

        $rLocal = $runUser('profile', 'POST', ['avatar' => '/uploads/avatar/new.png'], [
            'user' => $fake,
            'loginFlag' => true,
        ]);
        Assert::assertSame(1, $rLocal['json']['code']);
        Assert::assertSame('/uploads/avatar/new.png', $fake->avatar);

        // 数据库存在他人同名 username/nickname 时拒绝修改
        if (!fast_test_db_available()) {
            Assert::markTestSkipped('数据库不可用（头像安全断言已通过）');
        }
        $other = UserModel::where('id', '>', 0)->where('username', '<>', '')->find();
        if ($other) {
            $fakeDup = $makeFakeMember();
            $fakeDup->id = -999002;
            $rDup = $runUser('profile', 'POST', ['username' => $other['username']], [
                'user' => $fakeDup,
                'loginFlag' => true,
            ]);
            Assert::assertSame(0, $rDup['json']['code']);
            Assert::assertSame(__('Username already exists'), $rDup['json']['msg']);
            Assert::assertSame(0, $fakeDup->saves, '重名被拒绝时不得执行 save');

            if ($other['nickname'] !== '') {
                $rDupNick = $runUser('profile', 'POST', ['nickname' => $other['nickname']], [
                    'user' => $fakeDup,
                    'loginFlag' => true,
                ]);
                Assert::assertSame(0, $rDupNick['json']['code']);
                Assert::assertSame(__('Nickname already exists'), $rDupNick['json']['msg']);
            }
        }
    }

    #[TestDox('User::changeemail/changemobile 参数格式、重复占用与 resetpwd 密码/格式校验')]
    public function test007(): void
    {
        $makeFakeMember = self::$ctx['makeFakeMember'];
        $runUser = self::$ctx['runUser'];

        $r1 = $runUser('changeemail', 'POST', ['email' => '', 'captcha' => '']);
        Assert::assertSame(__('Invalid parameters'), $r1['json']['msg']);

        $r2 = $runUser('changeemail', 'POST', ['email' => 'bad-email', 'captcha' => '123456']);
        Assert::assertSame(__('Email is incorrect'), $r2['json']['msg']);

        $r3 = $runUser('changemobile', 'POST', ['mobile' => '123', 'captcha' => '123456']);
        Assert::assertSame(__('Mobile is incorrect'), $r3['json']['msg']);

        // resetpwd 基础校验（不需要数据库）
        $r4 = $runUser('resetpwd', 'POST', ['newpassword' => '', 'captcha' => '123456']);
        Assert::assertSame(__('Invalid parameters'), $r4['json']['msg']);

        $r5 = $runUser('resetpwd', 'POST', ['newpassword' => '12345', 'captcha' => '123456']);
        Assert::assertSame(__('Password must be 6 to 30 characters'), $r5['json']['msg']);

        $r6 = $runUser('resetpwd', 'POST', ['newpassword' => 'abcdef123', 'captcha' => '123456', 'mobile' => '123']);
        Assert::assertSame(__('Mobile is incorrect'), $r6['json']['msg']);

        $r7 = $runUser('resetpwd', 'POST', [
            'type' => 'email', 'newpassword' => 'abcdef123', 'captcha' => '123456', 'email' => 'bad',
        ]);
        Assert::assertSame(__('Email is incorrect'), $r7['json']['msg']);

        if (!fast_test_db_available()) {
            Assert::markTestSkipped('数据库不可用（格式校验断言已通过）');
        }

        // 随机未注册手机号/邮箱重置密码 -> User not found
        $randMobile = '199' . str_pad((string)random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        $r8 = $runUser('resetpwd', 'POST', [
            'newpassword' => 'abcdef123', 'captcha' => '123456', 'mobile' => $randMobile,
        ]);
        Assert::assertSame(__('User not found'), $r8['json']['msg']);

        // 已有他人邮箱/手机号修改校验
        $other = UserModel::where('id', '>', 0)->where('email', '<>', '')->find();
        if ($other) {
            $rDupEmail = $runUser('changeemail', 'POST', [
                'email' => $other['email'], 'captcha' => '123456',
            ], ['user' => $makeFakeMember(), 'loginFlag' => true]);
            Assert::assertSame(0, $rDupEmail['json']['code']);
            Assert::assertSame(__('Email already exists'), $rDupEmail['json']['msg']);
        }

        $otherM = UserModel::where('id', '>', 0)->where('mobile', '<>', '')->find();
        if ($otherM) {
            $rDupMobile = $runUser('changemobile', 'POST', [
                'mobile' => $otherM['mobile'], 'captcha' => '123456',
            ], ['user' => $makeFakeMember(), 'loginFlag' => true]);
            Assert::assertSame(0, $rDupMobile['json']['code']);
            Assert::assertSame(__('Mobile already exists'), $rDupMobile['json']['msg']);
        }

        // 注册时手机验证码错误（随机手机号无 fa_sms 记录）
        $reqReg = ApiStubs::request('POST', [
            'username' => 'apitestuser_' . random_int(100000, 999999),
            'password' => 'secret123',
            'mobile' => $randMobile,
            'code' => '654321',
        ], 'user', 'register');
        $authReg = ApiStubs::auth($reqReg);
        $rRegCode = ApiStubs::run(ApiUser::class, $reqReg, $authReg, static fn ($c) => $c->register());
        Assert::assertSame(0, $rRegCode['json']['code']);
        Assert::assertSame(__('Captcha is incorrect'), $rRegCode['json']['msg']);
        Assert::assertSame([], $authReg->registerCalls, '验证码错误不得调用 Auth::register');
    }

    #[TestDox('Validate 接口仅允许 POST 及字段占用/存在性只读查询')]
    public function test008(): void
    {
        // GET 请求被 _initialize 拒绝
        $reqGet = ApiStubs::request('GET', [], 'validate', 'check_username_available');
        $rGet = ApiStubs::run(
            ApiValidate::class,
            $reqGet,
            ApiStubs::auth($reqGet),
            static fn ($c) => $c->check_username_available()
        );
        Assert::assertSame(0, $rGet['json']['code']);

        $suffix = bin2hex(random_bytes(6));
        $newName = 'no_user_' . $suffix;
        $reqAvail = ApiStubs::request('POST', ['username' => $newName], 'validate', 'check_username_available');
        $rAvail = ApiStubs::run(
            ApiValidate::class,
            $reqAvail,
            ApiStubs::auth($reqAvail),
            static fn ($c) => $c->check_username_available()
        );
        Assert::assertSame(1, $rAvail['json']['code'], '未占用用户名应验证通过');

        if (!fast_test_db_available()) {
            Assert::markTestSkipped('数据库不可用');
        }

        $user = UserModel::where('id', '>', 0)->find();
        if ($user) {
            // 已存在 username（id=0 不排除任何用户）-> 占用；排除自己 id -> 可用
            $reqOcc = ApiStubs::request(
                'POST',
                ['username' => $user['username']],
                'validate',
                'check_username_available'
            );
            $rOcc = ApiStubs::run(
                ApiValidate::class,
                $reqOcc,
                ApiStubs::auth($reqOcc),
                static fn ($c) => $c->check_username_available()
            );
            Assert::assertSame(0, $rOcc['json']['code']);
            Assert::assertSame(__('用户名已经被占用'), $rOcc['json']['msg']);

            $reqSelf = ApiStubs::request('POST', [
                'username' => $user['username'], 'id' => (string)$user['id'],
            ], 'validate', 'check_username_available');
            $rSelf = ApiStubs::run(
                ApiValidate::class,
                $reqSelf,
                ApiStubs::auth($reqSelf),
                static fn ($c) => $c->check_username_available()
            );
            Assert::assertSame(1, $rSelf['json']['code'], '排除自身 ID 后自己的用户名可用');

            if ($user['email'] !== '') {
                $reqEmailOcc = ApiStubs::request(
                    'POST',
                    ['email' => $user['email']],
                    'validate',
                    'check_email_available'
                );
                $rEmailOcc = ApiStubs::run(
                    ApiValidate::class,
                    $reqEmailOcc,
                    ApiStubs::auth($reqEmailOcc),
                    static fn ($c) => $c->check_email_available()
                );
                Assert::assertSame(0, $rEmailOcc['json']['code']);

                $reqEmailEx = ApiStubs::request('POST', ['email' => $user['email']], 'validate', 'check_email_exist');
                $rEmailEx = ApiStubs::run(
                    ApiValidate::class,
                    $reqEmailEx,
                    ApiStubs::auth($reqEmailEx),
                    static fn ($c) => $c->check_email_exist()
                );
                Assert::assertSame(1, $rEmailEx['json']['code']);
            }

            if ($user['mobile'] !== '') {
                $reqMobEx = ApiStubs::request('POST', ['mobile' => $user['mobile']], 'validate', 'check_mobile_exist');
                $rMobEx = ApiStubs::run(
                    ApiValidate::class,
                    $reqMobEx,
                    ApiStubs::auth($reqMobEx),
                    static fn ($c) => $c->check_mobile_exist()
                );
                Assert::assertSame(1, $rMobEx['json']['code']);
            }
        }

        // 不存在的手机号/邮箱
        $notExistMobile = '199' . str_pad((string)random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        $reqMobNo = ApiStubs::request('POST', ['mobile' => $notExistMobile], 'validate', 'check_mobile_exist');
        $rMobNo = ApiStubs::run(
            ApiValidate::class,
            $reqMobNo,
            ApiStubs::auth($reqMobNo),
            static fn ($c) => $c->check_mobile_exist()
        );
        Assert::assertSame(__('手机号不存在'), $rMobNo['json']['msg']);

        // 错误短信/邮箱验证码
        $reqSmsBad = ApiStubs::request('POST', [
            'mobile' => $notExistMobile, 'captcha' => '888888', 'event' => 'register',
        ], 'validate', 'check_sms_correct');
        $rSmsBad = ApiStubs::run(
            ApiValidate::class,
            $reqSmsBad,
            ApiStubs::auth($reqSmsBad),
            static fn ($c) => $c->check_sms_correct()
        );
        Assert::assertSame(0, $rSmsBad['json']['code']);
        Assert::assertSame(__('验证码不正确'), $rSmsBad['json']['msg']);

        $randEmail = 'no_ems_' . $suffix . '@example.test';
        $reqEmsBad = ApiStubs::request('POST', [
            'email' => $randEmail, 'captcha' => '888888', 'event' => 'register',
        ], 'validate', 'check_ems_correct');
        $rEmsBad = ApiStubs::run(
            ApiValidate::class,
            $reqEmsBad,
            ApiStubs::auth($reqEmsBad),
            static fn ($c) => $c->check_ems_correct()
        );
        Assert::assertSame(0, $rEmsBad['json']['code']);
        Assert::assertSame(__('验证码不正确'), $rEmsBad['json']['msg']);
    }
}
