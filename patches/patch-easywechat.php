<?php
/**
 * EasyWeChat 5.x / Socialite 4.x 兼容补丁（幂等，可重复执行）
 *
 * 背景：
 *   EasyWeChat 5.x 的 $app->oauth 直接返回 Overtrue\Socialite 的 Provider 实例。
 *   Socialite 3/4 相比 2.x 重构后：
 *     - Provider 移除了 user()，只保留 userFromCode($code) / userFromToken($token)
 *     - User 移除了 getOriginal() / toArray()，只保留 getRaw()
 *   因此老代码里的 $app->oauth->user()->getOriginal() 会直接报方法不存在。
 *
 * 本补丁在 vendor 中恢复这些旧 API：
 *   1. Overtrue\Socialite\Providers\Base::user() + getCode()
 *   2. Overtrue\Socialite\User::getOriginal() + toArray()
 *
 * PHP 8.1/8.2 兼容处理（返回类型、__serialize、动态属性等）由
 * patches/patch-php82.php 负责，本脚本不再重复处理。
 *
 * 用法：
 *   php patches/patch-easywechat.php
 * composer install / update / dump-autoload 后会自动执行（见 composer.json scripts）。
 */

$root   = dirname(__DIR__);
$vendor = $root . '/vendor';

$patched = 0;
$skipped = 0;

/**
 * 在类声明的第一个 { 后注入一段方法代码（已有同名方法则跳过）。
 */
function injectMethod(string $file, string $className, string $method, string $code, int &$patched, int &$skipped): void
{
    if (!is_file($file)) {
        return;
    }

    $src = file_get_contents($file);
    if ($src === false) {
        return;
    }

    if (preg_match('/function\s+' . preg_quote($method, '/') . '\s*\(/', $src)) {
        $skipped++;
        return;
    }

    // 按短类名匹配，避免受 implements 列表的写法差异影响（Contracts\Xxx / Xxx）
    if (!preg_match('/\bclass\s+' . preg_quote($className, '/') . '\b/', $src, $m, PREG_OFFSET_CAPTURE)) {
        fwrite(STDERR, "[patch] 未找到类声明 {$className}：{$file}\n");
        return;
    }
    $classPos = $m[0][1];

    $bracePos = strpos($src, '{', $classPos);
    if ($bracePos === false) {
        return;
    }

    // 跳过类开头的 trait use 声明，避免把方法插到 use 语句之前
    $tail = substr($src, $bracePos + 1);
    if (preg_match('/^\s*use\s+[\\\\\w,\s]+;/', $tail, $tm)) {
        $bracePos += strlen($tm[0]);
    }

    $src = substr($src, 0, $bracePos + 1) . "\n" . $code . substr($src, $bracePos + 1);

    if (file_put_contents($file, $src) === false) {
        fwrite(STDERR, "[patch] 写入失败（检查文件权限）：{$file}\n");
        return;
    }

    echo "  + " . str_replace($GLOBALS['root'] . '/', '', $file) . " 注入 {$method}()\n";
    $patched++;
}

echo "[patch-easywechat] 开始检查...\n";

/* ------------------------------------------------------------------
 * 1. Socialite Provider：恢复 user() / getCode()
 * ---------------------------------------------------------------- */
injectMethod(
    $vendor . '/overtrue/socialite/src/Providers/Base.php',
    'Base',
    'user',
    <<<'PHP'

    /**
     * 兼容补丁：恢复 Socialite 2.x / EasyWeChat 4.x 风格的 user()。
     *
     * @param  string|object|null  $token
     * @return \Overtrue\Socialite\Contracts\UserInterface
     */
    public function user($token = null)
    {
        if (!empty($token)) {
            if (is_object($token) && method_exists($token, 'getToken')) {
                $token = $token->getToken();
            }

            return $this->userFromToken((string) $token);
        }

        return $this->userFromCode($this->getCode());
    }

    /**
     * 兼容补丁：从 with() 参数或当前请求中读取 OAuth 回调 code。
     *
     * @return string
     */
    protected function getCode()
    {
        $code = $this->parameters['code'] ?? null;

        if (empty($code) && isset($_GET['code'])) {
            $code = $_GET['code'];
        }

        if (empty($code) && isset($_REQUEST['code'])) {
            $code = $_REQUEST['code'];
        }

        if (empty($code)) {
            throw new \Overtrue\Socialite\Exceptions\InvalidArgumentException('Code is required.');
        }

        return $code;
    }
PHP
    ,
    $patched,
    $skipped
);

/* ------------------------------------------------------------------
 * 2. Socialite User：恢复 getOriginal() / toArray()
 * ---------------------------------------------------------------- */
injectMethod(
    $vendor . '/overtrue/socialite/src/User.php',
    'User',
    'getOriginal',
    <<<'PHP'

    /**
     * 兼容补丁：Socialite 2.x 的 getOriginal()，等价于 getRaw()。
     *
     * @return array
     */
    public function getOriginal(): array
    {
        return $this->getRaw();
    }
PHP
    ,
    $patched,
    $skipped
);

injectMethod(
    $vendor . '/overtrue/socialite/src/User.php',
    'User',
    'toArray',
    <<<'PHP'

    /**
     * 兼容补丁：Socialite 2.x 的 toArray()（当时 User 继承 Collection）。
     *
     * @return array
     */
    public function toArray(): array
    {
        return $this->getRaw();
    }
PHP
    ,
    $patched,
    $skipped
);

/* ------------------------------------------------------------------ */
if ($patched > 0) {
    echo "[patch-easywechat] 完成，共修补 {$patched} 处。\n";
} else {
    echo "[patch-easywechat] 无需修补（已是最新状态）。\n";
}

if ($skipped > 0) {
    echo "[patch-easywechat] 跳过 {$skipped} 处已存在的兼容方法。\n";
}
