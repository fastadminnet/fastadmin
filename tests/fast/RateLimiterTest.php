<?php

declare(strict_types=1);

namespace tests;

use app\common\library\LoginThrottle;
use app\common\library\RateLimiter;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\TestDox;
use tests\support\Stubs;
use tests\support\TestCase;
use think\Cache;
use think\Config;

/**
 * common\RateLimiter 测试套件
 */
final class RateLimiterTest extends TestCase
{
    /** @var array<string, mixed> 跨用例共享的测试工厂闭包与表上下文 */
    private static array $ctx = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $origRateLimiterCache = Cache::$handler;
        $withFreshCache = static function (callable $fn): void {
            $orig = Cache::$handler;
            Cache::$handler = Stubs::cache();
            try {
                $fn(Cache::$handler);
            } finally {
                Cache::$handler = $orig;
            }
        };
        $withThrottleConfig = static function (array $overrides, callable $fn) use ($withFreshCache): void {
            $keys = ['login_limit_window', 'login_limit_max', 'login_limit_ip_max'];
            $backup = [];
            foreach ($keys as $key) {
                $backup[$key] = config('fastadmin.' . $key);
            }
            try {
                $withFreshCache(static function () use ($overrides, $fn): void {
                    foreach ($overrides as $key => $value) {
                        Config::set('fastadmin.' . $key, $value);
                    }
                    $fn();
                });
            } finally {
                foreach ($backup as $key => $value) {
                    Config::set('fastadmin.' . $key, $value);
                }
            }
        };

        self::$ctx = compact('withFreshCache', 'withThrottleConfig');

        self::registerCleanup(static function () use ($origRateLimiterCache): void {
            Cache::$handler = $origRateLimiterCache;
        });
    }

    #[TestDox('固定窗口 hit/attempts/tooManyAttempts/availableIn/clear')]
    public function test001(): void
    {
        $withFreshCache = self::$ctx['withFreshCache'];

        $withFreshCache(static function (): void {
            $r1 = RateLimiter::hit('ip:1.1.1.1', 3, 60);
            Assert::assertTrue($r1['allowed']);
            Assert::assertSame(3, $r1['limit']);
            Assert::assertSame(1, $r1['used']);
            Assert::assertSame(2, $r1['remaining']);
            Assert::assertSame(0, $r1['retry_after']);
            Assert::assertTrue($r1['window'] >= 1 && $r1['window'] <= 60);
            Assert::assertTrue($r1['reset'] > time());

            RateLimiter::hit('ip:1.1.1.1', 3, 60);
            $third = RateLimiter::hit('ip:1.1.1.1', 3, 60);
            Assert::assertTrue($third['allowed']);
            Assert::assertSame(0, $third['remaining']);

            $fourth = RateLimiter::hit('ip:1.1.1.1', 3, 60);
            Assert::assertFalse($fourth['allowed']);
            Assert::assertSame(4, $fourth['used']);
            Assert::assertSame(0, $fourth['remaining']);
            Assert::assertGreaterThan(0, $fourth['retry_after']);

            Assert::assertSame(4, RateLimiter::attempts('ip:1.1.1.1', 60));
            Assert::assertTrue(RateLimiter::tooManyAttempts('ip:1.1.1.1', 3, 60));
            Assert::assertGreaterThan(0, RateLimiter::availableIn('ip:1.1.1.1', 3, 60));

            // 其他 key 互不影响
            Assert::assertSame(0, RateLimiter::attempts('ip:2.2.2.2', 60));
            Assert::assertFalse(RateLimiter::tooManyAttempts('ip:2.2.2.2', 3, 60));

            Assert::assertTrue(RateLimiter::clear('ip:1.1.1.1', 60));
            Assert::assertSame(0, RateLimiter::attempts('ip:1.1.1.1', 60));
            Assert::assertSame(0, RateLimiter::availableIn('ip:1.1.1.1', 3, 60));

            // amount 参数与最小阈值归一化
            $bulk = RateLimiter::hit('bulk', 5, 60, 4);
            Assert::assertSame(4, $bulk['used']);
            Assert::assertSame(1, $bulk['remaining']);
            $normalized = RateLimiter::hit('normalized', 0, 0);
            Assert::assertSame(1, $normalized['limit']);
            Assert::assertGreaterThan(0, $normalized['window']);
        });
    }

    #[TestDox('自然日 hitDaily/attemptsDaily 独立计数')]
    public function test002(): void
    {
        $withFreshCache = self::$ctx['withFreshCache'];

        $withFreshCache(static function (): void {
            Assert::assertSame(0, RateLimiter::attemptsDaily('daily:u1'));
            $first = RateLimiter::hitDaily('daily:u1', 2);
            Assert::assertTrue($first['allowed']);
            Assert::assertSame(1, $first['used']);
            RateLimiter::hitDaily('daily:u1', 2);
            $third = RateLimiter::hitDaily('daily:u1', 2);
            Assert::assertFalse($third['allowed']);
            Assert::assertSame(3, RateLimiter::attemptsDaily('daily:u1'));
        });
    }

    #[TestDox('冷却锁 acquire/put/remaining/forget')]
    public function test003(): void
    {
        $withFreshCache = self::$ctx['withFreshCache'];

        $withFreshCache(static function (): void {
            Assert::assertSame(0, RateLimiter::remaining('cooldown'));
            Assert::assertSame(0, RateLimiter::acquire('cooldown', 30));

            $wait = RateLimiter::acquire('cooldown', 30);
            Assert::assertGreaterThan(0, $wait);
            Assert::assertTrue($wait <= 30);
            Assert::assertGreaterThan(0, RateLimiter::remaining('cooldown'));

            Assert::assertTrue(RateLimiter::forget('cooldown'));
            Assert::assertSame(0, RateLimiter::remaining('cooldown'));
            Assert::assertSame(0, RateLimiter::acquire('cooldown', 10));

            Assert::assertTrue(RateLimiter::put('cooldown', 50));
            Assert::assertGreaterThan(40, RateLimiter::remaining('cooldown'));
            RateLimiter::forget('cooldown');
        });
    }

    #[TestDox('缓存异常时按 fail-open 放行且不抛异常')]
    public function test004(): void
    {
        $withFreshCache = self::$ctx['withFreshCache'];

        $withFreshCache(static function (object $cache): void {
            $cache->failAll = true;
            $result = RateLimiter::hit('broken', 2, 60);
            Assert::assertTrue($result['allowed']);
            Assert::assertSame(2, $result['limit']);
            Assert::assertSame(0, $result['used']);
            Assert::assertSame(2, $result['remaining']);
            Assert::assertSame(0, $result['retry_after']);

            Assert::assertSame(0, RateLimiter::attempts('broken', 60));
            Assert::assertSame(0, RateLimiter::attemptsDaily('broken'));
            Assert::assertSame(0, RateLimiter::availableIn('broken', 2, 60));
            Assert::assertSame(0, RateLimiter::remaining('broken'));
            Assert::assertSame(0, RateLimiter::acquire('broken', 10));
            Assert::assertFalse(RateLimiter::put('broken', 10));
            Assert::assertFalse(RateLimiter::forget('broken'));
            Assert::assertFalse(RateLimiter::clear('broken', 60));
        });
    }

    #[TestDox('LoginThrottle 账号维度失败锁定与成功后清除')]
    public function test005(): void
    {
        $withFreshCache = self::$ctx['withFreshCache'];
        $withThrottleConfig = self::$ctx['withThrottleConfig'];

        $cfg = ['login_limit_window' => 120, 'login_limit_max' => 3, 'login_limit_ip_max' => 50];
        $withThrottleConfig($cfg, static function (): void {
            $scope = 'test_user';
            $account = 'alice@example.com';
            Assert::assertSame(0, LoginThrottle::check($scope, $account, '203.0.113.1'));
            Assert::assertSame(0, LoginThrottle::fail($scope, $account, '203.0.113.1'));
            Assert::assertSame(0, LoginThrottle::fail($scope, $account, '203.0.113.1'));
            Assert::assertSame(0, LoginThrottle::check($scope, $account, '203.0.113.1'));

            Assert::assertSame(120, LoginThrottle::fail($scope, $account, '203.0.113.1'));
            $wait = LoginThrottle::check($scope, $account, '203.0.113.1');
            Assert::assertGreaterThan(0, $wait);
            Assert::assertTrue($wait <= 120);

            // 同 IP 其他账号不受账号锁影响（IP 维度阈值 50 未达）
            Assert::assertSame(0, LoginThrottle::check($scope, 'bob@example.com', '203.0.113.1'));

            LoginThrottle::clear($scope, $account);
            Assert::assertSame(0, LoginThrottle::check($scope, $account, '203.0.113.1'));
        });
    }

    #[TestDox('LoginThrottle IP 维度独立锁定与账号大小写/空白归一化')]
    public function test006(): void
    {
        $withFreshCache = self::$ctx['withFreshCache'];
        $withThrottleConfig = self::$ctx['withThrottleConfig'];

        $cfg1 = ['login_limit_window' => 60, 'login_limit_max' => 5, 'login_limit_ip_max' => 3];
        $withThrottleConfig($cfg1, static function (): void {
            $scope = 'test_ip';
            LoginThrottle::fail($scope, 'u1', '198.51.100.10');
            LoginThrottle::fail($scope, 'u2', '198.51.100.10');
            Assert::assertSame(60, LoginThrottle::fail($scope, 'u3', '198.51.100.10'));
            Assert::assertGreaterThan(0, LoginThrottle::check($scope, 'u4', '198.51.100.10'));
            Assert::assertSame(0, LoginThrottle::check($scope, 'u4', '198.51.100.99'));
        });

        $cfg2 = ['login_limit_window' => 60, 'login_limit_max' => 2, 'login_limit_ip_max' => 100];
        $withThrottleConfig($cfg2, static function (): void {
            $scope = 'test_case';
            Assert::assertSame(0, LoginThrottle::fail($scope, '  Admin@Example.com ', '192.0.2.1'));
            Assert::assertSame(60, LoginThrottle::fail($scope, 'admin@example.com', '192.0.2.2'));
            Assert::assertGreaterThan(0, LoginThrottle::check($scope, 'ADMIN@EXAMPLE.COM', '192.0.2.3'));
        });
    }

    #[TestDox('LoginThrottle 关闭条件与 scope 隔离')]
    public function test007(): void
    {
        $withFreshCache = self::$ctx['withFreshCache'];
        $withThrottleConfig = self::$ctx['withThrottleConfig'];

        $withThrottleConfig(['login_limit_window' => 0], static function (): void {
            Assert::assertSame(0, LoginThrottle::fail('s', 'acct', '1.2.3.4'));
            Assert::assertSame(0, LoginThrottle::check('s', 'acct', '1.2.3.4'));
        });

        $cfgOff = ['login_limit_window' => 60, 'login_limit_max' => 0, 'login_limit_ip_max' => 0];
        $withThrottleConfig($cfgOff, static function (): void {
            Assert::assertSame(0, LoginThrottle::fail('s', 'acct', '1.2.3.4'));
            Assert::assertSame(0, LoginThrottle::check('s', 'acct', '1.2.3.4'));
        });

        $cfgScope = ['login_limit_window' => 60, 'login_limit_max' => 2, 'login_limit_ip_max' => 100];
        $withThrottleConfig($cfgScope, static function (): void {
            LoginThrottle::fail('admin_scope', 'same', '1.2.3.4');
            LoginThrottle::fail('admin_scope', 'same', '1.2.3.4');
            Assert::assertGreaterThan(0, LoginThrottle::check('admin_scope', 'same', '1.2.3.4'));
            Assert::assertSame(0, LoginThrottle::check('user_scope', 'same', '1.2.3.4'));
        });
    }
}
