<?php

declare(strict_types=1);

namespace tests;

use app\api\controller\Ems as ApiEms;
use app\api\controller\Sms as ApiSms;
use app\common\model\User as UserModel;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\TestDox;
use tests\support\ApiStubs;
use tests\support\TestCase;
use think\Hook;

/**
 * api\SmsAndEms 测试套件
 */
final class ApiSmsEmsTest extends TestCase
{
    protected bool $isolateCache = true;
    /** @var array<string, mixed> 跨用例共享的测试工厂闭包与表上下文 */
    private static array $ctx = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $randMobileNum = static fn (): string => '199' . str_pad((string)random_int(0, 99999999), 8, '0', STR_PAD_LEFT);

        self::$ctx = compact('randMobileNum');
    }

    #[TestDox('Sms 控制器强制 POST 请求')]
    public function test001(): void
    {
        $req = ApiStubs::request('GET', [], 'sms', 'send');
        $r = ApiStubs::run(ApiSms::class, $req, ApiStubs::auth($req), static fn ($c) => $c->send());
        Assert::assertSame(0, $r['json']['code']);
        Assert::assertSame(__('请求错误'), $r['json']['msg']);
    }

    #[TestDox('Sms::send 图形验证码、手机号、事件名格式校验')]
    public function test002(): void
    {
        $randMobileNum = self::$ctx['randMobileNum'];

        // 开启发送前图形验证码：错误验证码在手机号格式校验之前直接拦截
        $rCap = ApiStubs::withFastadminConfig(['user_api_captcha' => true], static fn () => ApiStubs::run(
            ApiSms::class,
            ApiStubs::request('POST', ['mobile' => '123', 'captcha' => 'bad', 'type' => 'auto'], 'sms', 'send'),
            null,
            static fn ($c) => $c->send()
        ));
        // 上面 auth 为 null 时 _initialize 使用真实 Auth（noNeedLogin='*' 可匿名通过），仍然检查返回
        Assert::assertSame(0, $rCap['json']['code']);
        Assert::assertSame('验证码不正确', $rCap['json']['msg']);

        ApiStubs::withFastadminConfig(['user_api_captcha' => false], function () use ($randMobileNum): void {
            $runSend = static fn (array $post) => ApiStubs::run(
                ApiSms::class,
                ApiStubs::request('POST', $post, 'sms', 'send'),
                null,
                static fn ($c) => $c->send()
            );

            $rMob = $runSend(['mobile' => '123', 'event' => 'register']);
            Assert::assertSame(__('手机号不正确'), $rMob['json']['msg']);

            $mobile = $randMobileNum();
            $rEvShort = $runSend(['mobile' => $mobile, 'event' => 'ab']);
            Assert::assertSame(__('事件名称错误'), $rEvShort['json']['msg']);

            $rEvBadChar = $runSend(['mobile' => $mobile, 'event' => 'bad;event']);
            Assert::assertSame(__('事件名称错误'), $rEvBadChar['json']['msg']);
        });
    }

    #[TestDox('Sms::send 未注册/已注册业务状态限制与未挂载短信插件保护')]
    public function test003(): void
    {
        $randMobileNum = self::$ctx['randMobileNum'];

        if (!fast_test_db_available()) {
            Assert::markTestSkipped('数据库不可用');
        }

        ApiStubs::withFastadminConfig(['user_api_captcha' => false], function () use ($randMobileNum): void {
            $runSend = static fn (array $post) => ApiStubs::run(
                ApiSms::class,
                ApiStubs::request('POST', $post, 'sms', 'send'),
                null,
                static fn ($c) => $c->send()
            );

            // 未注册手机号执行 resetpwd / changepwd -> 未注册
            $newMobile = $randMobileNum();
            $rNotReg = $runSend(['mobile' => $newMobile, 'event' => 'resetpwd']);
            Assert::assertSame(__('未注册'), $rNotReg['json']['msg']);

            // 有已注册用户手机号时测试“已被注册/已被占用”与“未挂载插件拦截”
            $registered = UserModel::where('id', '>', 0)->where('mobile', '<>', '')->find();
            if ($registered) {
                $rReg = $runSend(['mobile' => $registered['mobile'], 'event' => 'register']);
                Assert::assertSame(__('已被注册'), $rReg['json']['msg']);

                $rChg = $runSend(['mobile' => $registered['mobile'], 'event' => 'changemobile']);
                Assert::assertSame(__('已被占用'), $rChg['json']['msg']);

                // 已注册手机号 + 正常可发送事件（如 login）：若未挂载 sms_send 钩子，应在发送短信前被拦截
                if (!Hook::get('sms_send')) {
                    $rNoPlugin = $runSend(['mobile' => $registered['mobile'], 'event' => 'login']);
                    Assert::assertSame(0, $rNoPlugin['json']['code']);
                    Assert::assertSame(__('请在后台插件管理安装短信验证插件'), $rNoPlugin['json']['msg']);
                }
            }

            // 新手机号 + register 事件走到未挂载插件分支（绝不触发真实短信发送）
            if (!Hook::get('sms_send')) {
                $rNoPluginNew = $runSend(['mobile' => $newMobile, 'event' => 'register']);
                Assert::assertSame(0, $rNoPluginNew['json']['code']);
                Assert::assertSame(__('请在后台插件管理安装短信验证插件'), $rNoPluginNew['json']['msg']);
            }
        });
    }

    #[TestDox('Sms::check 参数与验证码格式、用户状态及错误验证码校验')]
    public function test004(): void
    {
        $randMobileNum = self::$ctx['randMobileNum'];

        $runCheck = static fn (array $post) => ApiStubs::run(
            ApiSms::class,
            ApiStubs::request('POST', $post, 'sms', 'check'),
            null,
            static fn ($c) => $c->check()
        );

        $rMob = $runCheck(['mobile' => '123', 'captcha' => '123456']);
        Assert::assertSame(__('手机号不正确'), $rMob['json']['msg']);

        $mobile = $randMobileNum();
        $rEvent = $runCheck(['mobile' => $mobile, 'event' => 'a', 'captcha' => '123456']);
        Assert::assertSame(__('事件名称错误'), $rEvent['json']['msg']);

        $rCapShort = $runCheck(['mobile' => $mobile, 'event' => 'register', 'captcha' => '12']);
        Assert::assertSame(__('验证码格式错误'), $rCapShort['json']['msg']);

        $rCapSym = $runCheck(['mobile' => $mobile, 'event' => 'register', 'captcha' => 'ab!@']);
        Assert::assertSame(__('验证码格式错误'), $rCapSym['json']['msg']);

        if (!fast_test_db_available()) {
            Assert::markTestSkipped('数据库不可用（格式校验断言已通过）');
        }

        // 格式合法但数据库无记录的错误验证码 -> 验证码不正确
        $rWrongCode = $runCheck(['mobile' => $mobile, 'event' => 'register', 'captcha' => '987654']);
        Assert::assertSame(0, $rWrongCode['json']['code']);
        Assert::assertSame(__('验证码不正确'), $rWrongCode['json']['msg']);

        // 已注册手机号在 check 中也优先返回“已被注册”
        $registered = UserModel::where('id', '>', 0)->where('mobile', '<>', '')->find();
        if ($registered) {
            $rReg = $runCheck(['mobile' => $registered['mobile'], 'event' => 'register', 'captcha' => '123456']);
            Assert::assertSame(__('已被注册'), $rReg['json']['msg']);
        }
    }

    #[TestDox('Ems::send/check 邮箱格式、事件名、验证码格式与业务状态校验')]
    public function test005(): void
    {
        // Ems _initialize 不限制 POST：GET 请求读取空 post email 返回“邮箱格式错误”（与 Sms 差异点）
        $reqGet = ApiStubs::request('GET', [], 'ems', 'send');
        $rGet = ApiStubs::run(ApiEms::class, $reqGet, ApiStubs::auth($reqGet), static fn ($c) => $c->send());
        Assert::assertSame(0, $rGet['json']['code']);
        Assert::assertSame(__('邮箱格式错误'), $rGet['json']['msg']);

        $runSend = static fn (array $post) => ApiStubs::run(
            ApiEms::class,
            ApiStubs::request('POST', $post, 'ems', 'send'),
            null,
            static fn ($c) => $c->send()
        );
        $runCheck = static fn (array $post) => ApiStubs::run(
            ApiEms::class,
            ApiStubs::request('POST', $post, 'ems', 'check'),
            null,
            static fn ($c) => $c->check()
        );

        $rBadEmail = $runSend(['email' => 'not-an-email', 'event' => 'register']);
        Assert::assertSame(__('邮箱格式错误'), $rBadEmail['json']['msg']);

        $suffix = bin2hex(random_bytes(5));
        $newEmail = 'no_user_' . $suffix . '@example.test';
        $rBadEvent = $runSend(['email' => $newEmail, 'event' => 'a!']);
        Assert::assertSame(__('事件名称错误'), $rBadEvent['json']['msg']);

        $rCapFmt = $runCheck(['email' => $newEmail, 'event' => 'register', 'captcha' => '1']);
        Assert::assertSame(__('验证码格式错误'), $rCapFmt['json']['msg']);

        if (!fast_test_db_available()) {
            Assert::markTestSkipped('数据库不可用（格式校验断言已通过）');
        }

        // 未注册邮箱执行 resetpwd -> 未注册
        $rNotReg = $runSend(['email' => $newEmail, 'event' => 'resetpwd']);
        Assert::assertSame(__('未注册'), $rNotReg['json']['msg']);

        // 已存在邮箱测试“已被注册/已被占用”
        $registered = UserModel::where('id', '>', 0)->where('email', '<>', '')->find();
        if ($registered) {
            $rReg = $runSend(['email' => $registered['email'], 'event' => 'register']);
            Assert::assertSame(__('已被注册'), $rReg['json']['msg']);

            $rChg = $runSend(['email' => $registered['email'], 'event' => 'changeemail']);
            Assert::assertSame(__('已被占用'), $rChg['json']['msg']);
        }

        // 邮箱验证码错误（无 fa_ems 记录）
        $rWrongEms = $runCheck(['email' => $newEmail, 'event' => 'register', 'captcha' => '123456']);
        Assert::assertSame(0, $rWrongEms['json']['code']);
        Assert::assertSame(__('验证码不正确'), $rWrongEms['json']['msg']);
    }
}
