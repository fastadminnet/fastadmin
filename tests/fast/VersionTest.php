<?php

declare(strict_types=1);

namespace tests;

use fast\Version;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\TestDox;
use tests\support\TestCase;

/**
 * fast\Version 测试套件
 */
final class VersionTest extends TestCase
{
    #[TestDox('check 通配符、精确匹配与多版本列表')]
    public function test001(): void
    {
        Assert::assertTrue(Version::check('1.0.0', '*'));
        Assert::assertTrue(Version::check('1.0.0', ['*']));
        Assert::assertTrue(Version::check('1.0.0', '1.0.0'));
        Assert::assertTrue(Version::check('1.0.0', ['1.0.0', '2.0.0']));
        Assert::assertTrue(Version::check('2.0.0', '1.0.0,2.0.0'));
        Assert::assertTrue(Version::check('2.0.0', ' 1.0.0 , 2.0.0 , 3.0.0 '));
        Assert::assertFalse(Version::check('3.0.0', '1.0.0,2.0.0'));
        Assert::assertFalse(Version::check('1.0.0', []));
        Assert::assertFalse(Version::check('1.0.0', ''));
        Assert::assertFalse(Version::check('', ''));
    }

    #[TestDox('check 按段比较与区间匹配')]
    public function test002(): void
    {
        Assert::assertTrue(Version::check('1.5.0', '1.1-9.0'));
        Assert::assertTrue(Version::check('1.5.0', ['1.1-5.0']));
        Assert::assertTrue(Version::check('2.9.9', '2.2-9.9'));
        Assert::assertFalse(Version::check('2.9.9', '2.9.0-2.9.9')); // 整段区间不是 check 支持的格式
        Assert::assertFalse(Version::check('2.5.1', '2.1-5.0')); // 段数不一致
        Assert::assertFalse(Version::check('1.0', '1.0.0'));
        Assert::assertFalse(Version::check('1.0.0', '1.0'));
        Assert::assertTrue(Version::check(1, '1'));
    }

    #[TestDox('check null 与非字符串数据安全处理')]
    public function test003(): void
    {
        Assert::assertFalse(Version::check(null, '1.0.0'));
        Assert::assertFalse(Version::check(null, null));
        Assert::assertFalse(Version::check('1.0.0', null));
        Assert::assertTrue(Version::check('1', 1));
    }

    #[TestDox('compare 相等、逗号列表与区间')]
    public function test004(): void
    {
        Assert::assertTrue(Version::compare('1.0.0', '1.0.0'));
        Assert::assertTrue(Version::compare('1.0.0', '*'));
        Assert::assertFalse(Version::compare('1.0.0', '1.0.1'));

        Assert::assertTrue(Version::compare('3', '1-5'));
        Assert::assertTrue(Version::compare('1', '1-5'));
        Assert::assertTrue(Version::compare('5', '1-5'));
        Assert::assertFalse(Version::compare('6', '1-5'));
        Assert::assertFalse(Version::compare('0', '1-5'));

        Assert::assertTrue(Version::compare('3', '1-2,3-5'));
        Assert::assertFalse(Version::compare('4', '1,2,3'));

        Assert::assertTrue(Version::compare('2', '1.5-2.5'));
        Assert::assertFalse(Version::compare('3', '1.5-2.5'));
    }

    #[TestDox('compare 畸形字符串不会触发 PHP 8 字符串自增弃用')]
    public function test005(): void
    {
        Assert::assertFalse(Version::compare('1', '-1'));
        Assert::assertFalse(Version::compare('x', '-1'));
        Assert::assertTrue(Version::compare('a-b', 'a-b'));
        Assert::assertFalse(Version::compare('abc', 'a-b'));
        Assert::assertTrue(Version::compare('', ''));
        Assert::assertFalse(Version::compare('', 'x'));
    }
}
