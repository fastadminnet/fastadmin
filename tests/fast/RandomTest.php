<?php

declare(strict_types=1);

namespace tests;

use fast\Random;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\TestDox;
use tests\support\TestCase;

/**
 * fast\Random 测试套件
 */
final class RandomTest extends TestCase
{
    #[TestDox('alnum/alpha/numeric/nozero 长度与字符集')]
    public function test001(): void
    {
        Assert::assertMatchesRegularExpression('/^[0-9a-zA-Z]{16}$/', Random::alnum(16));
        Assert::assertMatchesRegularExpression('/^[A-Za-z]{12}$/', Random::alpha(12));
        Assert::assertMatchesRegularExpression('/^\d{8}$/', Random::numeric(8));
        Assert::assertMatchesRegularExpression('/^[1-9]{8}$/', Random::nozero(8));
        Assert::assertMatchesRegularExpression('/^[0-9a-zA-Z]{6}$/', Random::alnum());
        Assert::assertMatchesRegularExpression('/^[0-9a-zA-Z]{8}$/', Random::build());
    }

    #[TestDox('长度边界与未知类型')]
    public function test002(): void
    {
        Assert::assertSame('', Random::alnum(0));
        Assert::assertSame('', Random::numeric(-3));
        Assert::assertSame('', Random::build('unknown', 8));
        Assert::assertSame(5, strlen(Random::build('alnum', 5)));
    }

    #[TestDox('unique/md5/encrypt/sha1 格式与随机性')]
    public function test003(): void
    {
        $u1 = Random::build('unique');
        $u2 = Random::build('unique', 4);
        Assert::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $u1);
        Assert::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $u2);
        Assert::assertSame(32, strlen($u2), 'unique 保持历史 32 位长度，忽略 $len');
        Assert::assertTrue($u1 !== $u2);

        $md5 = Random::build('md5');
        Assert::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $md5);
        Assert::assertTrue($md5 !== Random::build('md5'));

        foreach (['encrypt', 'sha1'] as $type) {
            $hash = Random::build($type);
            Assert::assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $hash);
            Assert::assertTrue($hash !== Random::build($type));
        }
    }

    #[TestDox('username 与 uuid v4')]
    public function test004(): void
    {
        $username = Random::username();
        Assert::assertSame(29, strlen($username));
        Assert::assertMatchesRegularExpression('/^user_[0-9a-f]{24}$/', $username);
        Assert::assertTrue($username !== Random::username());

        $uuid = Random::uuid();
        Assert::assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            $uuid
        );
        Assert::assertTrue($uuid !== Random::uuid());
        Assert::assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            Random::uuid('tag')
        );
    }
}
