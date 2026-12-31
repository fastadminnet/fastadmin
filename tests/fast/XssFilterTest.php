<?php

declare(strict_types=1);

namespace tests;

use app\common\library\Security;
use app\common\library\XssFilter;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\TestDox;
use tests\support\TestCase;

/**
 * common\XssFilter 测试套件
 */
final class XssFilterTest extends TestCase
{
    /** @var array<string, mixed> 跨用例共享的测试工厂闭包与表上下文 */
    private static array $ctx = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $runClean = static function (callable $fn): void {
            XssFilter::resetConfig();
            try {
                $fn();
            } finally {
                XssFilter::resetConfig();
            }
        };

        self::$ctx = compact('runClean');

        self::registerCleanup(static function (): void {
            XssFilter::resetConfig();
        });
    }

    #[TestDox('纯文本、空值与非字符串直通及数组递归净化')]
    public function test001(): void
    {
        $runClean = self::$ctx['runClean'];

        $runClean(static function (): void {
            Assert::assertSame('', XssFilter::clean(''));
            Assert::assertNull(XssFilter::clean(null));
            Assert::assertSame(123, XssFilter::clean(123));

            // 不含 < 的普通文本不做 HTML 实体编码（保护邮箱、URL 等格式）
            Assert::assertSame('contact a@b.com & x=1', XssFilter::clean('contact a@b.com & x=1'));
            Assert::assertSame('abcd', XssFilter::clean("ab\0cd"));

            $out = XssFilter::clean([
                'html'  => '<script>alert(1)</script><b>keep</b>',
                'plain' => 'name@example.org',
            ]);
            Assert::assertStringNotContainsString('<script', $out['html']);
            Assert::assertStringContainsString('<b>keep</b>', $out['html']);
            Assert::assertSame('name@example.org', $out['plain']);
        });
    }

    #[TestDox('script、事件属性与危险 CSS 被清除')]
    public function test002(): void
    {
        $runClean = self::$ctx['runClean'];

        $runClean(static function (): void {
            $html = '<div onclick="evil()" style="width:expression(alert(1));color:red">text</div>'
                . '<img src="/a.png" onerror="alert(2)"><script>alert(3)</script>';
            $clean = (string)XssFilter::clean($html);

            Assert::assertStringNotContainsString('<script', $clean);
            Assert::assertFalse(stripos($clean, 'onclick'));
            Assert::assertFalse(stripos($clean, 'onerror'));
            Assert::assertFalse(stripos($clean, 'expression'));
            Assert::assertStringContainsString('color:red', $clean);
            Assert::assertStringContainsString('text', $clean);

            $cssHtml = '<p style="@import url(https://evil.invalid/a);behavior:expression(1);color:blue">x</p>';
            $css = (string)XssFilter::clean($cssHtml);
            Assert::assertFalse(stripos($css, '@import'));
            Assert::assertFalse(stripos($css, 'behavior'));
            Assert::assertStringContainsString('color:blue', $css);

            $urlStyle = (string)XssFilter::clean('<div style="background-image:url(javascript:evil)">x</div>');
            Assert::assertFalse(stripos($urlStyle, 'javascript:'));
        });
    }

    #[TestDox('危险链接协议与恶意协议媒体地址处理')]
    public function test003(): void
    {
        $runClean = self::$ctx['runClean'];

        $runClean(static function (): void {
            $link = XssFilter::clean('<a href="javascript:alert(1)" title="ok">click</a>');
            Assert::assertStringNotContainsString('javascript:', (string)$link);
            Assert::assertStringContainsString('title="ok"', (string)$link);
            Assert::assertStringContainsString('>click</a>', (string)$link);

            $safeLink = (string)XssFilter::clean('<a href="https://example.com/path">site</a>');
            Assert::assertStringContainsString('https://example.com/path', $safeLink);

            $badIframe = (string)XssFilter::clean('<iframe src="javascript:alert(1)"></iframe>');
            Assert::assertStringNotContainsString('src=', $badIframe);
            Assert::assertStringNotContainsString('javascript:', $badIframe);

            Assert::assertSame('', XssFilter::clean('<video src="data:text/html,x" controls></video>'));
        });
    }

    #[TestDox('iframe/video 白名单边界精确匹配，防止子域名或后缀仿冒绕过')]
    public function test004(): void
    {
        $runClean = self::$ctx['runClean'];

        $runClean(static function (): void {
            $iframeHtml = '<iframe src="https://player.bilibili.com/player.html?aid=1" width="640"></iframe>';
            $allowedQuery = XssFilter::clean($iframeHtml);
            Assert::assertStringContainsString('<iframe', (string)$allowedQuery);
            Assert::assertStringContainsString('player.bilibili.com/player.html', (string)$allowedQuery);
            Assert::assertStringContainsString('width="640"', (string)$allowedQuery);

            $allowedExact = XssFilter::clean('<iframe src="https://player.bilibili.com/player.html"></iframe>');
            Assert::assertStringContainsString('<iframe', (string)$allowedExact);

            // player.html 非边界后缀以及主域名后缀拼接伪造均拒绝
            Assert::assertSame(
                '',
                XssFilter::clean('<iframe src="https://player.bilibili.com/player.html.evil.com/x"></iframe>')
            );
            Assert::assertSame('', XssFilter::clean('<iframe src="https://player.bilibili.com.evil.com/x"></iframe>'));
            Assert::assertSame('', XssFilter::clean('<iframe src="https://untrusted.example.net/embed/1"></iframe>'));
        });
    }

    #[TestDox('source 子地址校验、相对路径放行与调用级白名单')]
    public function test005(): void
    {
        $runClean = self::$ctx['runClean'];

        $runClean(static function (): void {
            $mixedSources = '<video controls><source src="/ok.mp4" type="video/mp4">'
                . '<source src="https://untrusted.invalid/bad.mp4"></video>';
            Assert::assertSame('', XssFilter::clean($mixedSources));

            $relativeVideo = (string)XssFilter::clean('<video controls src="/uploads/demo.mp4"></video>');
            Assert::assertStringContainsString('<video', $relativeVideo);
            Assert::assertStringContainsString('/uploads/demo.mp4', $relativeVideo);

            $custom = '<iframe src="https://media.example.org/embed/9"></iframe>';
            Assert::assertSame('', XssFilter::clean($custom));

            // resetConfig 后传入调用级白名单，仅本次生效
            XssFilter::resetConfig();
            $customAllowed = (string)XssFilter::clean($custom, ['whitelist' => ['https://media.example.org/']]);
            Assert::assertStringContainsString('<iframe', $customAllowed);
            Assert::assertStringContainsString('media.example.org/embed/9', $customAllowed);
        });
    }

    #[TestDox('Security xss_clean 与文件名/不可见字符清理')]
    public function test006(): void
    {
        $security = Security::instance();

        $cleaned = $security->xss_clean('<script>alert(1)</script><b>ok</b>');
        Assert::assertStringNotContainsString('<script>', (string)$cleaned);
        Assert::assertStringContainsString('<b>ok</b>', (string)$cleaned);

        $link = (string)$security->xss_clean('<a href="javascript:alert(1)">link</a>');
        Assert::assertFalse(stripos($link, 'javascript:'));

        Assert::assertSame('evil.php', $security->sanitize_filename('../../evil.php'));
        Assert::assertStringNotContainsString('/', (string)$security->sanitize_filename('dir/sub/file.txt'));
        Assert::assertSame('abcd', $security->remove_invisible_characters("ab\0cd"));
        Assert::assertStringNotContainsString('<img', (string)$security->strip_image_tags('<img src="/a.jpg">text'));
    }
}
