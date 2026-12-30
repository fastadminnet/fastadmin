<?php

namespace app\common\library;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;
use think\Config;

/**
 * XSS 过滤类
 *
 * 安全策略：
 * 1. Symfony HtmlSanitizer 负责属性与内容净化（script、事件属性、危险协议、CSS 注入）；
 * 2. 媒体标签（iframe/video/audio）的 src 再按 URL 前缀白名单校验，不合规则整标签丢弃。
 */
class XssFilter
{
    /**
     * 媒体标签允许的属性（并集）
     * 属性净化已由 Symfony 完成，此处只决定保留哪些属性
     */
    private const MEDIA_ATTRS = [
        'src', 'type', 'poster', 'width', 'height', 'frameborder', 'allowfullscreen',
        'allow', 'title', 'loading', 'sandbox', 'referrerpolicy', 'name',
        'controls', 'autoplay', 'loop', 'muted', 'preload', 'controlslist', 'playsinline',
        'class', 'id',
    ];

    /**
     * 配置缓存
     */
    private static $config = null;

    /**
     * 媒体 URL 白名单（含本站域名与云存储）
     *
     * @var array
     */
    private static $whitelist = [];

    /**
     * @var HtmlSanitizer|null
     */
    private static $sanitizer = null;

    /**
     * 主过滤方法
     *
     * @param string|array $html    待过滤内容，数组时递归过滤
     * @param array        $options 可选 whitelist（追加白名单）
     * @return string|array
     */
    public static function clean($html, array $options = [])
    {
        if (empty($html)) {
            return $html;
        }

        if (is_array($html)) {
            foreach ($html as $key => $value) {
                $html[$key] = self::clean($value, $options);
            }
            return $html;
        }

        if (!is_string($html)) {
            return $html;
        }

        // 纯文本（不含标签）直接返回，避免 HtmlSanitizer 将 @ + = " 等字符编码为 HTML 实体，
        // 导致邮箱、URL 等字段校验失败或入库内容被转义
        if (strpos($html, '<') === false) {
            return str_replace("\0", '', $html);
        }

        self::loadConfig();

        if (!empty($options['whitelist'])) {
            self::$whitelist = array_values(array_unique(array_merge(
                self::$whitelist,
                array_filter((array) $options['whitelist'], 'is_string')
            )));
        }

        // 核心净化 + 媒体来源白名单校验
        return self::filterMedia(self::getSanitizer()->sanitize($html));
    }

    /**
     * 获取 HtmlSanitizer（配置固定，单例即可）
     */
    private static function getSanitizer()
    {
        if (self::$sanitizer === null) {
            $config = (new HtmlSanitizerConfig())->allowSafeElements();

            foreach (['iframe', 'video', 'audio'] as $tag) {
                $config = $config->allowElement($tag, self::MEDIA_ATTRS);
            }

            self::$sanitizer = new HtmlSanitizer(
                $config
                    ->allowElement('source', ['src', 'type'])
                    ->allowRelativeLinks()
                    ->allowRelativeMedias()
                    ->allowAttribute('class', '*')
                    ->allowAttribute('style', '*')
                    ->withAttributeSanitizer(new StyleSanitizer())
                    ->withMaxInputLength(-1)
            );
        }

        return self::$sanitizer;
    }

    /**
     * 加载配置：只需一个白名单列表，本站与云存储自动加入
     */
    private static function loadConfig()
    {
        if (self::$config !== null) {
            return;
        }

        $config = (array) Config::get('xssfilter');
        self::$config = $config;

        $whitelist = (array) ($config['whitelist'] ?? []);

        // 兼容旧版分项配置（逐项追加，避免字符串键导致嵌套数组）
        foreach (['iframe_whitelist', 'video_whitelist', 'audio_whitelist'] as $key) {
            foreach ((array) ($config[$key] ?? []) as $item) {
                if (is_string($item)) {
                    $whitelist[] = $item;
                }
            }
        }

        // 本站与云存储始终允许，避免配置遗漏导致站内资源被误删
        $whitelist[] = rtrim((string) request()->domain(), '/') . '/';
        if ($cdn = config('upload.cdnurl')) {
            $whitelist[] = rtrim((string) $cdn, '/') . '/';
        }

        $whitelist = array_filter($whitelist, static fn ($v) => is_string($v) && $v !== '');
        self::$whitelist = array_values(array_unique($whitelist));
    }

    /**
     * 媒体标签白名单过滤
     *
     * Symfony 已净化好属性，这里只判断来源是否可信：
     * 任一 src（含内部 source）不合规即丢弃整个标签。
     */
    private static function filterMedia($html)
    {
        return preg_replace_callback(
            '/<(iframe|video|audio)\b([^>]*)>(.*?)<\/\1>/is',
            static function ($matches) {
                $urls = [];
                if (preg_match('/\ssrc\s*=\s*["\']([^"\']+)["\']/i', $matches[2], $one)) {
                    $urls[] = $one[1];
                }
                preg_match_all('/<source\b[^>]*\ssrc\s*=\s*["\']([^"\']+)["\']/i', $matches[3], $many);
                $urls = array_merge($urls, $many[1] ?? []);

                foreach ($urls as $url) {
                    if (!self::isAllowedUrl($url)) {
                        return '';
                    }
                }

                return $matches[0];
            },
            $html
        );
    }

    /**
     * 判断媒体 URL 是否可信
     */
    private static function isAllowedUrl($url)
    {
        if ($url === '' || preg_match('/^(javascript|data|blob|vbscript):/i', $url)) {
            return false;
        }

        // 协议相对地址按当前协议补全
        if (strpos($url, '//') === 0) {
            $url = request()->scheme() . ':' . $url;
        }

        // 相对路径视为本站资源
        if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
            return true;
        }

        foreach (self::$whitelist as $prefix) {
            if (strpos($url, $prefix) !== 0) {
                continue;
            }

            // 前缀本身已到路径边界（如 https://cdn.x.com/）直接放行
            if (in_array(substr($prefix, -1), ['/', '?', '#'], true)) {
                return true;
            }

            // 否则要求下一字符是边界，防止 player.html.evil.com 绕过
            $rest = substr($url, strlen($prefix));
            if ($rest === '' || in_array($rest[0], ['/', '?', '#'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * 重置配置（用于测试）
     */
    public static function resetConfig()
    {
        self::$config = null;
        self::$whitelist = [];
        self::$sanitizer = null;
    }
}

/**
 * 基础 CSS 净化：Symfony 允许 style 后不解析 CSS 语义，此处补齐危险模式过滤
 */
class StyleSanitizer implements AttributeSanitizerInterface
{
    private const DANGEROUS_PATTERNS = [
        '/expression\s*\(/i',
        '/javascript\s*:/i',
        '/@import\b/i',
        '/behavior\s*:/i',
        '/-moz-binding\s*:/i',
        '/url\s*\(\s*[\'"]?\s*javascript\s*:/i',
        '/<\/?[a-z][^>]*>/i',
    ];

    public function getSupportedElements(): ?array
    {
        return null;
    }

    public function getSupportedAttributes(): ?array
    {
        return ['style'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        $cleaned = preg_replace(self::DANGEROUS_PATTERNS, '', $value);
        return $cleaned === '' ? null : $cleaned;
    }
}
