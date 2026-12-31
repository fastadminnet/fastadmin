<?php

declare(strict_types=1);

namespace tests\support;

use PHPUnit\Framework\Assert;
use PHPUnit\Framework\TestCase as PHPUnitTestCase;
use think\Cache;
use think\Session;
use Throwable;

/**
 * FastAdmin PHPUnit 测试基类：统一 Session 预热、缓存隔离、类级清理队列与可重复异常断言
 */
abstract class TestCase extends PHPUnitTestCase
{
    protected bool $isolateCache = false;

    private bool $cacheReplaced = false;
    private mixed $previousCacheHandler = null;

    /** @var array<class-string, list<callable>> */
    private static array $cleanups = [];

    protected function setUp(): void
    {
        parent::setUp();
        Session::has('__test_session_probe__');
        if ($this->isolateCache) {
            $this->previousCacheHandler = Cache::$handler;
            Cache::$handler = Stubs::cache();
            $this->cacheReplaced = true;
        }
    }

    protected function tearDown(): void
    {
        if ($this->cacheReplaced) {
            Cache::$handler = $this->previousCacheHandler;
            $this->previousCacheHandler = null;
            $this->cacheReplaced = false;
        }
        parent::tearDown();
    }

    public static function tearDownAfterClass(): void
    {
        $callbacks = array_reverse(self::$cleanups[static::class] ?? []);
        unset(self::$cleanups[static::class]);

        $error = null;
        foreach ($callbacks as $callback) {
            try {
                $callback();
            } catch (Throwable $e) {
                $error ??= $e;
            }
        }

        parent::tearDownAfterClass();
        if ($error !== null) {
            throw $error;
        }
    }

    public static function registerCleanup(callable $callback): void
    {
        self::$cleanups[static::class][] = $callback;
    }

    /**
     * 断言闭包抛出指定异常（并可选匹配消息片段），返回异常对象供链式断言，允许同一测试内多次调用
     *
     * @param class-string<Throwable> $expectedClass
     */
    public static function assertThrows(
        callable $fn,
        string $expectedClass,
        ?string $messageContains = null,
        string $message = ''
    ): Throwable {
        try {
            $fn();
        } catch (Throwable $e) {
            Assert::assertInstanceOf($expectedClass, $e, $message);
            if ($messageContains !== null) {
                Assert::assertStringContainsString($messageContains, $e->getMessage(), $message);
            }
            return $e;
        }
        $prefix = $message !== '' ? $message . ' — ' : '';
        Assert::fail($prefix . 'Expected exception ' . $expectedClass . ' to be thrown');
    }
}
