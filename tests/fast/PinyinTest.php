<?php

declare(strict_types=1);

namespace tests;

use fast\Pinyin;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\TestDox;
use tests\support\TestCase;

/**
 * fast\Pinyin 测试套件
 */
final class PinyinTest extends TestCase
{
    #[TestDox('完整拼音、首字母与分隔符')]
    public function test001(): void
    {
        Assert::assertSame('nihaoshijie', Pinyin::get('你好世界'));
        Assert::assertSame('nhsj', Pinyin::get('你好世界', true));
        Assert::assertSame('ni-hao-shi-jie', Pinyin::get('你好世界', false, '-'));
        Assert::assertSame('n-h-s-j', Pinyin::get('你好世界', true, '-'));
    }

    #[TestDox('首字母大写与多音字/英文数字混合')]
    public function test002(): void
    {
        Assert::assertSame('Nihaoshijie', Pinyin::get('你好世界', false, '', true));
        Assert::assertSame('Ni-Hao-Shi-Jie', Pinyin::get('你好世界', false, '-', true));
        Assert::assertSame('N-H-S-J', Pinyin::get('你好世界', true, '-', true));
        Assert::assertSame('zhongguo2026', Pinyin::get('中国2026'));
        Assert::assertSame('Zhongguo', Pinyin::get('中国', false, '', true));
    }

    #[TestDox('空字符串与 null 安全处理')]
    public function test003(): void
    {
        Assert::assertSame('', Pinyin::get(''));
        Assert::assertSame('', Pinyin::get(null));
        Assert::assertSame('', Pinyin::get(null, true, '-', true));
    }
}
