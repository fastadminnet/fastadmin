<?php
/**
 * PHP 8.1+ 兼容补丁（幂等，可重复执行）
 *
 * 背景：overtrue/wechat 4.x / overtrue/socialite 2.x / easywechat-composer 中
 * 多个类实现了 PHP 内置接口（ArrayAccess / Countable / IteratorAggregate /
 * JsonSerializable / Serializable）但未声明返回类型。PHP 8.1+ 会对此触发
 * E_DEPRECATED 通知，ThinkPHP 5.x 的错误处理会把通知转成 ErrorException，
 * 导致 "During inheritance of ArrayAccess ... Return type of xxx should either
 * be compatible ..." 这样的致命错误。
 *
 * 处理方式：给相关方法加上官方推荐的 #[\ReturnTypeWillChange] 属性。
 * 本脚本在每次 composer install / update / dump-autoload 后自动执行
 * （见 composer.json 的 post-autoload-dump 钩子），保证 vendor 重新生成后补丁不丢。
 */

$targets = [
    'vendor/overtrue/wechat/src/Kernel/Support/Collection.php' => [
        'jsonSerialize', 'serialize', 'unserialize', 'getIterator', 'count',
        'offsetExists', 'offsetGet', 'offsetSet', 'offsetUnset',
    ],
    'vendor/overtrue/wechat/src/Kernel/Support/ArrayAccessible.php' => [
        'offsetExists', 'offsetGet', 'offsetSet', 'offsetUnset', 'getIterator',
    ],
    'vendor/easywechat-composer/easywechat-composer/src/Http/Response.php' => [
        'jsonSerialize', 'offsetExists', 'offsetGet', 'offsetSet', 'offsetUnset',
    ],
    'vendor/overtrue/socialite/src/AccessToken.php' => ['jsonSerialize'],
    'vendor/overtrue/socialite/src/HasAttributes.php' => [
        'offsetExists', 'offsetGet', 'offsetSet', 'offsetUnset',
    ],
    'vendor/overtrue/socialite/src/Config.php' => [
        'offsetExists', 'offsetGet', 'offsetSet', 'offsetUnset',
    ],
    'vendor/overtrue/socialite/src/User.php' => ['jsonSerialize', 'serialize', 'unserialize'],
];

$root = dirname(__DIR__);
$total = 0;

foreach ($targets as $rel => $methods) {
    $file = $root . '/' . $rel;
    if (!is_file($file)) {
        continue;
    }
    $lines = file($file);
    if ($lines === false) {
        fwrite(STDERR, "[patch-php82] 无法读取: {$rel}\n");
        continue;
    }

    $count = 0;
    for ($i = 0, $n = count($lines); $i < $n; $i++) {
        $line = $lines[$i];
        if (!preg_match('/^(\s*)public\s+function\s+(\w+)\s*\(/', $line, $m)) {
            continue;
        }
        $method = $m[2];
        if (!in_array($method, $methods, true)) {
            continue;
        }
        // 检查前一个非空行是否已带 #[\ReturnTypeWillChange]
        for ($j = $i - 1; $j >= 0 && trim($lines[$j]) === ''; $j--);
        if ($j >= 0 && strpos($lines[$j], 'ReturnTypeWillChange') !== false) {
            continue;
        }
        array_splice($lines, $i, 0, [$m[1] . "#[\\ReturnTypeWillChange]\n"]);
        $i++;
        $n++;
        $count++;
    }

    if ($count > 0) {
        file_put_contents($file, implode('', $lines));
        echo "[patch-php82] {$rel}: 补了 {$count} 处\n";
        $total += $count;
    }
}

// PHP 8.1 起 Serializable 接口废弃，该废弃无法用属性抑制，
// 必须给类补上 __serialize()/__unserialize() 方法。
$serializableFixes = [
    'vendor/overtrue/socialite/src/User.php' => [
        '__serialize' => "return [\$this->attributes];",
        '__unserialize' => "\$this->attributes = \$data[0] ?? [];",
    ],
];

foreach ($serializableFixes as $rel => $bodies) {
    $file = $root . '/' . $rel;
    if (!is_file($file)) {
        continue;
    }
    $src = file_get_contents($file);
    if ($src === false || strpos($src, '__serialize') !== false) {
        continue; // 文件不存在或已有 __serialize，跳过
    }
    $insert = '';
    if (isset($bodies['__serialize'])) {
        $insert .= "\n    #[\\ReturnTypeWillChange]\n    public function __serialize()\n    {\n        " . $bodies['__serialize'] . "\n    }\n";
    }
    if (isset($bodies['__unserialize'])) {
        $insert .= "\n    #[\\ReturnTypeWillChange]\n    public function __unserialize(\$data)\n    {\n        " . $bodies['__unserialize'] . "\n    }\n";
    }
    $pos = strrpos($src, '}');
    if ($pos === false) {
        continue;
    }
    file_put_contents($file, substr($src, 0, $pos) . $insert . substr($src, $pos));
    echo "[patch-php82] {$rel}: 注入 __serialize/__unserialize\n";
    $total++;
}

// PHP 8.2 动态属性废弃：AddonException 构造函数给未声明的 $data 属性赋值，
// PHP 8.2 下会触发 "Creation of dynamic property" 废弃通知（TP 错误处理器会转为致命异常）。
// 处理方式：补上属性声明。
$dynamicPropsFixes = [
    'vendor/fastadminnet/fastadmin-addons/src/addons/AddonException.php' => [
        ['marker' => 'class AddonException extends Exception',
         'insert' => "\n    /**\n     * 附加数据（由 patch-php82.php 补充声明，避免 PHP 8.2 动态属性废弃）\n     * @var mixed\n     */\n    public \$data;\n"],
    ],
];

foreach ($dynamicPropsFixes as $rel => $fixes) {
    $file = $root . '/' . $rel;
    if (!is_file($file)) {
        continue;
    }
    $src = file_get_contents($file);
    if ($src === false) {
        continue;
    }
    $changed = false;
    foreach ($fixes as $fix) {
        if (strpos($src, $fix['marker']) === false) {
            continue;
        }
        $pos = strpos($src, '{', strpos($src, $fix['marker']));
        if ($pos === false || preg_match('/(public|protected|private)\s+\$data\b/', $src)) {
            continue; // 类体未找到或已声明
        }
        $src = substr($src, 0, $pos + 1) . $fix['insert'] . substr($src, $pos + 1);
        $changed = true;
    }
    if ($changed) {
        file_put_contents($file, $src);
        echo "[patch-php82] {$rel}: 补充属性声明\n";
        $total++;
    }
}

// PHP 8.4 隐式 nullable 参数废弃：默认值 null 但类型未写 ?，需显式声明。
$nullableParamFixes = [
    'vendor/overtrue/socialite/src/User.php' => [
        'ProviderInterface $provider = null' => '?ProviderInterface $provider = null',
    ],
    'vendor/overtrue/wechat/src/OpenPlatform/Application.php' => [
        'string $refreshToken = null' => '?string $refreshToken = null',
        'AccessToken $accessToken = null' => '?AccessToken $accessToken = null',
    ],
];

foreach ($nullableParamFixes as $rel => $fixes) {
    $file = $root . '/' . $rel;
    if (!is_file($file)) {
        continue;
    }
    $src = file_get_contents($file);
    if ($src === false) {
        continue;
    }
    $changed = 0;
    foreach ($fixes as $needle => $replace) {
        // 前面已有 ? 或 \ 说明已修复，不再追加问号
        $pattern = '/(?<![?\\\\])' . preg_quote($needle, '/') . '/';
        $src = preg_replace_callback($pattern, static function () use ($replace) {
            return $replace;
        }, $src, -1, $count);
        if ($count === 0) {
            // 全部已是 ?Type 形式则静默跳过；否则说明签名不匹配，需要提醒
            if (strpos($src, '?' . $needle) === false) {
                fwrite(STDERR, "[patch-php82] 未找到待修复的隐式 nullable 参数：{$rel} ({$needle})\n");
            }
            continue;
        }
        $changed += $count;
    }
    if ($changed > 0 && file_put_contents($file, $src) !== false) {
        echo "[patch-php82] {$rel}: 修正 {$changed} 处隐式 nullable 参数\n";
        $total += $changed;
    }
}

echo $total > 0
    ? "[patch-php82] 完成，共补丁 {$total} 处\n"
    : "[patch-php82] 无需补丁，全部已就绪\n";
