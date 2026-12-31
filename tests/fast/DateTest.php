<?php

declare(strict_types=1);

namespace tests;

use DateTimeImmutable;
use fast\Date;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\TestDox;
use tests\support\TestCase;

/**
 * fast\Date 测试套件
 */
final class DateTest extends TestCase
{
    #[TestDox('offset 时区偏移计算')]
    public function test001(): void
    {
        Assert::assertSame(0, Date::offset('UTC', 'UTC'));
        Assert::assertSame(28800, Date::offset('Asia/Shanghai', 'UTC', '2026-01-15 00:00:00'));
        Assert::assertSame(-18000, Date::offset('America/New_York', 'UTC', '2026-01-15 00:00:00'));
        Assert::assertSame(-28800, Date::offset('UTC', 'Asia/Shanghai', '2026-01-15 00:00:00'));

        // 默认本地时区为 Asia/Shanghai（bootstrap 中设置）
        Assert::assertSame(0, Date::offset('Asia/Shanghai', null, '2026-01-15 00:00:00'));

        // 支持时间戳和 DateTimeInterface
        $ts = strtotime('2026-01-15 00:00:00');
        Assert::assertSame(28800, Date::offset('Asia/Shanghai', 'UTC', $ts));
        Assert::assertSame(28800, Date::offset('Asia/Shanghai', 'UTC', new DateTimeImmutable('@' . $ts)));
    }

    #[TestDox('span 计算时间差')]
    public function test002(): void
    {
        Assert::assertSame(['minutes' => 2, 'seconds' => 2], Date::span(60, 182, 'minutes,seconds'));
        Assert::assertSame(2, Date::span(60, 182, 'minutes'));
        Assert::assertSame(['seconds' => 5, 'minutes' => 2], Date::span(0, 125, 'seconds,minutes'));
        Assert::assertSame(
            ['days' => 1, 'hours' => 1, 'minutes' => 1, 'seconds' => 1],
            Date::span(0, 90061, 'days,hours,minutes,seconds')
        );
        Assert::assertSame(1, Date::span(0, 604800, 'weeks'));
        Assert::assertSame(20, Date::span(-10, 10, 'seconds'));

        // 日期字符串与 DateTimeInterface
        Assert::assertSame(
            ['minutes' => 2, 'seconds' => 5],
            Date::span('2026-01-01 00:00:00', '2026-01-01 00:02:05', 'minutes,seconds')
        );
        Assert::assertSame(60, Date::span(
            new DateTimeImmutable('2026-01-01 00:00:00'),
            new DateTimeImmutable('2026-01-01 00:01:00'),
            'seconds'
        ));

        // 非法输入
        Assert::assertFalse(Date::span(null, 100, 'seconds'));
        Assert::assertFalse(Date::span(100, 'not-a-date', 'seconds'));
        Assert::assertFalse(Date::span(100, 200, ''));
        Assert::assertFalse(Date::span(100, 200, '123'));
        Assert::assertFalse(Date::span('not-a-date', 200, 'seconds'));

        // local 为 null 时以当前时间为基准
        $now = time();
        $span = Date::span($now - 5, null, 'seconds');
        Assert::assertTrue(is_int($span) && $span >= 5 && $span <= 7, 'span 默认以当前时间为基准，实际为 ' . var_export($span, true));
    }

    #[TestDox('human 人性化时间')]
    public function test003(): void
    {
        $base = 1000000000;
        Assert::assertSame('2 hours ago', Date::human($base, $base + 7200));
        Assert::assertSame('2 hours after', Date::human($base + 7200, $base));
        Assert::assertSame('1 minute ago', Date::human($base, $base + 60));
        Assert::assertSame('2 minutes ago', Date::human($base, $base + 125));
        Assert::assertSame('1 second ago', Date::human($base, $base + 1));
        Assert::assertSame('2 days ago', Date::human($base, $base + 2 * 86400));
        Assert::assertSame('1 week ago', Date::human($base, $base + 7 * 86400));
        Assert::assertSame('1 month ago', Date::human($base, $base + 30 * 86400));
        Assert::assertSame('1 year ago', Date::human($base, $base + 365 * 86400));
        Assert::assertSame('2 years ago', Date::human($base, $base + 730 * 86400));
        Assert::assertSame('0 second ago', Date::human($base, $base));

        // 时间戳 0 必须可用
        Assert::assertSame('10 seconds ago', Date::human(0, 10));

        // 日期字符串与 DateTimeInterface
        Assert::assertSame(
            '2 hours ago',
            Date::human(new DateTimeImmutable('@' . $base), new DateTimeImmutable('@' . ($base + 7200)))
        );

        // 非法输入返回空字符串
        Assert::assertSame('', Date::human(null));
        Assert::assertSame('', Date::human(''));
        Assert::assertSame('', Date::human('not-a-date'));
        Assert::assertSame('', Date::human($base, 'not-a-date'));
        Assert::assertSame('', Date::human([]));
    }

    #[TestDox('unixtime 时间范围计算')]
    public function test004(): void
    {
        $y = 2026;
        $m = 2;
        $d = 10;

        // day
        Assert::assertSame(mktime(0, 0, 0, $m, $d, $y), Date::unixtime('day', 0, 'begin', $y, $m, $d));
        Assert::assertSame(mktime(23, 59, 59, $m, $d, $y), Date::unixtime('day', 0, 'end', $y, $m, $d));
        Assert::assertSame(mktime(0, 0, 0, $m, $d + 1, $y), Date::unixtime('day', 1, 'begin', $y, $m, $d));
        Assert::assertSame(mktime(0, 0, 0, $m, $d - 1, $y), Date::unixtime('day', -1, 'begin', $y, $m, $d));

        // minute
        Assert::assertSame(mktime(13, 45, 0, $m, $d, $y), Date::unixtime('minute', 0, 'begin', $y, $m, $d, 13, 45));
        Assert::assertSame(mktime(13, 45, 59, $m, $d, $y), Date::unixtime('minute', 0, 'end', $y, $m, $d, 13, 45));
        Assert::assertSame(mktime(13, 50, 0, $m, $d, $y), Date::unixtime('minute', 5, 'begin', $y, $m, $d, 13, 45));

        // hour
        Assert::assertSame(mktime(13, 0, 0, $m, $d, $y), Date::unixtime('hour', 0, 'begin', $y, $m, $d, 13, 45));
        Assert::assertSame(mktime(13, 59, 59, $m, $d, $y), Date::unixtime('hour', 0, 'end', $y, $m, $d, 13, 45));
        Assert::assertSame(mktime(12, 0, 0, $m, $d, $y), Date::unixtime('hour', -1, 'begin', $y, $m, $d, 13, 45));

        // month
        Assert::assertSame(mktime(0, 0, 0, 2, 1, 2026), Date::unixtime('month', 0, 'begin', 2026, 2, 10));
        Assert::assertSame(mktime(23, 59, 59, 2, 28, 2026), Date::unixtime('month', 0, 'end', 2026, 2, 10));
        Assert::assertSame(mktime(0, 0, 0, 3, 1, 2026), Date::unixtime('month', 1, 'begin', 2026, 2, 10));
        Assert::assertSame(mktime(23, 59, 59, 3, 31, 2026), Date::unixtime('month', 1, 'end', 2026, 2, 10));

        // quarter
        Assert::assertSame(mktime(0, 0, 0, 1, 1, 2026), Date::unixtime('quarter', 0, 'begin', 2026, 2, 10));
        Assert::assertSame(mktime(23, 59, 59, 3, 31, 2026), Date::unixtime('quarter', 0, 'end', 2026, 2, 10));
        Assert::assertSame(mktime(0, 0, 0, 4, 1, 2026), Date::unixtime('quarter', 1, 'begin', 2026, 2, 10));
        Assert::assertSame(mktime(23, 59, 59, 6, 30, 2026), Date::unixtime('quarter', 1, 'end', 2026, 2, 10));
        Assert::assertSame(mktime(0, 0, 0, 10, 1, 2025), Date::unixtime('quarter', -1, 'begin', 2026, 2, 10));

        // year
        Assert::assertSame(mktime(0, 0, 0, 1, 1, 2026), Date::unixtime('year', 0, 'begin', 2026, 2, 10));
        Assert::assertSame(mktime(23, 59, 59, 12, 31, 2026), Date::unixtime('year', 0, 'end', 2026, 2, 10));
        Assert::assertSame(mktime(0, 0, 0, 1, 1, 2027), Date::unixtime('year', 1, 'begin', 2026, 2, 10));

        // week：2026-02-10 为周二
        Assert::assertSame(mktime(0, 0, 0, 2, 9, 2026), Date::unixtime('week', 0, 'begin', 2026, 2, 10));
        Assert::assertSame(mktime(23, 59, 59, 2, 15, 2026), Date::unixtime('week', 0, 'end', 2026, 2, 10));
        Assert::assertSame(mktime(0, 0, 0, 2, 16, 2026), Date::unixtime('week', 1, 'begin', 2026, 2, 10));

        // week：2026-02-08 为周日
        Assert::assertSame(mktime(0, 0, 0, 2, 2, 2026), Date::unixtime('week', 0, 'begin', 2026, 2, 8));
        Assert::assertSame(mktime(23, 59, 59, 2, 8, 2026), Date::unixtime('week', 0, 'end', 2026, 2, 8));

        // 未知类型按当前小时/分钟生成
        Assert::assertSame(mktime(13, 45, 0, 2, 10, 2026), Date::unixtime('unknown', 0, 'begin', 2026, 2, 10, 13, 45));
    }

    #[TestDox('days_in_month 每月天数')]
    public function test005(): void
    {
        Assert::assertSame(29, Date::days_in_month(2, 2024));
        Assert::assertSame(28, Date::days_in_month(2, 2023));
        Assert::assertSame(28, Date::days_in_month(2, 2026));
        Assert::assertSame(30, Date::days_in_month(4, 2026));
        Assert::assertSame(31, Date::days_in_month(12, 2026));
    }
}
